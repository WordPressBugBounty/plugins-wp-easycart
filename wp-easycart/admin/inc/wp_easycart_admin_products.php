<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_products' ) ) :

	final class wp_easycart_admin_products {

		protected static $_instance = null;

		public $product_list_file;
		public $export_products_csv;
		public $upgrade_file;

		/** Rows written by the last run_importer() chunk ( @since 6.0.0, reported to the V2 import panel ). */
		public $import_inserted = 0;
		public $import_updated = 0;

		private $db;
		private $error_list;
		private $product_id_index;
		private $post_id_index;
		private $model_number_index;
		private $title_index;
		private $price_index;
		private $list_price_index;
		private $activate_in_store_index;
		private $is_subscription_index;
		private $bill_period_index;
		private $bill_length_index;
		private $trial_period_index;
		private $use_advanced_optionset_index;
		private $use_both_option_types_index;
		private $advanced_option_ids_index;
		private $categories_index;
		private $price_tiers_index;
		private $b2b_prices_index;
		private $price_rules_locked = false; /* 6.0.2: price_tiers / b2b_prices columns skipped without Pro */
		private $product_images_index;
		private $pickup_locations_index;
		private $yoast_description_index;
		private $headers;
		private $limit;

		/** The row's pickup locations, as import_value() read them ( 6.0.4: set for new products too, reset every row ). */
		private $import_pickup_locations = array();

		/** Columns that hold HTML: the import filters them as the product editor saves them ( wp_easycart_escape_html() ), @since 6.0.4. */
		const IMPORT_HTML_COLUMNS = array( 'description', 'short_description', 'specifications' );

		/** The products CSV column for Yoast SEO's meta description, kept on each product's page ( @since 6.0.5 ). */
		const YOAST_DESCRIPTION_COLUMN = 'yoast_meta_description';

		/** The post meta key Yoast SEO keeps a page's meta description in. */
		const YOAST_DESCRIPTION_META = '_yoast_wpseo_metadesc';

		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}
			return self::$_instance;
		}

		public function __construct() {
			$this->product_list_file = EC_PLUGIN_DIRECTORY . '/admin/template/products/products/product-list.php';
			$this->export_products_csv = EC_PLUGIN_DIRECTORY . '/admin/template/exporters/export-products-csv.php';
			$this->upgrade_file = EC_PLUGIN_DIRECTORY . '/admin/template/upgrade/upgrade-simple.php';

			add_action( 'admin_head', array( $this, 'add_menu_js' ) );

			add_filter( 'wp_easycart_admin_success_messages', array( $this, 'add_success_messages' ) );
			add_filter( 'wp_easycart_admin_error_messages', array( $this, 'add_failure_messages' ) );

			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_deactivate_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_deactivate_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_activate_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_duplicate_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_delete_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_delete_product' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_export_products_csv' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_export_products_csv_staged' ) );
			add_action( 'wp_easycart_admin_product_details_googlemerchant_fields', array( $this, 'google_merchant_fields' ) );
			add_filter( 'wp_easycart_admin_product_details_general_options_fields_list', array( $this, 'account_field' ), 9, 2 ); /* 6.0.9 */
		}

		/**
		 * Filter wp_easycart_admin_product_details_general_options_fields_list: the switch "Customers need an account to buy this" in the
		 * product editor's Purchase rules ( ec_product.requires_account; a cart holding the product needs an account at checkout, as a
		 * download does: wp_easycart_checkout_signup ). Only once the 6.0.9 update added the column. Saved by
		 * save_product_details_general_options().
		 *
		 * @since 6.0.9
		 * @param array  $fields  Fields.
		 * @param object $product Product.
		 * @return array
		 */
		public function account_field( $fields, $product = null ) {
			if ( ! class_exists( 'wp_easycart_checkout_signup' ) || ! wp_easycart_checkout_signup::product_ready() ) {
				return $fields;
			}
			$fields[] = array(
				'name'            => 'requires_account',
				'type'            => 'checkbox',
				'label'           => __( 'Customers need an account to buy this', 'wp-easycart' ),
				'description'     => get_option( 'ec_option_allow_guest' ) ? __( 'Checkout asks shoppers to sign in or create an account whenever this product is in the cart. Your other products can still be bought as a guest.', 'wp-easycart' ) : __( 'Guest checkout is off, so every order needs an account already. This keeps this product needing one if you turn guest checkout back on.', 'wp-easycart' ),
				'required'        => false,
				'validation_type' => 'checkbox',
				'visible'         => true,
				'value'           => ( is_object( $product ) && isset( $product->requires_account ) ) ? (int) $product->requires_account : 0,
			);
			return $fields;
		}

		public function process_deactivate_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['product_id'] ) && isset( $_GET['ec_admin_form_action'] ) && 'deactivate-product' == $_GET['ec_admin_form_action'] && ! isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-deactivate-product' ) ) {
					$result = $this->deactivate_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_bulk_deactivate_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'deactivate-product' == $_GET['ec_admin_form_action'] && ! isset( $_GET['product_id'] ) && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'products' : '' ) ) ) {
					$result = $this->bulk_deactivate_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_bulk_activate_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'activate-product' == $_GET['ec_admin_form_action'] && ! isset( $_GET['product_id'] ) && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'products' : '' ) ) ) {
					$result = $this->bulk_activate_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_duplicate_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'duplicate-product' == $_GET['ec_admin_form_action'] && isset( $_GET['product_id'] ) && ! isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-duplicate-product' ) ) {
					$result = $this->duplicate_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_delete_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'delete-product' == $_GET['ec_admin_form_action'] && isset( $_GET['product_id'] ) && ! isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-delete-product' ) ) {
					$result = $this->delete_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_bulk_delete_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'delete-product' == $_GET['ec_admin_form_action'] && ! isset( $_GET['product_id'] ) && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'products' : '' ) ) ) {
					$result = $this->bulk_delete_product();
					wp_easycart_admin()->redirect( 'wp-easycart-products', 'products', $result );
				}
			}
		}

		public function process_export_products_csv() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && ( 'export-products-csv' == $_GET['ec_admin_form_action'] || 'export-all-products-csv' == $_GET['ec_admin_form_action'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'products' : '' ) ) ) {
					include( $this->export_products_csv );
					die();
				}
			}
		}

		public function process_export_products_csv_staged() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( ! isset( $_GET['ec_admin_form_action'] ) || 'ecv2-export-staged' !== $_GET['ec_admin_form_action'] ) {
				return;
			}

			$token = isset( $_GET['ecv2_export_token'] ) ? sanitize_key( wp_unslash( $_GET['ecv2_export_token'] ) ) : '';
			if ( empty( $token ) || strlen( $token ) !== 32 || ! ctype_alnum( $token ) ) {
				wp_die( esc_html__( 'Invalid export link.', 'wp-easycart' ), '', array( 'response' => 400 ) );
			}

			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'ecv2-export-' . $token ) ) {
				wp_die( esc_html__( 'Security check failed.', 'wp-easycart' ), '', array( 'response' => 403 ) );
			}

			$ids = get_transient( 'ecv2_export_' . $token );
			delete_transient( 'ecv2_export_' . $token );

			if ( ! is_array( $ids ) || empty( $ids ) ) {
				wp_die( esc_html__( 'This export link has expired or was already used. Please return to the product list and try again.', 'wp-easycart' ), '', array( 'response' => 410 ) );
			}

			$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
			if ( empty( $ids ) ) {
				wp_die( esc_html__( 'No products to export.', 'wp-easycart' ), '', array( 'response' => 400 ) );
			}

			$_GET['bulk'] = $ids;
			$_GET['ec_admin_form_action'] = 'export-products-csv';

			include( $this->export_products_csv );
			die();
		}

		public function add_success_messages( $messages ) {
			if ( isset( $_GET['success'] ) && 'product-inserted' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully created', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-updated' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully updated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-deleted' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully deleted', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-duplicated' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully duplicated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-deactivated' == $_GET['success'] ) {
				$messages[] = __( 'Products successfully deactivated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-activated' == $_GET['success'] ) {
				$messages[] = __( 'Products successfully activated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-activate-single' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully activated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'product-deactivate-single' == $_GET['success'] ) {
				$messages[] = __( 'Product successfully deactivated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'option-items-imported' == $_GET['success'] ) {
				/* 6.0.7: the import writes each variation's stock, SKU and price and removes the variations the file leaves out ( WP EasyCart PRO's Import variations card ). */
				$messages[] = __( 'Variations updated from your spreadsheet: stock, SKUs and prices come from the file.', 'wp-easycart' );
			}
			return $messages;
		}

		public function add_failure_messages( $messages ) {
			if ( isset( $_GET['error'] ) && 'product-inserted-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to create', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-updated-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to update', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-deleted-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to delete', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-duplicated-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to duplicate', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-deactivated-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to deactivate', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-activated-error' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to activate', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'product-duplicate' == $_GET['error'] ) {
				$messages[] = __( 'Product failed to create due to duplicate', 'wp-easycart' );
			}
			return $messages;
		}



		public function load_products_list() {
			if ( isset( $_GET['product_id'] ) && isset( $_GET['ec_admin_form_action'] ) && 'edit' == $_GET['ec_admin_form_action'] ) {
				$this->load_product_details_editor( 'edit' );
			} else if ( isset( $_GET['ec_admin_form_action'] ) && 'add-new' == $_GET['ec_admin_form_action'] && class_exists( 'wp_easycart_admin_product_builder' ) ) {
				/* 6.0.7 ( D5 ): Add product is one page, the product builder, which makes nothing until Create ( 6.0.1 to 6.0.6 opened
				   the Quick add panel over the list here; Quick edit still uses that panel ). */
				wp_easycart_admin_product_builder::render();
			} else {
				$this->print_created_notice();
				include( $this->product_list_file );
			}
		}

		/**
		 * After the product builder's Create ( 6.0.7 ): the product it made, at the top of the list, with Edit and View.
		 */
		private function print_created_notice() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the product just made, read only.
			$product_id = isset( $_GET['wpec_created'] ) ? (int) $_GET['wpec_created'] : 0;
			if ( $product_id <= 0 || ! class_exists( 'wp_easycart_admin' ) || ! method_exists( 'wp_easycart_admin', 'notice_html' ) ) {
				return;
			}
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, post_id FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return;
			}
			$actions = array(
				array(
					'label' => __( 'Edit it', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $product->product_id ),
				),
			);
			$view = ( (int) $product->post_id && function_exists( 'wp_easycart_store_post_link' ) ) ? wp_easycart_store_post_link( (int) $product->post_id ) : '';
			if ( '' !== (string) $view ) {
				$actions[] = array(
					'label' => __( 'View it', 'wp-easycart' ),
					'url'   => $view,
				);
			}
			$actions[] = array(
				'label' => __( 'Add another product', 'wp-easycart' ),
				'url'   => wp_easycart_admin_product_new_url(),
			);
			/* translators: %s: the product's name. */
			echo wp_easycart_admin::notice_html( 'success', sprintf( __( '“%s” created.', 'wp-easycart' ), wp_strip_all_tags( wp_unslash( $product->title ) ) ), array( 'actions' => $actions, 'class' => 'ecsh-result ecpb-created-notice' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes every part.
		}

		/**
		 * Render the product editor. Since 6.0.0 the V2 editor is the only editor: the legacy
		 * product-details.php template and its switch were removed.
		 */
		private function load_product_details_editor( $type ) {
			include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details_products.php' );
			include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details_products_v2.php' );
			include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_reviews_card.php' );
			$details = new wp_easycart_admin_details_products_v2();
			$details->output( $type );
		}

		public function deactivate_product() {
			global $wpdb;

			$product_id = (int) $_GET['product_id'];
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number, title, activate_in_store FROM ec_product WHERE product_id = %d', $product_id ) );
			$active_status = 1;
			$status = 'publish';
			if ( $product->activate_in_store == 1 ) { 
				$active_status = 0;
				$status = 'private';
			}

			/* Manually Update Post ( 6.0.4: only the product's own page, never a post a wrong link points at ) */
			$own_post_id = wp_easycart_post_sync()->own_post_id( 'product', $product_id, $product->post_id, true );
			if ( $own_post_id ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_status = %s WHERE ID = %d', $status, $own_post_id ) );
				clean_post_cache( $own_post_id );
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET activate_in_store = %d WHERE product_id = %d', $active_status, $product_id ) );
			ec_db::product_cache_changed();
			if ( 0 == $active_status ) {
				do_action( 'wpeasycart_product_deactivated', $product_id );
			} else {
				do_action( 'wpeasycart_product_activated', $product_id );
			}

			if ( $active_status ) {
				$args = array( 'success' => 'product-activate-single' );
			} else {
				$args = array( 'success' => 'product-deactivate-single' );
			}
			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}

		public function bulk_deactivate_product() {
			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.

			foreach ( $bulk_ids as $bulk_id ) {
				// Skip products whose active state is controlled by Square — the next sync would revert it.
				if ( function_exists( 'ecv2_is_square_active_locked' ) && ecv2_is_square_active_locked( (int) $bulk_id ) ) {
					continue;
				}
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number, title, activate_in_store FROM ec_product WHERE product_id = %d', (int) $bulk_id ) );
				$active_status = 0;
				$status = 'private';
				$own_post_id = wp_easycart_post_sync()->own_post_id( 'product', (int) $bulk_id, $product->post_id, true ); /* 6.0.4 */
				if ( $own_post_id ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_status = %s WHERE ID = %d', $status, $own_post_id ) );
					clean_post_cache( $own_post_id );
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET activate_in_store = %d WHERE product_id = %d', $active_status, (int) $bulk_id ) );
				ec_db::product_cache_changed();
				do_action( 'wpeasycart_product_deactivated', (int) $bulk_id );
			}

			$args = array( 'success' => 'product-deactivated' );

			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}

		public function bulk_activate_product() {
			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.

			foreach ( $bulk_ids as $bulk_id ) {
				// Skip products whose active state is controlled by Square — the next sync would revert it.
				if ( function_exists( 'ecv2_is_square_active_locked' ) && ecv2_is_square_active_locked( (int) $bulk_id ) ) {
					continue;
				}
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number, title, activate_in_store FROM ec_product WHERE product_id = %d', (int) $bulk_id ) );
				$active_status = 1;
				$status = 'publish';
				$own_post_id = wp_easycart_post_sync()->own_post_id( 'product', (int) $bulk_id, $product->post_id, true ); /* 6.0.4 */
				if ( $own_post_id ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_status = %s WHERE ID = %d', $status, $own_post_id ) );
					clean_post_cache( $own_post_id );
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET activate_in_store = %d WHERE product_id = %d', $active_status, (int) $bulk_id ) );
				ec_db::product_cache_changed();
				do_action( 'wpeasycart_product_activated', (int) $bulk_id );
			}

			$args = array( 'success' => 'product-activated' );

			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}

		public function duplicate_product() {
			global $wpdb;

			$product_id = (int) $_GET['product_id'];
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_product.* FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return array();
			}
			$original_record = $product;
			do { /* 6.0.7: a SKU no product has */
				$randmodel = rand(1000000, 10000000);
			} while ( $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $randmodel ) ) );

			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product( model_number ) VALUES( %s )', $randmodel ) );
			$newid = $wpdb->insert_id;

			$sql = 'UPDATE ec_product SET ';
			foreach ( $original_record as $key => $value ) {

				if ( $key != 'product_id' && $key != 'model_number' && $key != 'square_id' ) {
					if ( $key == 'added_to_db_date' ) {
						$sql .= '`'.$key.'` = NOW(), ';
					} else if ( $key == 'post_id' ) {
						/* 6.0.7: the copy's own store page is made below; until then it never names the original's. */
						$sql .= '`'.$key.'` = 0, ';
					} else if ( $key == 'views' ) {
						$sql .= '`'.$key.'` = "0", ';
					} else if ( $key == 'subscription_unique_id' ) {
						$sql .= '`'.$key.'` = "0", ';
					} else if ( null === $value ) {
						/* 6.0.7: an empty ( NULL ) field stays empty ( '' put a zero date in last_viewed ). */
						$sql .= '`'.$key.'` = NULL, ';
					} else {
						$sql .= '`'.$key.'` = ' . $wpdb->prepare( '%s', $value ) .', ';
					}
				}

			}

			$sql = substr( $sql, 0, strlen( $sql ) - 2 );
			$sql .= ' WHERE product_id = ' . $newid;
			$duplicate_result = $wpdb->query( $sql );

			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
			foreach ( $results as $row ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_optionitemimage( optionitem_id, image1, image2, image3, image4, image5, product_images, product_id ) VALUES( %s, %s, %s, %s, %s, %s, %s, %d )', $row->optionitem_id, $row->image1, $row->image2, $row->image3, $row->image4, $row->image5, $row->product_images, $newid ) );
			}

			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_pricetier WHERE product_id = %d', $product_id ) );
			foreach ( $results as $row ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_pricetier( product_id, price, quantity) VALUES( %d, %s, %s )', $newid, $row->price, $row->quantity ) );
			}

			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_categoryitem WHERE product_id = %d', $product_id ) );
			foreach ( $results as $row ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_categoryitem( product_id, category_id ) VALUES( %d, %d )', $newid, $row->category_id ) ); 
			}
			wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */

			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_roleprice WHERE product_id = %d', $product_id));
			foreach ( $results as $row ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_roleprice( product_id, role_label, role_price ) VALUES( %d, %s, %s )', $newid, $row->role_label, $row->role_price ) ); 
			}

			/* 6.0.4: each variant keeps its own settings ( only the choices and the stock were copied, so the copy's variants lost
			 * their prices, switches, weights, costs and pictures ). A variant SKU gets "-copy"; a Square id is never copied. */
			$variant_columns = array( 'optionitem_id_1', 'optionitem_id_2', 'optionitem_id_3', 'optionitem_id_4', 'optionitem_id_5', 'quantity', 'sku', 'price', 'is_enabled', 'is_stock_tracking_enabled', 'reorder_point', 'weight', 'cost', 'image', 'google_merchant' );
			$variant_skus    = array();
			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d ORDER BY optionitemquantity_id ASC', $product_id ) );
			foreach ( $results as $row ) {
				$variant = array( 'product_id' => (int) $newid );
				foreach ( $variant_columns as $column ) {
					if ( property_exists( $row, $column ) ) {
						$variant[ $column ] = $row->{ $column };
					}
				}
				if ( isset( $variant['sku'] ) && '' !== (string) $variant['sku'] ) {
					$variant['sku'] = $this->duplicate_variant_sku( (string) $variant['sku'], $variant_skus );
				}
				$wpdb->insert( 'ec_optionitemquantity', $variant );
			}

			$replace_ids = array();
			$logic_rows  = array();
			$results = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option_to_product WHERE product_id = %d ORDER BY option_to_product_id ASC', $product_id ) );
			foreach ( $results as $row ) {
				if ( $wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( option_id, product_id, role_label, option_order, conditional_logic ) VALUES( %d, %d, %s, %d, %s )', $row->option_id, $newid, $row->role_label, $row->option_order, $row->conditional_logic ) ) ) {
					$replace_ids[ (int) $row->option_to_product_id ] = (int) $wpdb->insert_id;
					if ( $row->conditional_logic ) {
						$logic_rows[ (int) $wpdb->insert_id ] = $row->conditional_logic;
					}
				}
				do_action( 'wp_easycart_option_to_product_created', (int) $row->option_id, (int) $newid );
			}
			/* 6.0.7: each copied modifier's rules name the copy's own modifiers. The rules were read with stripslashes() and
			 * count( $meta->rules ), so a rule set without a rule list ( {"enabled":true} ) or a typed value with a quote threw a
			 * TypeError on PHP 8 after the product, its variants and modifiers were copied: WordPress stopped, the copy kept the
			 * original's store page and no listener ran ( a customer's report ). */
			foreach ( $logic_rows as $new_row_id => $logic ) {
				$copied_logic = $this->duplicate_conditional_logic( $logic, $replace_ids );
				if ( null !== $copied_logic ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET conditional_logic = %s WHERE option_to_product_id = %d', $copied_logic, $new_row_id ) );
				}
			}

			$status = ( $product->activate_in_store ) ? 'publish' : 'private';
			$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', wp_unslash( strtolower( $product->title ) ) ) ) );
			while ( substr( $post_slug, -1 ) == '-' ) {
				$post_slug = substr( $post_slug, 0, strlen( $post_slug ) - 1 );
			}
			while ( substr( $post_slug, 0, 1 ) == '-' ) {
				$post_slug = substr( $post_slug, 1, strlen( $post_slug ) );
			}
			if ( $post_slug == '' ) {
				$post_slug = rand( 1000000, 9999999 );
			}
			/* 6.0.7: an address no store page has. Only the guid was compared, and a page made by wp_insert_post() has a ?p= guid,
			 * so the copy took the original's post_name and its link opened the original. */
			$post_slug = wp_unique_post_slug( (string) $post_slug, 0, $status, 'ec_store', 0 );
			$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
			if ( strstr( $store_page, '?' ) ) {
				$guid = $store_page . '&model_number=' . $randmodel;
			} else if ( substr( $store_page, strlen( $store_page ) - 1 ) == '/' ) {
				$guid = $store_page . $post_slug;
			} else {
				$guid = $store_page . '/' . $post_slug;
			}
			$guid = strtolower( $guid );
			$post_slug_orig = $post_slug;
			$guid_orig = $guid;
			$guid = $guid . '/';
			$i=1;
			while ( $guid_check = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.guid = %s', $guid ) ) ) {
				$guid = $guid_orig . '-' . $i . '/';
				$post_slug = $post_slug_orig . '-' . $i;
				$i++;
			} 

			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . 'posts( post_content, post_status, post_title, post_name, guid, post_type, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, NOW(), UTC_TIMESTAMP(), NOW(), UTC_TIMESTAMP(), "closed" )', '[ec_store modelnumber="' . $randmodel . '"]', $status, wp_easycart_language()->convert_text( wp_unslash( $product->title ) ), $post_slug, $guid, 'ec_store' ) );
			$post_id = $wpdb->insert_id;
			clean_post_cache( $post_id );
			wp_set_post_tags( $post_id, array( 'product' ), true );

			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET post_id = %d WHERE product_id = %d', $post_id, $newid ) );

			/* 6.0.3: the copy gets its own Stripe product when it is first sold or saved: wpeasycart_product_duplicated clears the
			 * Stripe ids it copied ( wp_easycart_subscription_prices::forget_copied_ids() ). The copy used to save the whole Stripe
			 * answer instead of its id, and share the original's Stripe product in the other mode. */

			/**
			 * A product was duplicated: its options, images and store page are copied. Extensions copy their own rows here
			 * ( Tabs copies the product's tabs ).
			 *
			 * @since 6.0.2
			 * @param int $newid      The new product.
			 * @param int $product_id The product it was copied from.
			 */
			do_action( 'wpeasycart_product_duplicated', (int) $newid, (int) $product_id );

			$args = array( 'success' => 'product-duplicated' );

			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}

		/**
		 * A copied modifier's conditional rules, naming the copy's own modifiers. The rules are JSON as the editors save them
		 * ( WP EasyCart's json_encode(), WP EasyCart PRO's JSON.stringify() ), never slashed, so they are read as they are: the
		 * stripslashes() before turned "Café" into "Cafu00e9" and broke a value with a quote. A rule that names a modifier the
		 * original no longer has is left as it was, and rules that are not a rule set ( no rule list, not JSON ) stay as copied.
		 *
		 * @since 6.0.7
		 * @param string $logic       The original modifier's ec_option_to_product.conditional_logic.
		 * @param array  $replace_ids The original's option_to_product_id => the copy's.
		 * @return string|null The copy's rules, null when they stay as copied.
		 */
		private function duplicate_conditional_logic( $logic, $replace_ids ) {
			$meta = json_decode( (string) $logic );
			if ( ! is_object( $meta ) ) {
				$meta = json_decode( stripslashes( (string) $logic ) );
			}
			if ( ! is_object( $meta ) || ! isset( $meta->rules ) || ! is_array( $meta->rules ) ) {
				return null;
			}
			$changed = false;
			foreach ( $meta->rules as $rule ) {
				if ( ! is_object( $rule ) || ! isset( $rule->option_id ) || ! is_numeric( $rule->option_id ) || ! isset( $replace_ids[ (int) $rule->option_id ] ) ) {
					continue;
				}
				$new_id          = $replace_ids[ (int) $rule->option_id ];
				$rule->option_id = is_string( $rule->option_id ) ? (string) $new_id : $new_id;
				$changed         = true;
			}
			return $changed ? wp_json_encode( $meta ) : null;
		}

		/**
		 * A copied variant's SKU: the original's with "-copy" ( then "-copy-2" … ), one no variant and no product uses yet.
		 *
		 * @since 6.0.4
		 * @param string $sku   The original variant's SKU.
		 * @param array  $taken SKUs given out in this copy ( lower case => true ), updated.
		 * @return string '' when no free one was found.
		 */
		private function duplicate_variant_sku( $sku, &$taken ) {
			global $wpdb;
			for ( $n = 1; $n <= 100; $n++ ) {
				$suffix    = ( 1 === $n ) ? '-copy' : '-copy-' . $n;
				$candidate = substr( $sku, 0, 255 - strlen( $suffix ) ) . $suffix;
				$key       = strtolower( $candidate );
				if ( isset( $taken[ $key ] ) ) {
					continue;
				}
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT optionitemquantity_id FROM ec_optionitemquantity WHERE sku = %s LIMIT 1', $candidate ) ) || $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $candidate ) ) ) {
					continue;
				}
				$taken[ $key ] = true;
				return $candidate;
			}
			return '';
		}

		/**
		 * The product's own store page follows its title, SKU ( the page's [ec_store modelnumber] shortcode ) and status, as
		 * the editor's General save writes them. Only the product's own page is written ( WP_EasyCart_Post_Sync ), never
		 * whatever post its row names; a product without one is left to Diagnostics › Fix product pages. A page that is
		 * not published or private ( a draft, the trash ) keeps its status.
		 *
		 * @since 6.0.4
		 * @param int $product_id  Product.
		 * @param int $own_post_id Its own page, when the caller found it before changing the row ( 0 = find it now ).
		 * @return int The page written, 0 when none.
		 */
		public function sync_product_post( $product_id, $own_post_id = 0 ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, post_id, title, model_number, activate_in_store FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $product ) {
				return 0;
			}
			$own_post_id = (int) $own_post_id;
			if ( ! $own_post_id && function_exists( 'wp_easycart_post_sync' ) ) {
				$own_post_id = (int) wp_easycart_post_sync()->find_own_post( 'product', (int) $product->product_id, (int) $product->post_id );
			}
			if ( ! $own_post_id ) {
				return 0;
			}
			$status = (string) get_post_status( $own_post_id );
			if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
				$status = (int) $product->activate_in_store ? 'publish' : 'private';
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_content = %s, post_title = %s, post_status = %s, post_modified = NOW(), post_modified_gmt = UTC_TIMESTAMP() WHERE ID = %d AND post_type = %s', '[ec_store modelnumber="' . $product->model_number . '"]', wp_easycart_language()->convert_text( $product->title ), $status, $own_post_id, 'ec_store' ) );
			clean_post_cache( $own_post_id );
			return $own_post_id;
		}

		/**
		 * The tables a product owns rows in, beside ec_product itself.
		 *
		 * @since 6.0.1
		 * @return array
		 */
		public static function child_tables() {
			return array( 'ec_optionitemimage', 'ec_pricetier', 'ec_roleprice', 'ec_optionitemquantity', 'ec_option_to_product', 'ec_review', 'ec_affiliate_rule_to_product', 'ec_categoryitem' );
		}

		/**
		 * Everything these products own, ready to be written back: the ec_product row, the rows in each child
		 * table, and the store page with its meta and terms. Feeds the 15-minute undo on the product list.
		 *
		 * @since 6.0.1
		 * @param array $product_ids Product ids.
		 * @return array
		 */
		public static function product_snapshot( $product_ids ) {
			global $wpdb;
			$snapshot = array( 'products' => array(), 'rows' => array(), 'posts' => array(), 'meta' => array(), 'terms' => array() );
			foreach ( (array) $product_ids as $product_id ) {
				$product_id = (int) $product_id;
				if ( ! $product_id ) {
					continue;
				}
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ), ARRAY_A );
				if ( ! $row ) {
					continue;
				}
				$snapshot['products'][] = $row;
				foreach ( self::child_tables() as $table ) {
					if ( ! isset( $snapshot['rows'][ $table ] ) ) {
						$snapshot['rows'][ $table ] = array();
					}
					$child = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE product_id = %d', $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name comes from child_tables().
					$snapshot['rows'][ $table ] = array_merge( $snapshot['rows'][ $table ], (array) $child );
				}
				$post_id = (int) $row['post_id'];
				if ( ! $post_id ) {
					continue;
				}
				$post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $wpdb->posts WHERE ID = %d", $post_id ), ARRAY_A );
				if ( ! $post || 'ec_store' !== $post['post_type'] ) {
					continue; /* 6.0.4: an Undo only ever puts back the product's own store page */
				}
				$snapshot['posts'][ $post_id ] = $post;
				$snapshot['meta'][ $post_id ] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d", $post_id ), ARRAY_A );
				$terms = array();
				foreach ( get_object_taxonomies( 'ec_store' ) as $taxonomy ) {
					$term_ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
						$terms[ $taxonomy ] = array_map( 'intval', $term_ids );
					}
				}
				$snapshot['terms'][ $post_id ] = $terms;
			}
			/* 6.0.2: the products' own option sets are deleted with them; keep them for the Undo too. */
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				$snapshot['owned_sets'] = wp_easycart_product_writer::owned_sets_snapshot( $product_ids );
			}
			return $snapshot;
		}

		/**
		 * Filter: wp_easycart_admin_undo_restore_product. Writes the product rows back with their original ids and
		 * recreates the store page at the id the rows still point at, so links and menus keep working.
		 *
		 * @since 6.0.1
		 * @param mixed $result   Null until something handles it.
		 * @param array $snapshot From product_snapshot().
		 * @return string|WP_Error
		 */
		public static function restore_products( $result, $snapshot ) {
			global $wpdb;
			if ( empty( $snapshot['products'] ) ) {
				return new WP_Error( 'empty', __( 'There is nothing to put back.', 'wp-easycart' ) );
			}
			$restored = 0;
			$back     = array();
			foreach ( $snapshot['products'] as $row ) {
				$product_id = (int) $row['product_id'];
				if ( ! $product_id || $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
					continue; /* already back */
				}
				$old_post_id = (int) $row['post_id'];
				if ( $old_post_id && isset( $snapshot['posts'][ $old_post_id ] ) && ! get_post( $old_post_id ) ) {
					$postarr = $snapshot['posts'][ $old_post_id ];
					unset( $postarr['ID'] );
					$postarr['import_id'] = $old_post_id;
					$new_post_id = wp_insert_post( wp_slash( $postarr ) );
					if ( ! is_wp_error( $new_post_id ) && $new_post_id ) {
						$new_post_id = (int) $new_post_id;
						$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $new_post_id ) );
						foreach ( (array) ( isset( $snapshot['meta'][ $old_post_id ] ) ? $snapshot['meta'][ $old_post_id ] : array() ) as $meta ) {
							$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $new_post_id, 'meta_key' => $meta['meta_key'], 'meta_value' => $meta['meta_value'] ) );
						}
						wp_cache_delete( $new_post_id, 'post_meta' );
						foreach ( (array) ( isset( $snapshot['terms'][ $old_post_id ] ) ? $snapshot['terms'][ $old_post_id ] : array() ) as $taxonomy => $term_ids ) {
							wp_set_object_terms( $new_post_id, $term_ids, $taxonomy, false );
						}
						$row['post_id'] = $new_post_id;
					}
				}
				$wpdb->insert( 'ec_product', $row );
				$back[ $product_id ] = true;
				$restored++;
				do_action( 'wpeasycart_product_restored', $product_id );
			}
			foreach ( (array) $snapshot['rows'] as $table => $rows ) {
				if ( ! in_array( $table, self::child_tables(), true ) ) {
					continue;
				}
				foreach ( (array) $rows as $row ) {
					if ( isset( $row['product_id'] ) && isset( $back[ (int) $row['product_id'] ] ) ) {
						$wpdb->insert( $table, $row );
					}
				}
			}
			if ( ! empty( $snapshot['owned_sets'] ) && class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::restore_owned_sets( $snapshot['owned_sets'], array_keys( $back ) ); /* 6.0.2 */
			}
			wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */
			/* translators: %d: number of products put back. */
			return sprintf( _n( '%d product restored.', '%d products restored.', $restored, 'wp-easycart' ), $restored );
		}

		public function delete_product() {
			global $wpdb;

			$product_id = (int) $_GET['product_id'];		
			$post_id = $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', $product_id ) );
			$snapshot = self::product_snapshot( array( $product_id ) ); /* 6.0.1: kept for 15 minutes so the list can offer an Undo. */
			do_action( 'wpeasycart_product_deleting', $product_id );

			/* 6.0.4: only the product's own page is deleted, never a page, menu item or image a wrong link points at. */
			if ( $post_id ) {
				wp_easycart_post_sync()->delete( 'product', $product_id, (int) $post_id, true );
			}

			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_review WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_affiliate_rule_to_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d', $product_id ) );
			wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */
			do_action( 'wpeasycart_product_deleted', $product_id );

			$args = array( 'success' => 'product-deleted' );
			if ( ! empty( $snapshot['products'] ) && class_exists( 'wp_easycart_admin_undo' ) ) {
				$args['undo'] = wp_easycart_admin_undo::store( 'product', $snapshot );
			}

			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}

		public function bulk_delete_product() {
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.
			$query_vars = array();
			$snapshot = self::product_snapshot( $bulk_ids ); /* 6.0.1: one Undo for the whole batch. */

			global $wpdb;
			$errors = 0;
			foreach ( $bulk_ids as $bulk_id ) {
				$bulk_id = (int) $bulk_id;
				$post_id = $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', $bulk_id ) );
				do_action( 'wpeasycart_product_deleting', $bulk_id );

				if ( $post_id ) { /* 6.0.4: only the product's own page */
					wp_easycart_post_sync()->delete( 'product', $bulk_id, (int) $post_id, true );
				}

				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_product WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_review WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_affiliate_rule_to_product WHERE product_id = %d', $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d', $bulk_id ) );
				wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */
				do_action( 'wpeasycart_product_deleted', $bulk_id );
			}

			$args = array( 'success' => 'product-deleted' );
			if ( ! empty( $snapshot['products'] ) && class_exists( 'wp_easycart_admin_undo' ) ) {
				$args['undo'] = wp_easycart_admin_undo::store( 'product', $snapshot );
			}

			if ( isset( $_GET['pagenum'] ) ) {
				$args['pagenum'] = (int) $_GET['pagenum'];
			}
			$valid_orderby = array( 'title', 'stock_quantity', 'price', 'model_number', 'is_visible', 'product_id' );
			if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $valid_orderby ) ) {
				$args['orderby'] = sanitize_text_field( $_GET['orderby'] );
			}
			if ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) {
				$args['order'] = 'desc';
			} else {
				$args['order'] = 'asc';
			}
			if ( isset( $_GET['s'] ) ) {
				$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			}
			return $args;
		}
		
		public function save_product_settings_v2() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}

			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-settings-products' ) ) {
				return false;
			}

			$options = array(
				'ec_option_customer_review_require_login', 'ec_option_customer_review_show_user_name', 'ec_option_customer_review_notification',
				'ec_option_stock_removed_in_cart',
				'ec_option_hide_price_seasonal', 'ec_option_hide_price_inquiry', 'ec_option_show_multiple_vat_pricing', 'ec_option_tiered_price_format', 'ec_option_tiered_price_by_option',
				'ec_option_show_breadcrumbs', 'ec_option_show_magnification', 'ec_option_show_large_popup', 'ec_option_show_model_number', 'ec_option_short_description_below', 'ec_option_show_categories',
				'ec_option_show_manufacturer', 'ec_option_show_stock_quantity', 'ec_option_use_facebook_icon', 'ec_option_use_twitter_icon', 'ec_option_use_delicious_icon',
				'ec_option_use_myspace_icon', 'ec_option_use_linkedin_icon', 'ec_option_use_email_icon', 'ec_option_use_digg_icon', 'ec_option_use_googleplus_icon', 'ec_option_use_pinterest_icon',
				'ec_option_show_sort_box', 'ec_option_product_filter_0', 'ec_option_product_filter_1', 'ec_option_product_filter_2', 'ec_option_product_filter_3',
				'ec_option_product_filter_4', 'ec_option_product_filter_5', 'ec_option_product_filter_6', 'ec_option_product_filter_7', 'ec_option_product_filter_8', 'ec_option_short_description_on_product',
				'ec_option_show_featured_categories', 'ec_option_enable_product_paging', 'ec_option_hide_out_of_stock',
				'ec_option_display_as_catalog', 'ec_option_subscription_one_only',
				'ec_option_enable_product_paging', 'ec_option_show_store_sidebar', 'ec_option_store_sidebar_filter_clear', 'ec_option_store_sidebar_include_location', 'ec_option_store_sidebar_include_search', 'ec_option_store_sidebar_include_categories',
				'ec_option_sidebar_include_categories_first', 'ec_option_sidebar_include_option_filters', 'ec_option_enable_inventory_notification', 'ec_option_product_add_to_cart_enable_quantity', 'ec_option_sidebar_include_category_filters', 'ec_option_product_no_checkout_button', 'ec_option_redirect_add_to_cart', 'ec_option_addtocart_return_to_product', 'ec_option_store_sidebar_include_manufacturers', 'ec_option_show_promotion_discount_total', 'ec_option_show_coupon_discount_total',
			);
			$options_text = array(
				'ec_option_tempcart_stock_hours', 'ec_option_tempcart_stock_timeframe',
				'ec_option_model_number_extension', 'ec_option_product_details_sizing',
				'ec_option_default_store_filter',
				'ec_option_product_image_default',
				'ec_option_enable_product_paging_per_page', 'ec_option_store_sidebar_position',
				'ec_option_sidebar_category_filter_id', 'ec_option_sidebar_category_filter_method', 'ec_option_sidebar_category_filter_open',
				'ec_option_vacation_mode_button_text', 'ec_option_vacation_mode_banner_text',
			);

			if ( isset( $_POST['update_var'] ) && in_array( $_POST['update_var'], $options ) ) {
				$val = ( isset( $_POST['val'] ) && $_POST['val'] == '1' ) ? 1 : 0;
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			} else if ( isset( $_POST['update_var'] ) && in_array( $_POST['update_var'], $options_text ) ) {
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), sanitize_text_field( wp_unslash( $_POST['val'] ) ) );
			} else if ( isset( $_POST['update_var'] ) && $_POST['update_var'] == 'ec_option_restrict_store' ) {
				$val = ( isset( $_POST['val'] ) && is_array( $_POST['val'] ) ) ? implode( '***', $_POST['val'] ) : '';
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			} else if ( isset( $_POST['update_var'] ) && $_POST['update_var'] == 'ec_option_store_sidebar_categories' ) {
				$val = ( isset( $_POST['val'] ) && is_array( $_POST['val'] ) ) ? implode( ',', $_POST['val'] ) : '';
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			} else if ( isset( $_POST['update_var'] ) && $_POST['update_var'] == 'ec_option_store_sidebar_manufacturers' ) {
				$val = ( isset( $_POST['val'] ) && is_array( $_POST['val'] ) ) ? implode( ',', $_POST['val'] ) : '';
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			} else if ( isset( $_POST['update_var'] ) && $_POST['update_var'] == 'ec_option_store_sidebar_option_filters' ) {
				$val = ( isset( $_POST['val'] ) && is_array( $_POST['val'] ) ) ? implode( ',', $_POST['val'] ) : '';
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			}
		}

		public function add_menu_js() {
			global $wpdb;
			$menus = $wpdb->get_results( 'SELECT ec_menulevel1.menulevel1_id as id, ec_menulevel1.name as text FROM ec_menulevel1 ORDER BY ec_menulevel1.name ASC' );
			$submenus = $wpdb->get_results( 'SELECT ec_menulevel2.menulevel2_id as id, ec_menulevel2.menulevel1_id AS parent_id, ec_menulevel2.name as text FROM ec_menulevel2 ORDER BY ec_menulevel2.menulevel1_id ASC, ec_menulevel2.name ASC' );
			$subsubmenus = $wpdb->get_results( 'SELECT ec_menulevel3.menulevel3_id as id, ec_menulevel3.menulevel2_id AS parent_id, ec_menulevel3.name as text FROM ec_menulevel3 ORDER BY ec_menulevel3.menulevel2_id ASC, ec_menulevel3.name ASC' );

			echo '<script>';
			echo 'var menulevel1 = [';
			for ( $i = 0; $i < count( $menus ); $i++ ) {
				if ( $i != 0 )
					echo ', ';
				echo '{ id:' . esc_attr( $menus[ $i ]->id ) . ", text:'" . esc_attr( str_replace( "'", "\'", $menus[ $i ]->text ) ) . "' }";
			}
			echo '];';

			echo 'var menulevel2 = [';
			for ( $i = 0; $i < count( $submenus ); $i++ ) {
				if ( $i != 0 )
					echo ', ';
				echo '{ id:' . esc_attr( $submenus[ $i ]->id ) . ", text:'" . esc_attr( str_replace( "'", "\'", $submenus[ $i ]->text ) ) . "', parent_id:" . esc_attr( $submenus[ $i ]->parent_id ) . ' }';
			}
			echo '];';

			echo 'var menulevel3 = [';
			for ( $i = 0; $i < count( $subsubmenus ); $i++ ) {
				if ( $i != 0 )
					echo ', ';
				echo '{ id:' . esc_attr( $subsubmenus[ $i ]->id ) . ", text:'" . esc_attr( str_replace( "'", "\'", $subsubmenus[ $i ]->text ) ) . "', parent_id:" . esc_attr( $subsubmenus[ $i ]->parent_id ) . ' }';
			}
			echo '];';
			echo "jQuery( document ).ready( function() {
				/* Load Select2 Menu CBs (if applicable) */
				if ( jQuery( document.getElementById( 'menulevel1_id_1' ) ).length ) {
					if ( jQuery( document.getElementById( 'menulevel1_id_1' ) ).val() == '0' ) { // Clear 2 & 3
						jQuery( '#ec_admin_row_menulevel1_id_2 select option' ).remove();
						jQuery( '#ec_admin_row_menulevel1_id_3 select option' ).remove();

					} else { // Update Menu 2 Options
						for ( i = 0; i < menulevel2.length; i++ ) {
							if ( menulevel2[i].parent_id != jQuery( document.getElementById( 'menulevel1_id_1' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel1_id_2 select option[value=\"' + menulevel2[i].id + '\"]' ).remove();
							}
						}
					}

					if ( jQuery( document.getElementById( 'menulevel1_id_2' ) ).val() == '0' ) { // Clear 3
						jQuery( '#ec_admin_row_menulevel1_id_3 select option' ).remove();

					} else { // Update Menu 3 Options
						for ( i = 0; i < menulevel3.length; i++ ) {
							if ( menulevel3[i].parent_id != jQuery( document.getElementById( 'menulevel1_id_2' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel1_id_3 select option[value=\"' + menulevel3[i].id + '\"]' ).remove();
							}
						}
					}

					if ( jQuery( document.getElementById( 'menulevel2_id_1' ) ).val() == '0' ) { // Clear 2 & 3
						jQuery( '#ec_admin_row_menulevel2_id_2 select option' ).remove();
						jQuery( '#ec_admin_row_menulevel2_id_3 select option' ).remove();

					} else { // Update Menu 2 Options
						for ( i = 0; i < menulevel2.length; i++ ) {
							if ( menulevel2[i].parent_id != jQuery( document.getElementById( 'menulevel2_id_1' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel2_id_2 select option[value=\"' + menulevel2[i].id + '\"]' ).remove();
							}
						}
					}

					if ( jQuery( document.getElementById( 'menulevel2_id_2' ) ).val() == '0' ) { // Clear 3
						jQuery( '#ec_admin_row_menulevel2_id_3 select option' ).remove();

					} else { // Update Menu 3 Options
						for ( i = 0; i < menulevel3.length; i++ ) {
							if ( menulevel3[i].parent_id != jQuery( document.getElementById( 'menulevel2_id_2' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel2_id_3 select option[value=\"' + menulevel3[i].id + '\"]' ).remove();
							}
						}
					}

					if ( jQuery( document.getElementById( 'menulevel3_id_1' ) ).val() == '0' ) { // Clear 2 & 3
						jQuery( '#ec_admin_row_menulevel3_id_2 select option' ).remove();
						jQuery( '#ec_admin_row_menulevel3_id_3 select option' ).remove();

					} else { // Update Menu 2 Options
						for ( i = 0; i < menulevel2.length; i++ ) {
							if ( menulevel2[i].parent_id != jQuery( document.getElementById( 'menulevel3_id_1' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel3_id_2 select option[value=\"' + menulevel2[i].id + '\"]' ).remove();
							}
						}
					}

					if ( jQuery( document.getElementById( 'menulevel3_id_2' ) ).val() == '0' ) { // Clear 3
						jQuery( '#ec_admin_row_menulevel3_id_3 select option' ).remove();

					} else { // Update Menu 3 Options
						for ( i = 0; i < menulevel3.length; i++ ) {
							if ( menulevel3[i].parent_id != jQuery( document.getElementById( 'menulevel3_id_2' ) ).val() ) {
								jQuery( '#ec_admin_row_menulevel3_id_3 select option[value=\"' + menulevel3[i].id + '\"]' ).remove();
							}
						}
					}

					// ALSO ADD ON CHANGE EVENTS TO MENU LEVEL 1 & 2 AND UPDATE CBS ON CHANGE!
					/* Update Open Panel Based on Hash */
					var hash = jQuery.trim( window.location.hash ).substr( 1, jQuery.trim( window.location.hash ).length ).replace( '-', '_' );
					if ( hash.length > 0 && jQuery( document.getElementById( 'ec_admin_product_details_options_section' ) ) )
						jQuery( document.getElementById( 'ec_admin_product_details_' + hash + '_section' ) ).show();
				}
			} );";
			echo '</script>';
		}

		public function save_new_quick_product() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$activate_in_store = (int) $_POST['ec_new_product_status'];

				// Product Type
				$product_type = (int) $_POST['ec_new_product_type'];
				$is_download = $is_donation = $is_invoice = $is_subscription = $is_giftcard = $is_deconetwork = $is_inquiry = $is_seasonal = $is_restaurant_item = $is_preorder_item = 0;
				if ( 1 == $product_type || 2 == $product_type ) {
					$is_download = 1;
				} else if ( 3 == $product_type || 4 == $product_type ) {
					$is_donation = 1;
				} else if ( 5 == $product_type || 6 == $product_type ) {
					$is_subscription = 1;
				} else if ( 7 == $product_type ) {
					$is_giftcard = 1;
				} else if ( 8 == $product_type ) {
					$is_deconetwork = 1;
				} else if ( 9 == $product_type ) {
					$is_inquiry = 1;
				} else if ( 10 == $product_type ) {
					$is_seasonal = 1;
				} else if ( 11 == $product_type ) {
					$is_restaurant_item = 1;
				} else if ( 12 == $product_type ) {
					$is_preorder_item = 1;
				}
				$post_status = ( $activate_in_store ) ? 'publish' : 'private';
				$show_on_startup = (int) $_POST['ec_new_product_featured'];
				$title = wp_easycart_escape_html( wp_unslash( $_POST['ec_new_product_title'] ) ); // Xss OK
				$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', wp_unslash( strtolower( $title ) ) ) ) );
				while ( substr( $post_slug, -1 ) == '-' ) {
					$post_slug = substr( $post_slug, 0, strlen( $post_slug ) - 1 );
				}
				while ( substr( $post_slug, 0, 1 ) == '-' ) {
					$post_slug = substr( $post_slug, 1, strlen( $post_slug ) );
				}
				if ( $post_slug == '' ) {
					$post_slug = rand( 1000000, 9999999 );
				}
				$sku = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', sanitize_text_field( wp_unslash( $_POST['ec_new_product_sku'] ) ) ) ) );
				$manufacturer = ec_admin_ecv2_resolve_manufacturer( isset( $_POST['ec_new_product_manufacturer'] ) ? (int) $_POST['ec_new_product_manufacturer'] : 0, isset( $_POST['ec_new_product_manufacturer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ec_new_product_manufacturer_name'] ) ) : '' );
				$price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_price'] ) ) );
				$list_price = isset( $_POST['ec_new_product_list_price'] ) ? wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_list_price'] ) ) ) : 0;
				$image = sanitize_text_field( wp_unslash( $_POST['ec_new_product_image'] ) );
				/* 6.0.4: the panel leaves the switch out while Settings › Admin › Quick add panel hides the shipping fields, so a
				 * classic product gets the shippable defaults below ( it always posted 0, so every product was saved not shippable ). */
				$is_shippable = isset( $_POST['ec_new_product_is_shippable'] ) ? (int) $_POST['ec_new_product_is_shippable'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_save_new_quick_product() verified the request ( verify_access() ).

				$show_stock_quantity = $stock_quantity = $use_optionitem_quantity_tracking = 0;
				if ( $_POST['ec_new_product_stock_option'] == '1' ) {
					$show_stock_quantity = 1;
					$stock_quantity = (int) $_POST['ec_new_product_stock_quantity'];
				} else if ( $_POST['ec_new_product_stock_option'] == '2' ) {
					$use_optionitem_quantity_tracking = 1;
				}

				$weight = $length = $width = $height = 0;
				if ( $is_shippable ) {
					$weight = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_weight'] ) ) );
					$length = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_length'] ) ) );
					$width = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_width'] ) ) );
					$height = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_new_product_height'] ) ) );
				}

				if ( ! isset( $_POST['ec_new_product_is_shippable'] ) && $product_type == 0 ) {
					$is_shippable = 1;
					$weight = .1;
					$length = 1;
					$width = 1;
					$height = 1;
				}

				$is_taxable = $vat_rate = 0;
				if ( $_POST['ec_new_product_is_taxable'] == '1' || $_POST['ec_new_product_is_taxable'] == '3' ) {
					$is_taxable = 1;
				}
				if ( $_POST['ec_new_product_is_taxable'] == '2' || $_POST['ec_new_product_is_taxable'] == '3' ) {
					$vat_rate = 1;
				}
				$option_type = (int) $_POST['ec_new_product_option_type'];
				$use_advanced_optionset = 0;
				$option1 = ( $option_type == '1' ) ? (int) $_POST['option1'] : 0;
				$option2 = ( $option_type == '1' ) ? (int) $_POST['option2'] : 0;
				$option3 = ( $option_type == '1' ) ? (int) $_POST['option3'] : 0;
				$option4 = ( $option_type == '1' ) ? (int) $_POST['option4'] : 0;
				$option5 = ( $option_type == '1' ) ? (int) $_POST['option5'] : 0;
				/* Free edition: two option sets per product ( PRO: five ). Enforced server-side as well as in the panel. */
				if ( '' !== apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) ) {
					$free_limit = (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 );
					if ( $free_limit < 3 ) { $option3 = 0; }
					if ( $free_limit < 4 ) { $option4 = 0; }
					if ( $free_limit < 5 ) { $option5 = 0; }
				}

				if ( ! $this->verify_model_number( $sku ) ) {
					return array( 'error' => 'model-number-error' );
				}
				$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
				if ( strstr( $store_page, '?' ) ) {
					$guid = $store_page . '&model_number=' . $sku; /* 6.0.3: the SKU just posted ( $model_number was never set here ) */
				} else if ( substr( $store_page, strlen( $store_page ) - 1 ) == '/' ) {
					$guid = $store_page . $post_slug;
				} else {
					$guid = $store_page . '/' . $post_slug;
				}
				$guid = strtolower( $guid );
				$post_slug_orig = $post_slug;
				$guid_orig = $guid;
				$guid = $guid . '/';

				$i=1;
				while( $guid_check = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.guid = %s', $guid ) ) ) {
					$guid = $guid_orig . '-' . $i . '/';
					$post_slug = $post_slug_orig . '-' . $i;
					$i++;
				} 

				$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . 'posts( post_content, post_status, post_title, post_name, guid, post_type, post_excerpt, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, %s, NOW(), UTC_TIMESTAMP(), NOW(), UTC_TIMESTAMP(), "closed" )', '[ec_store modelnumber="' . $sku . '"]', $post_status, wp_easycart_language()->convert_text( $title ), $post_slug, $guid, 'ec_store', '' ) );
				$post_id = $wpdb->insert_id;
				clean_post_cache( $post_id );
				wp_set_post_tags( $post_id, array( 'product' ), true );

				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product( activate_in_store, show_on_startup, title, model_number, manufacturer_id, price, list_price, image1, post_id, use_advanced_optionset, use_both_option_types, option_id_1, option_id_2, option_id_3, option_id_4, option_id_5, is_shippable, weight, length, width, height, is_taxable, vat_rate, show_stock_quantity, stock_quantity, use_optionitem_quantity_tracking, is_giftcard, is_download, is_donation, is_subscription_item, is_deconetwork, inquiry_mode, catalog_mode, is_restaurant_type, is_preorder_type ) VALUES( %d, %d, %s, %s, %d, %s, %s, %s, %d, %d, 1, %d, %d, %d, %d, %d, %d, %s, %s, %s, %s, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d )', $activate_in_store, $show_on_startup, $title, $sku, $manufacturer, $price, $list_price, $image, $post_id, $use_advanced_optionset, $option1, $option2, $option3, $option4, $option5, $is_shippable, $weight, $length, $width, $height, $is_taxable, $vat_rate, $show_stock_quantity, $stock_quantity, $use_optionitem_quantity_tracking, $is_giftcard, $is_download, $is_donation, $is_subscription, $is_deconetwork, $is_inquiry, $is_seasonal, $is_restaurant_item, $is_preorder_item ) );
				$product_id = $wpdb->insert_id;

				if ( $is_subscription && class_exists( 'wp_easycart_subscription_prices' ) ) {
					wp_easycart_subscription_prices::sync( $product_id ); /* 6.0.3: Stripe ids saved for the mode in use */
				}

				$option_items_1 = ( 0 != (int) $option1 ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d', (int) $option1 ) ) : array();
				$option_items_2 = ( 0 != (int) $option2 ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d', (int) $option2 ) ) : array();
				$option_items_3 = ( 0 != (int) $option3 ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d', (int) $option3 ) ) : array();
				$option_items_4 = ( 0 != (int) $option4 ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d', (int) $option4 ) ) : array();
				$option_items_5 = ( 0 != (int) $option5 ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d', (int) $option5 ) ) : array();
				$query = 'INSERT INTO ec_optionitemquantity( product_id, optionitem_id_1, optionitem_id_2, optionitem_id_3, optionitem_id_4, optionitem_id_5 ) VALUES';
				$first = true;
				for ( $a = 0; $a<count( $option_items_1 ); $a++ ) {
					if ( count( $option_items_2 ) <= 0 ) {
						if ( ! $first ) {
							$query .= ',';
						}
						$query .= $wpdb->prepare( '( %d, %d, 0, 0, 0, 0 )', (int) $product_id, $option_items_1[$a]->optionitem_id );
						$first = false;
					} else {
						for ( $b = 0; $b<count( $option_items_2 ); $b++ ) {
							if ( count( $option_items_3 ) <= 0 ) {
								if ( ! $first ) {
									$query .= ',';
								}
								$query .= $wpdb->prepare( '( %d, %d, %d, 0, 0, 0 )', (int) $product_id, $option_items_1[$a]->optionitem_id, $option_items_2[$b]->optionitem_id );
								$first = false;
							} else {
								for ( $c = 0; $c<count( $option_items_3 ); $c++ ) {
									if ( count( $option_items_4 ) <= 0 ) {
										if ( ! $first ) {
											$query .= ',';
										}
										$query .= $wpdb->prepare( '( %d, %d, %d, %d, 0, 0 )', (int) $product_id, $option_items_1[$a]->optionitem_id, $option_items_2[$b]->optionitem_id, $option_items_3[$c]->optionitem_id );
										$first = false;
									} else {
										for ( $d = 0; $d<count( $option_items_4 ); $d++ ) {
											if ( count( $option_items_5 ) <= 0 ) {
												if ( ! $first ) {
													$query .= ',';
												}
												$query .= $wpdb->prepare( '( %d, %d, %d, %d, %d, 0 )', (int) $product_id, $option_items_1[$a]->optionitem_id, $option_items_2[$b]->optionitem_id, $option_items_3[$c]->optionitem_id, $option_items_4[$d]->optionitem_id );
												$first = false;
											} else {
												for ( $e = 0; $e<count( $option_items_5 ); $e++ ) {
													if ( ! $first ) {
														$query .= ',';
													}
													$query .= $wpdb->prepare( '( %d, %d, %d, %d, %d, %d )', (int) $product_id, $option_items_1[$a]->optionitem_id, $option_items_2[$b]->optionitem_id, $option_items_3[$c]->optionitem_id, $option_items_4[$d]->optionitem_id, $option_items_5[$e]->optionitem_id );
													$first = false;
												}
											}
										}
									}
								}
							}
						}
					}
				}
				if ( ! $first ) { /* 6.0.3: a product without option sets has no combinations ( the bare INSERT was an SQL error ) */
					$wpdb->query( $query );
				}

				/* 6.0.3: modifiers ( advanced option sets, Pro ) picked with the variations in the Add New panel, in the order picked. */
				$modifier_ids = isset( $_POST['ec_new_product_modifiers'] ) ? array_values( array_unique( array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['ec_new_product_modifiers'] ) ) ) ) ) ) ) : array();
				if ( $modifier_ids && '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) ) {
					$modifier_order = 0;
					foreach ( array_slice( $modifier_ids, 0, 50 ) as $modifier_id ) {
						$modifier = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type FROM ec_option WHERE option_id = %d', $modifier_id ) );
						if ( ! $modifier || in_array( (string) $modifier->option_type, array( 'basic-combo', 'basic-swatch' ), true ) ) {
							continue;
						}
						$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( product_id, option_id, option_order ) VALUES( %d, %d, %d )', $product_id, $modifier_id, ++$modifier_order ) );
						do_action( 'wp_easycart_option_to_product_created', $modifier_id, $product_id );
					}
				}

				/* 6.0.4 ( editor plan Phase 2 ): the categories Quick add picked, before the product is announced. */
				if ( ! empty( $_POST['ec_new_product_categories'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_save_new_quick_product() verified the request ( verify_access() ).
					$new_categories = array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['ec_new_product_categories'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
					if ( $new_categories ) {
						$this->set_categories( $product_id, $new_categories );
					}
				}
				do_action( 'wpeasycart_product_added', $product_id, $sku );
				do_action( 'wpeasycart_admin_product_inserted', $product_id, $sku );

				return array( 'product_id' => $product_id, 'manufacturer_id' => (int) $manufacturer );
			}
		}

		public function save_product_details_basic() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$activate_in_store = (int) $_POST['activate_in_store'];
				$title = wp_easycart_escape_html( wp_unslash( $_POST['title'] ) ); // XSS OK
				$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', strtolower( sanitize_text_field( wp_unslash( $_POST['post_slug'] ) ) ) ) ) );
				while ( substr( $post_slug, -1 ) == '-' ) {
					$post_slug = substr( $post_slug, 0, strlen( $post_slug ) - 1 );
				}
				while ( substr( $post_slug, 0, 1 ) == '-' ) {
					$post_slug = substr( $post_slug, 1, strlen( $post_slug ) );
				}
				if ( $post_slug == '' ) {
					$post_slug = rand( 1000000, 9999999 );
				}
				$model_number = sanitize_text_field( wp_unslash( $_POST['model_number'] ) );
				$manufacturer_id = (int) $_POST['manufacturer_id'];
				$price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price'] ) ) );
				$description = wp_easycart_escape_html( wp_unslash( $_POST['description'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes

				if ( $this->verify_model_number() ) {
					if ( $product_id != '0' ) {
						$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET activate_in_store = %d, title = %s, model_number = %s, manufacturer_id = %d, price = %s, description = %s WHERE product_id = %d', $activate_in_store, $title, $model_number, $manufacturer_id, $price, $description, $product_id ) );
						if ( isset( $_POST['list_price'] ) ) {
							$list_price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['list_price'] ) ) );
							$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET list_price = %s WHERE product_id = %d', $list_price, $product_id ) );
						}
						$product_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
						/* 6.0.4: the save writes only the product's own page. A link to anything else ( a 6.0.3 CSV import gave new
						 * products a category's number, on some stores a menu item, a page or an image ) is mended first: the product's
						 * own page found again by its tag or shortcode, else a new one below. */
						$own_post_id = wp_easycart_post_sync()->find_own_post( 'product', $product_id, $product_row->post_id );
						$previous_guid = $own_post_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.ID = %d', $own_post_id ) ) : null;

						if ( $activate_in_store ) {
							$status = 'publish';
						} else {
							$status = 'private';
						}
						$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
						if ( strstr( $store_page, '?' ) ) {
							$guid = $store_page . '&model_number=' . $model_number;
						} else if ( substr( $store_page, strlen( $store_page ) - 1 ) == '/' ) {
							$guid = $store_page . $post_slug;
						} else {
							$guid = $store_page . '/' . $post_slug;
						}
						$guid = strtolower( $guid );
						$post_slug_orig = $post_slug;
						$guid_orig = $guid;
						$guid = $guid . '/';

						if ( $previous_guid != $guid ) {
							$i = 1;
							while ( $guid_check = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.guid = %s AND ' . $wpdb->prefix . 'posts.ID != %d', $guid, $own_post_id ) ) ) {
								$guid = $guid_orig . '-' . $i . '/';
								$post_slug = $post_slug_orig . '-' . $i;
								$i++;
							}
						}
						/* 6.0.8: the guid check misses a store page whose guid kept an older address ( a renamed store page ), and two pages
						 * with one name share one address, so one of them says Page not found. The name is made unique as WordPress does. */
						if ( ! strstr( $store_page, '?' ) ) {
							$unique_slug = wp_unique_post_slug( (string) $post_slug, (int) $own_post_id, $status, 'ec_store', 0 );
							if ( $unique_slug !== (string) $post_slug ) {
								$post_slug = $unique_slug;
								$guid      = strtolower( ( '/' === substr( $store_page, -1 ) ? $store_page : $store_page . '/' ) . $post_slug ) . '/';
							}
						}

						if ( $own_post_id ) {
							/* Manually Update Post */
							$previous_post = get_post( $own_post_id ); /* 6.0.8: its address before, so the old one keeps working */
							$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_content = %s, post_status = %s, post_title = %s, post_name = %s, guid = %s, post_modified = NOW(), post_modified_gmt = UTC_TIMESTAMP() WHERE ID = %d', '[ec_store modelnumber="' . $model_number . '"]', $status, wp_easycart_language()->convert_text( $title ), $post_slug, $guid, $own_post_id ) ); /* post_excerpt is the merchant's SEO field ( SEO & Marketing card ) and is never derived from the description */
							clean_post_cache( $own_post_id );
							if ( $previous_post && class_exists( 'wp_easycart_store_links' ) ) {
								wp_easycart_store_links::remember_old_slug( $own_post_id, $previous_post->post_name, (string) $post_slug, $previous_post->post_status );
							}
						} else {
							$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . 'posts( post_content, post_status, post_title, post_name, guid, post_type, post_excerpt, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, %s, NOW(), UTC_TIMESTAMP(), NOW(), UTC_TIMESTAMP(), "closed" )', '[ec_store modelnumber="' . $model_number . '"]', $status, wp_easycart_language()->convert_text( $title ), $post_slug, $guid, 'ec_store', '' ) ); /* excerpt left blank — many themes print it above the product */
							$post_id = $wpdb->insert_id;
							$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET post_id = %d WHERE product_id = %d', $post_id, $product_id ) );
							wp_easycart_post_sync()->tag_post( $post_id, 'product', $product_id ); /* 6.0.4 */
							clean_post_cache( $post_id );
							wp_set_post_tags( $post_id, array( 'product' ), true );
						}

						/* 6.0.3: the Stripe price and name follow the product, with the ids of the mode in use ( this save wrote the live
						 * price id in test mode, and checked a price it never fetched ). */
						if ( $product_row->is_subscription_item && class_exists( 'wp_easycart_subscription_prices' ) ) {
							wp_easycart_subscription_prices::sync( $product_id );
						}
						ec_db::product_cache_changed();
						/* 6.0.4: once per request, and not for a new product's draft ( its first Save announces it as added ). */
						wp_easycart_product_writer::updated( $product_id, $model_number );
						return true;
					} else {
						if ( $activate_in_store ) {
							$status = 'publish';
						} else {
							$status = 'private';
						}
						$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', wp_unslash( strtolower( $title ) ) ) ) );
						$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
						if ( strstr( $store_page, '?' ) ) {
							$guid = $store_page . '&model_number=' . $model_number;
						} else if ( substr( $store_page, strlen( $store_page ) - 1 ) == '/' ) {
							$guid = $store_page . $post_slug;
						} else {
							$guid = $store_page . '/' . $post_slug;
						}
						$guid = strtolower( $guid );
						$post_slug_orig = $post_slug;
						$guid_orig = $guid;
						$guid = $guid . '/';
						$i=1;
						while ( $guid_check = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.guid = %s', $guid ) ) ) {
							$guid = $guid_orig . '-' . $i . '/';
							$post_slug = $post_slug_orig . '-' . $i;
							$i++;
						} 

						$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . 'posts( post_content, post_status, post_title, post_name, guid, post_type, post_excerpt, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, %s, NOW(), UTC_TIMESTAMP(), NOW(), UTC_TIMESTAMP(), "closed" )', '[ec_store modelnumber="' . $model_number . '"]', $status, wp_easycart_language()->convert_text( $title ), $post_slug, $guid, 'ec_store', '' ) ); /* excerpt left blank — many themes print it above the product */
						$post_id = $wpdb->insert_id;
						clean_post_cache( $post_id );
						wp_set_post_tags( $post_id, array( 'product' ), true );

						$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product( activate_in_store, title, model_number, manufacturer_id, price, description, post_id, show_on_startup, show_stock_quantity ) VALUES( %d, %s, %s, %d, %s, %s, %d, 1, 0 )', $activate_in_store, $title, $model_number, $manufacturer_id, $price, $description, $post_id ) );
						$product_id = $wpdb->insert_id;
						if ( $product_id ) {
							wp_easycart_post_sync()->tag_post( $post_id, 'product', $product_id ); /* 6.0.4: the page is this product's from the start */
						}
						if ( isset( $_POST['list_price'] ) && $product_id ) {
							$list_price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['list_price'] ) ) );
							if ( $list_price > 0 ) {
								$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET list_price = %s WHERE product_id = %d', $list_price, $product_id ) );
							}
						}
						do_action( 'wpeasycart_product_added', $product_id, $model_number );
						do_action( 'wpeasycart_admin_product_inserted', $product_id, $model_number );
						return $product_id;
					}

				} else {
					return false;
				}
			}
		}

		public function save_product_details_options() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$use_advanced_optionset = (int) $_POST['use_advanced_optionset'];
				$option1 = (int) $_POST['option1'];
				$option2 = (int) $_POST['option2'];
				$option3 = (int) $_POST['option3'];
				$option4 = (int) $_POST['option4'];
				$option5 = (int) $_POST['option5'];

				/* Free edition: N option sets, no modifiers, no variation stock tracking. Enforced server-side;
				 * the free Options tab warns before this save when PRO data would be removed. */
				$is_free = ( '' !== apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
				if ( $is_free ) {
					$free_limit = (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 );
					if ( $free_limit < 3 ) { $option3 = 0; }
					if ( $free_limit < 4 ) { $option4 = 0; }
					if ( $free_limit < 5 ) { $option5 = 0; }
					$use_advanced_optionset = 0;
				}

				// 6.0.2: the sets are checked first ( wp_easycart_variants::plan() ): sets that would make more variants than the
				// store allows are refused and nothing is written.
				$option_ids = array(
					1 => $option1,
					2 => $option2,
					3 => $option3,
					4 => $option4,
					5 => $option5,
				);
				if ( class_exists( 'wp_easycart_variants' ) ) {
					$plan = wp_easycart_variants::plan( $product_id, $option_ids );
					if ( is_wp_error( $plan ) ) {
						return $plan;
					}
				}

				if ( $is_free ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = 0 WHERE product_id = %d', $product_id ) );
				}

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_advanced_optionset = %d, option_id_1 = %d, option_id_2 = %d, option_id_3 = %d, option_id_4 = %d, option_id_5 = %d WHERE product_id = %d', $use_advanced_optionset, $option1, $option2, $option3, $option4, $option5, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}

				// 6.0.2: the variant rows follow the sets. Rows whose items still form a valid combination keep their SKU,
				// price, stock and settings, the rest go and missing combinations are added with no stock of their own
				// ( wp_easycart_variants::rebuild() ); before, every save deleted them all ( as it still does when the class is
				// missing ).
				if ( class_exists( 'wp_easycart_variants' ) ) {
					$rebuilt = wp_easycart_variants::rebuild( $product_id, $option_ids, array( 'inherit_stock' => false ) );
					if ( is_wp_error( $rebuilt ) ) {
						return $rebuilt;
					}
				} else {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
				}
				if ( $is_free ) {
					wp_cache_flush();
				}
				return true;
			}
			return false;
		}

		public function add_advanced_option() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$option_id = (int) $_POST['option_id'];

				/* Modifiers ( advanced option sets ) are PRO: don't attach one to a product without it. */
				if ( '' !== apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) ) {
					return false;
				}

				$highest_sort = $wpdb->get_var( $wpdb->prepare( 'SELECT option_order FROM ec_option_to_product WHERE product_id = %d ORDER BY option_order DESC', $product_id ) );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( product_id, option_id, option_order ) VALUES( %d, %d, %d )', $product_id, $option_id, $highest_sort + 1 ) );
				$option_to_product_id = $wpdb->insert_id;
				do_action( 'wp_easycart_option_to_product_created', $option_id, $product_id );
				wp_cache_flush();
				return $option_to_product_id;
			}
		}

		public function delete_advanced_option() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$option_to_product_id = (int) $_POST['option_to_product_id'];

				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE option_to_product_id = %d', $option_to_product_id ) );
				do_action( 'wp_easycart_option_to_product_deleted', $option_to_product_id );
				wp_cache_flush();
			}
		}

		public function save_product_details_images() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$use_optionitem_images = (int) $_POST['use_optionitem_images'];
				$image1 = sanitize_text_field( wp_unslash( $_POST['image1'] ) );
				$image2 = sanitize_text_field( wp_unslash( $_POST['image2'] ) );
				$image3 = sanitize_text_field( wp_unslash( $_POST['image3'] ) );
				$image4 = sanitize_text_field( wp_unslash( $_POST['image4'] ) );
				$image5 = sanitize_text_field( wp_unslash( $_POST['image5'] ) );
				$optionitem_images = ( isset( $_POST['optionitem_images'] ) ) ? (array) $_POST['optionitem_images'] : array(); // XSS OK. Forced array and each item sanitized.

				/* Free edition: only the first N image slots and no per-option image sets. Enforced here so the
				 * limit holds regardless of what the form posts ( the free Media tab warns before this save ). */
				$is_free = ( '' !== apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
				if ( $is_free ) {
					$free_limit = (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 );
					if ( $free_limit < 3 ) { $image3 = ''; }
					if ( $free_limit < 4 ) { $image4 = ''; }
					if ( $free_limit < 5 ) { $image5 = ''; }
					$use_optionitem_images = 0;
					$optionitem_images = array();
				}

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_images = %d, image1 = %s, image2 = %s, image3 = %s, image4 = %s, image5 = %s WHERE product_id = %d', $use_optionitem_images, $image1, $image2, $image3, $image4, $image5, $product_id ) );
				if ( $is_free ) {
					/* The PRO gallery lives in ec_product.product_images and the storefront prefers it over image1..5
					 * whenever it is set. A free save is an explicit return to plain images, so clear it. */
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET product_images = '' WHERE product_id = %d", $product_id ) );
				}
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
				foreach ( $optionitem_images as $optionitem_image ) {
					$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_optionitemimage( optionitem_id, product_id, image1, image2, image3, image4, image5 ) VALUES( %d, %d, %s, %s, %s, %s, %s )', 
						(int) $optionitem_image['optionitem_id'],
						$product_id,
						sanitize_text_field( wp_unslash( $optionitem_image['image1'] ) ),
						sanitize_text_field( wp_unslash( $optionitem_image['image2'] ) ),
						sanitize_text_field( wp_unslash( $optionitem_image['image3'] ) ),
						sanitize_text_field( wp_unslash( $optionitem_image['image4'] ) ),
						sanitize_text_field( wp_unslash( $optionitem_image['image5'] ) )
					) );
				}
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
				if ( $is_free ) {
					wp_cache_flush(); /* storefront product objects are cached under several keys; drop them all */
				}
			}
		}

		public function save_product_details_menus() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$menulevel1_id_1 = (int) $_POST['menulevel1_id_1'];
				$menulevel1_id_2 = (int) $_POST['menulevel1_id_2'];
				$menulevel1_id_3 = (int) $_POST['menulevel1_id_3'];
				$menulevel2_id_1 = (int) $_POST['menulevel2_id_1'];
				$menulevel2_id_2 = (int) $_POST['menulevel2_id_2'];
				$menulevel2_id_3 = (int) $_POST['menulevel2_id_3'];
				$menulevel3_id_1 = (int) $_POST['menulevel3_id_1'];
				$menulevel3_id_2 = (int) $_POST['menulevel3_id_2'];
				$menulevel3_id_3 = (int) $_POST['menulevel3_id_3'];

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET menulevel1_id_1 = %d, menulevel1_id_2 = %d, menulevel1_id_3 = %d, menulevel2_id_1 = %d, menulevel2_id_2 = %d, menulevel2_id_3 = %d, menulevel3_id_1 = %d, menulevel3_id_2 = %d, menulevel3_id_3 = %d WHERE product_id = %d', $menulevel1_id_1, $menulevel1_id_2, $menulevel1_id_3, $menulevel2_id_1, $menulevel2_id_2, $menulevel2_id_3, $menulevel3_id_1, $menulevel3_id_2, $menulevel3_id_3, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		/**
		 * Puts the product in a category ( the posted product_id and category_id when none are given ).
		 *
		 * @param int|null $product_id  6.0.4: the product.
		 * @param int|null $category_id 6.0.4: the category.
		 * @return int The ec_categoryitem row.
		 */
		public function add_category( $product_id = null, $category_id = null ) {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = ( null === $product_id ) ? (int) $_POST['product_id'] : (int) $product_id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_product_details_add_category() verified the request.
				$category_id = ( null === $category_id ) ? (int) $_POST['category_id'] : (int) $category_id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_product_details_add_category() verified the request.
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
				$category = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_category WHERE category_id = %d', $category_id ) );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_categoryitem( product_id, category_id ) VALUES( %d, %d )', $product_id, $category_id ) );
				wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */
				$category_item_id = $wpdb->insert_id;
				if ( false !== $category && false !== $product ) {
					wp_set_post_tags( $product->post_id, array( $category->category_name ), true );
				}
				return $category_item_id;
			}
		}

		/**
		 * Takes the product out of a category ( the posted product_id and category_id when none are given ).
		 *
		 * @param int|null $product_id  6.0.4: the product.
		 * @param int|null $category_id 6.0.4: the category.
		 */
		public function delete_category( $product_id = null, $category_id = null ) {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = ( null === $product_id ) ? (int) $_POST['product_id'] : (int) $product_id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_product_details_delete_category() verified the request.
				$category_id = ( null === $category_id ) ? (int) $_POST['category_id'] : (int) $category_id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_product_details_delete_category() verified the request.
				/* Smart categories: a rule-driven membership must be excluded from the rules, or the next sync re-adds it. */
				if ( class_exists( 'ec_smart_categories_support' ) ) { ec_smart_categories_support::exclude_product( $category_id, $product_id ); }
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE category_id = %d AND product_id = %d', $category_id, $product_id ) );
				wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */

				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
				$category = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_category WHERE category_id = %d', $category_id ) );
				if ( false !== $category && false !== $product ) {
					$post_tags = wp_get_post_tags( $product->post_id );
					$new_post_tags = array( 'product' );
					foreach ( $post_tags as $post_tag ) {
						if ( ! in_array( $post_tag->name, $new_post_tags ) && $category->category_name != $post_tag->name ) {
							$new_post_tags[] = $post_tag->name;
						}
					}
					wp_set_post_tags( $product->post_id, $new_post_tags, false );
				}
			}
		}

		/**
		 * The product editor's Save for categories ( 6.0.4, editor plan Phase 2: categories wait for Save like every other
		 * field ). The product ends up in exactly these categories: the ones it lacks are added and the others removed, each
		 * the way the old one-at-a-time buttons did it ( post tags, smart category exclusions ).
		 *
		 * @since 6.0.4
		 * @param int   $product_id Product.
		 * @param int[] $wanted     Category ids.
		 * @return array added, removed ( category ids ).
		 */
		public function set_categories( $product_id, $wanted ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$wanted     = array_values( array_unique( array_filter( array_map( 'intval', (array) $wanted ) ) ) );
			if ( $wanted ) {
				/* Only categories that exist. */
				$wanted = array_map( 'intval', $wpdb->get_col( 'SELECT category_id FROM ec_category WHERE category_id IN ( ' . implode( ',', $wanted ) . ' )' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- every id is an integer ( intval above ).
			}
			$current = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) );
			$added   = array_values( array_diff( $wanted, $current ) );
			$removed = array_values( array_diff( $current, $wanted ) );
			foreach ( $added as $category_id ) {
				$this->add_category( $product_id, $category_id );
			}
			foreach ( $removed as $category_id ) {
				$this->delete_category( $product_id, $category_id );
			}
			return array(
				'added'   => $added,
				'removed' => $removed,
			);
		}

		/**
		 * The product editor's Save for volume pricing and role prices ( 6.0.4, editor plan Phase 2: they wait for Save ).
		 * Each list given replaces the product's rows; null leaves that kind alone. Adding or changing a row needs WP EasyCart
		 * PRO ( price_rules_allowed() ); removing rows saved earlier never does.
		 *
		 * @since 6.0.4
		 * @param int        $product_id Product.
		 * @param array|null $tiers      quantity, price.
		 * @param array|null $roles      role, price.
		 * @return array|WP_Error tiers, roles ( how many rows each kind has now ).
		 */
		public function save_price_rules( $product_id, $tiers, $roles ) {
			/* 6.0.7: the rule lives in the product writer, which the WP EasyCart API writes through too. */
			$saved = wp_easycart_product_writer::set_price_rules( $product_id, $tiers, $roles, array( $this, 'price_rules_allowed' ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			return array(
				'tiers' => $saved['tiers'],
				'roles' => $saved['roles'],
			);
		}

		public function save_product_details_quantities() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$show_stock_quantity = 0;
				$use_optionitem_quantity_tracking = 0;
				$stock_quantity_type = sanitize_text_field( wp_unslash( $_POST['stock_quantity_type'] ) );
				if ( $stock_quantity_type == '1' )
					$show_stock_quantity = 1;
				else if ( $stock_quantity_type == '2' )
					$use_optionitem_quantity_tracking = 1;
				$stock_quantity = (int) $_POST['stock_quantity'];
				$min_purchase_quantity = (int) $_POST['min_purchase_quantity'];
				$max_purchase_quantity = (int) $_POST['max_purchase_quantity'];
				$model_number = $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				$stock_before = $wpdb->get_row( $wpdb->prepare( 'SELECT stock_quantity, show_stock_quantity FROM ec_product WHERE product_id = %d', $product_id ) );

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = %d, use_optionitem_quantity_tracking = %d, stock_quantity = %d, min_purchase_quantity = %d, max_purchase_quantity = %d WHERE product_id = %d', $show_stock_quantity, $use_optionitem_quantity_tracking, $stock_quantity, $min_purchase_quantity, $max_purchase_quantity, $product_id ) );

				/* A product-level quantity typed in the product editor is a stock change like any other:
				 * broadcast it with the same shape as wp_easycart_admin_inventory::apply_stock_change()
				 * so PRO's stock history records it. Variant tracking rolls up from its rows instead. */
				if ( $stock_before && $show_stock_quantity && (int) $stock_before->stock_quantity !== $stock_quantity ) {
					do_action( 'wpeasycart_inventory_stock_changed', array(
						'product_id'            => $product_id,
						'optionitemquantity_id' => 0,
						'old_quantity'          => (int) $stock_before->stock_quantity,
						'new_quantity'          => $stock_quantity,
						'delta'                 => $stock_quantity - (int) $stock_before->stock_quantity,
						'reason'                => ( (int) $stock_before->show_stock_quantity ) ? 'manual-set' : 'tracking-started',
						'source'                => 'manual-set',
						'note'                  => __( 'Product editor', 'wp-easycart' ),
						'user_id'               => get_current_user_id(),
					) );
				}
				do_action( 'wpeasycart_product_updated', $product_id, $model_number );
				ec_db::product_cache_changed();
			}
		}

		public function add_optionitem_quantity() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$optionitem_id_1 = ( isset( $_POST['add_new_optionitem_quantity_1'] ) ) ? (int) $_POST['add_new_optionitem_quantity_1'] : 0;
				$optionitem_id_2 = ( isset( $_POST['add_new_optionitem_quantity_2'] ) ) ? (int) $_POST['add_new_optionitem_quantity_2'] : 0;
				$optionitem_id_3 = ( isset( $_POST['add_new_optionitem_quantity_3'] ) ) ? (int) $_POST['add_new_optionitem_quantity_3'] : 0;
				$optionitem_id_4 = ( isset( $_POST['add_new_optionitem_quantity_4'] ) ) ? (int) $_POST['add_new_optionitem_quantity_4'] : 0;
				$optionitem_id_5 = ( isset( $_POST['add_new_optionitem_quantity_5'] ) ) ? (int) $_POST['add_new_optionitem_quantity_5'] : 0;
				$quantity = (int) $_POST['add_new_optionitem_quantity'];
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_optionitemquantity( product_id, optionitem_id_1, optionitem_id_2, optionitem_id_3, optionitem_id_4, optionitem_id_5, quantity ) VALUES( %d, %d, %d, %d, %d, %d, %d )', $product_id, $optionitem_id_1, $optionitem_id_2, $optionitem_id_3, $optionitem_id_4, $optionitem_id_5, $quantity ) );
				$optionitemquantity_id = $wpdb->insert_id;
				$this->update_stock_from_optionitem_quantity( $product_id );
				return $optionitemquantity_id;
			}
		}

		public function update_optionitem_quantity() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$optionitemquantity_id = (int) $_POST['optionitemquantity_id'];
				$quantity = (int) $_POST['quantity'];
				$previous_quantity = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM ec_optionitemquantity WHERE optionitemquantity_id = %d', $optionitemquantity_id ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET quantity = %d WHERE optionitemquantity_id = %d', $quantity, $optionitemquantity_id ) );
				$this->update_stock_from_optionitem_quantity( $product_id );
				/* Keep the low stock / out of stock alerts in step with this edit ( 6.0.0 ). */
				if ( function_exists( 'wp_easycart_notifications' ) ) {
					wp_easycart_notifications()->check_optionitem_stock( $optionitemquantity_id, $quantity < $previous_quantity );
				}
			}
		}

		public function delete_optionitem_quantity() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$optionitemquantity_id = (int) $_POST['optionitemquantity_id'];
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE optionitemquantity_id = %d', $optionitemquantity_id ) );
				$this->update_stock_from_optionitem_quantity( $product_id );
			}
		}

		public function update_stock_from_optionitem_quantity( $product_id ) {
			global $wpdb;
			$total = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( ec_optionitemquantity.quantity ) as quantity FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = %d WHERE product_id = %d', $total, $product_id ) );
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( $product ) {
				ec_db::product_cache_changed();
			}
		}

		public function save_product_details_pricing() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$model_number = $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				$list_price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['list_price'] ) ) );
				$login_for_pricing = ( isset( $_POST['login_for_pricing'] ) && $_POST['login_for_pricing'] == '1' ) ? 1 : 0;
				$valid_user_levels = array();
				if ( isset( $_POST['login_for_pricing_user_level'] ) && is_array( $_POST['login_for_pricing_user_level'] ) ) {
					foreach ( (array) $_POST['login_for_pricing_user_level'] as $user_role ) { // XSS OK. Forced array and each item sanitized.
						if ( wp_easycart_admin_verification()->valid_user_role( sanitize_text_field( wp_unslash( $user_role ) ) ) ) {
							$valid_user_levels[] = sanitize_text_field( wp_unslash( $user_role ) );
						}
					}
				}

				$login_for_pricing_user_level = json_encode( $valid_user_levels );
				$login_for_pricing_label = sanitize_text_field( wp_unslash( $_POST['login_for_pricing_label'] ) );
				$enable_price_label = (int) apply_filters( 'wp_easycart_admin_product_custom_price_label_save', 0, $_POST['enable_price_label'] );
				$replace_price_label = (int) $_POST['replace_price_label'];
				$custom_price_label = wp_easycart_escape_html( wp_unslash( $_POST['custom_price_label'] ) ); // XSS OK

				$show_custom_price_range = 0;
				if ( isset( $_POST['show_custom_price_range'] ) && $_POST['show_custom_price_range'] == '1' )
					$show_custom_price_range = 1;

				$price_range_low = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price_range_low'] ) ) );
				$price_range_high = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price_range_high'] ) ) );

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET list_price = %s, show_custom_price_range = %d, price_range_low = %s, price_range_high = %s, login_for_pricing = %s, login_for_pricing_user_level = %s, login_for_pricing_label = %s, enable_price_label = %d, replace_price_label = %d, custom_price_label = %s WHERE product_id = %d', $list_price, $show_custom_price_range, $price_range_low, $price_range_high, $login_for_pricing, $login_for_pricing_user_level, $login_for_pricing_label, $enable_price_label, $replace_price_label, $custom_price_label, $product_id ) );
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_save_product_details_pricing() verified the nonce.
				if ( isset( $_POST['product_cost'] ) ) { /* 6.0.2: Cost per item */
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET product_cost = %s WHERE product_id = %d', max( 0, (float) wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['product_cost'] ) ) ) ), $product_id ) );
				}
				if ( isset( $_POST['unit_measure'] ) && class_exists( 'wp_easycart_unit_price' ) && wp_easycart_unit_price::ready() ) { /* 6.0.5: unit price ( admin review M16 ) */
					$unit_raw     = str_replace( ',', '.', trim( sanitize_text_field( wp_unslash( $_POST['unit_measure'] ) ) ) ); /* a decimal comma too; never below 0 */
					$unit_measure = is_numeric( $unit_raw ) ? max( 0, round( (float) $unit_raw, 4 ) ) : 0;
					$unit_unit    = wp_easycart_unit_price::clean_unit( isset( $_POST['unit_measure_unit'] ) ? sanitize_text_field( wp_unslash( $_POST['unit_measure_unit'] ) ) : '' );
					$unit_base    = wp_easycart_unit_price::clean_base( isset( $_POST['unit_base'] ) ? sanitize_text_field( wp_unslash( $_POST['unit_base'] ) ) : '' );
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET unit_measure = %s, unit_measure_unit = %s, unit_base = %s WHERE product_id = %d', number_format( $unit_measure, 4, '.', '' ), $unit_unit, $unit_base, $product_id ) );
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				do_action( 'wpeasycart_product_updated', $product_id, $model_number );
				ec_db::product_cache_changed();
			}
		}

		/**
		 * Whether volume tiers and role prices can be added or changed ( 6.0.2: Pro; prices saved earlier keep applying
		 * and can still be removed ).
		 *
		 * @since 6.0.2
		 * @param string $kind tiers|roles, for the refusal.
		 * @return true|WP_Error
		 */
		public function price_rules_allowed( $kind = 'roles' ) {
			if ( ! class_exists( 'wp_easycart_admin_pro_gate' ) || ! method_exists( 'wp_easycart_admin_pro_gate', 'price_rules' ) ) {
				return true;
			}
			$gate = wp_easycart_admin_pro_gate::price_rules();
			if ( 'enabled' === $gate['state'] ) {
				return true;
			}
			return new WP_Error( 'price_rules_locked', wp_easycart_admin_pro_gate::price_rules_message( $kind ), array( 'state' => $gate['state'] ) );
		}

		public function add_price_tier() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				$allowed = $this->price_rules_allowed( 'tiers' );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_admin_new_price_tier_price'] ) ) );
				$quantity = (int) $_POST['ec_admin_new_price_tier_quantity'];

				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_pricetier( product_id, price, quantity ) VALUES( %d, %s, %s )', $product_id, $price, $quantity ) );
				wp_cache_delete( 'wpeasycart-pricetiers' );
				return $wpdb->insert_id;
			}
		}

		public function update_price_tier() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				$allowed = $this->price_rules_allowed( 'tiers' );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
				global $wpdb;
				$pricetier_id = (int) $_POST['pricetier_id'];
				$product_id = (int) $_POST['product_id'];
				$quantity = (int) $_POST['quantity'];
				$price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price'] ) ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_pricetier SET quantity = %s, price = %s WHERE pricetier_id = %d AND product_id = %d', $quantity, $price, $pricetier_id, $product_id ) );
				wp_cache_delete( 'wpeasycart-pricetiers' );
			}
		}

		public function delete_price_tier() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$pricetier_id = (int) $_POST['pricetier_id'];
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE pricetier_id = %d', $pricetier_id ) );
				wp_cache_delete( 'wpeasycart-pricetiers' );
			}
		}

		public function add_role_price() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				$allowed = $this->price_rules_allowed( 'roles' );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$role_label = isset( $_POST['add_new_role_price_role'] ) ? sanitize_text_field( wp_unslash( $_POST['add_new_role_price_role'] ) ) : '';
				$role_price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['ec_admin_new_role_price'] ) ) );

				/* 6.0.2: a role is chosen on purpose ( the picker starts on "Choose a role" ), exists, and has one price per product. */
				if ( '' === $role_label ) {
					return new WP_Error( 'role_missing', __( 'Choose a user role first.', 'wp-easycart' ) );
				}
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT role_id FROM ec_role WHERE role_label = %s', $role_label ) ) ) {
					return new WP_Error( 'role_unknown', __( 'That user role no longer exists.', 'wp-easycart' ) );
				}
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT roleprice_id FROM ec_roleprice WHERE product_id = %d AND role_label = %s', $product_id, $role_label ) ) ) {
					return new WP_Error( 'role_duplicate', __( 'That role already has a price — edit or remove it first.', 'wp-easycart' ) );
				}

				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_roleprice( product_id, role_label, role_price ) VALUES( %d, %s, %s )', $product_id, $role_label, $role_price ) );
				return $wpdb->insert_id;
			}
		}

		public function delete_role_price() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$roleprice_id = (int) $_POST['roleprice_id'];

				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE roleprice_id = %d', $roleprice_id ) );
			}
		}

		public function save_product_details_packaging() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$weight = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['weight'] ) ) );
				$width = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['width'] ) ) );
				$height = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['height'] ) ) );
				$length = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['length'] ) ) );

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET weight = %s, width = %s, height = %s, length = %s WHERE product_id = %d', $weight, $width, $height, $length, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		/**
		 * 6.0.2: Customs and packing ( packs_in: 0 automatic, -1 its own box, or a box ID; HS code, country of origin,
		 * customs description ).
		 */
		public function save_product_details_customs() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}
			if ( ! class_exists( 'wp_easycart_packages' ) || ! wp_easycart_packages::ready() ) {
				return;
			}
			global $wpdb;
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_save_product_details_customs() checked the nonce.
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
			$packs_in   = isset( $_POST['packs_in'] ) ? (int) $_POST['packs_in'] : 0;
			$hs_code    = isset( $_POST['hs_code'] ) ? substr( preg_replace( '/[^0-9A-Za-z.\- ]/', '', sanitize_text_field( wp_unslash( $_POST['hs_code'] ) ) ), 0, 20 ) : '';
			$origin     = isset( $_POST['country_of_origin'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( wp_unslash( $_POST['country_of_origin'] ) ) ), 0, 2 ) ) : '';
			$customs    = isset( $_POST['customs_description'] ) ? sanitize_text_field( wp_unslash( $_POST['customs_description'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$ships_separately = ( -1 === $packs_in ) ? 1 : 0;
			$package_id       = ( $packs_in > 0 && wp_easycart_packages::box( $packs_in ) ) ? $packs_in : 0;
			$customs          = function_exists( 'mb_substr' ) ? mb_substr( $customs, 0, 255 ) : substr( $customs, 0, 255 );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET ships_separately = %d, package_id = %d, hs_code = %s, country_of_origin = %s, customs_description = %s WHERE product_id = %d', $ships_separately, $package_id, trim( $hs_code ), $origin, $customs, $product_id ) );
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( $product ) {
				ec_db::product_cache_changed();
			}
		}

		public function save_product_details_shipping() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$is_shippable = (int) $_POST['is_shippable'];
				$exclude_shippable_calculation = (int) $_POST['exclude_shippable_calculation'];
				$ship_to_billing = (int) $_POST['ship_to_billing'];
				$allow_backorders = (int) $_POST['allow_backorders'];
				$backorder_fill_date = wp_easycart_escape_html( wp_unslash( $_POST['backorder_fill_date'] ) );
				$handling_price = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['handling_price'] ) ) );
				$handling_price_each = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['handling_price_each'] ) ) );
				$shipping_restriction = (int) $_POST['shipping_restriction'];
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_shippable = %d, exclude_shippable_calculation = %d, ship_to_billing = %d, allow_backorders = %d, backorder_fill_date = %s, handling_price = %s, handling_price_each = %s, shipping_restriction = %d WHERE product_id = %d', $is_shippable, $exclude_shippable_calculation, $ship_to_billing, $allow_backorders, $backorder_fill_date, $handling_price, $handling_price_each, $shipping_restriction, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_short_description() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$short_description = wp_easycart_escape_html( wp_unslash( $_POST['short_description'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET short_description = %s WHERE product_id = %d', $short_description, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_specifications() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$specifications = wp_easycart_escape_html( wp_unslash( $_POST['specifications'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes
				$use_specifications = 0;
				if ( strlen( trim( $specifications ) ) > 0 )
					$use_specifications = 1;

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET specifications = %s, use_specifications = %d WHERE product_id = %d', $specifications, $use_specifications, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_order_completed_note() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$order_completed_note = wp_easycart_escape_html( wp_unslash( $_POST['order_completed_note'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET order_completed_note = %s WHERE product_id = %d', $order_completed_note, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_order_completed_email_note() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$order_completed_email_note = wp_easycart_escape_html( wp_unslash( $_POST['order_completed_email_note'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET order_completed_email_note = %s WHERE product_id = %d', $order_completed_email_note, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_order_completed_details_note() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$order_completed_details_note = wp_easycart_escape_html( wp_unslash( $_POST['order_completed_details_note'] ) ); // XSS OK — wp_unslash: WP slashes $_POST; without it every save stacked another backslash on quotes
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET order_completed_details_note = %s WHERE product_id = %d', $order_completed_details_note, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_tags() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$hover_effect = (int) sanitize_text_field( wp_unslash( $_POST['hover_effect'] ) );
				if ( $hover_effect < 1 || $hover_effect > 10 ) {
					$hover_effect = 4;
				}
				$valid_image_effect_types = array( 'none', 'border', 'shadow' );
				$image_effect = ( in_array( sanitize_text_field( wp_unslash( $_POST['image_effect'] ) ), $valid_image_effect_types ) ) ? sanitize_text_field( wp_unslash( $_POST['image_effect'] ) ) : 'none';
				$tag_type = (int) sanitize_text_field( wp_unslash( $_POST['tag_type'] ) );
				$tag_text = sanitize_text_field( wp_unslash( $_POST['tag_text'] ) );
				$tag_bg_color = sanitize_text_field( wp_unslash( $_POST['tag_bg_color'] ) );
				$tag_text_color = sanitize_text_field( wp_unslash( $_POST['tag_text_color'] ) );
				/* 6.0.9: a shape the card draws ( 0 = none ) and colors as #RRGGBB ( anything else is the store's look ). */
				if ( class_exists( 'wp_easycart_product_badge' ) ) {
					$tag_type       = wp_easycart_product_badge::clean_shape( $tag_type );
					$tag_bg_color   = wp_easycart_product_badge::clean_color( $tag_bg_color );
					$tag_text_color = wp_easycart_product_badge::clean_color( $tag_text_color );
					wp_easycart_product_badge::forget();
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET image_hover_type = %d, image_effect_type = %s, tag_type = %d, tag_text = %s, tag_bg_color = %s, tag_text_color = %s WHERE product_id = %d', $hover_effect, $image_effect, $tag_type, $tag_text, $tag_bg_color, $tag_text_color, $product_id ) );
				ec_db::product_cache_changed();
			}
		}

		public function save_product_details_featured_products() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$featured_product_id_1 = (int) $_POST['featured_product_id_1'];
				$featured_product_id_2 = (int) $_POST['featured_product_id_2'];
				$featured_product_id_3 = (int) $_POST['featured_product_id_3'];
				$featured_product_id_4 = (int) $_POST['featured_product_id_4'];
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET featured_product_id_1 = %d, featured_product_id_2 = %d, featured_product_id_3 = %d, featured_product_id_4 = %d WHERE product_id = %d', $featured_product_id_1, $featured_product_id_2, $featured_product_id_3, $featured_product_id_4, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {

					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_general_options() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$show_on_startup = (int) $_POST['show_on_startup'];
				$is_special = (int) $_POST['is_special'];
				$use_customer_reviews = (int) $_POST['use_customer_reviews'];
				$is_donation = (int) $_POST['is_donation'];
				$is_giftcard = (int) $_POST['is_giftcard'];
				$inquiry_mode = (int) $_POST['inquiry_mode'];
				$inquiry_url = esc_url_raw( $_POST['inquiry_url'] );
				$catalog_mode = (int) $_POST['catalog_mode'];
				$catalog_mode_phrase = sanitize_text_field( wp_unslash( $_POST['catalog_mode_phrase'] ) );
				$is_preorder_type = (int) $_POST['is_preorder_type'];
				$is_restaurant_type = (int) $_POST['is_restaurant_type'];
				$role_id = (int) $_POST['role_id'];
				$sort_position = (int) $_POST['sort_position'];
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_on_startup = %d, is_special = %d, use_customer_reviews = %d, is_donation = %d, is_giftcard = %d, inquiry_mode = %d, inquiry_url = %s, catalog_mode = %d, catalog_mode_phrase = %s, is_preorder_type = %d, is_restaurant_type = %d, role_id = %s, sort_position = %d WHERE product_id = %d', $show_on_startup, $is_special, $use_customer_reviews, $is_donation, $is_giftcard, $inquiry_mode, $inquiry_url, $catalog_mode, $catalog_mode_phrase, $is_preorder_type, $is_restaurant_type, $role_id, $sort_position, $product_id ) );
				/* 6.0.8: Booking, one of the Product type choices ( posted only by an editor that prints the switch ). */
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- the AJAX callback ran wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) first.
				if ( isset( $_POST['is_booking_type'] ) && class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready() ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_booking_type = %d WHERE product_id = %d', (int) $_POST['is_booking_type'] ? 1 : 0, $product_id ) );
				}
				if ( isset( $_POST['is_booking_pass'] ) && class_exists( 'wp_easycart_booking_passes' ) && wp_easycart_booking_passes::ready() ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_booking_pass = %d WHERE product_id = %d', (int) $_POST['is_booking_pass'] ? 1 : 0, $product_id ) ); /* 6.0.8 bookings PR 8: Class pass */
					wp_easycart_booking_passes::forget();
				}
				/* 6.0.9: Customers need an account to buy this ( posted only by an editor that prints the switch ). */
				if ( isset( $_POST['requires_account'] ) && class_exists( 'wp_easycart_checkout_signup' ) && wp_easycart_checkout_signup::product_ready() ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET requires_account = %d WHERE product_id = %d', (int) $_POST['requires_account'] ? 1 : 0, $product_id ) );
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				do_action( 'wpeasycart_admin_product_details_general_saved', $product_id );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_tax() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$is_taxable = (int) $_POST['is_taxable'];
				$vat_rate = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['vat_rate'] ) ) );
				$TIC = sanitize_text_field( wp_unslash( $_POST['TIC'] ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_taxable = %d, vat_rate = %s, TIC = %s WHERE product_id = %d', $is_taxable, $vat_rate, $TIC, $product_id ) );
				/* 6.0.5: the product's tax class ( wp_easycart_tax_classes ), when the editor sent one. */
				if ( isset( $_POST['tax_class'] ) && class_exists( 'wp_easycart_tax_classes' ) && wp_easycart_tax_classes::ready() ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET tax_class = %s WHERE product_id = %d', wp_easycart_tax_classes::clean( sanitize_key( wp_unslash( $_POST['tax_class'] ) ) ), $product_id ) );
				}
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}


		public function save_product_details_deconetwork() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$is_deconetwork = (int) $_POST['is_deconetwork'];
				$deconetwork_mode = sanitize_text_field( wp_unslash( $_POST['deconetwork_mode'] ) );
				$deconetwork_product_id = sanitize_text_field( wp_unslash( $_POST['deconetwork_product_id'] ) );
				$deconetwork_size_id = sanitize_text_field( wp_unslash( $_POST['deconetwork_size_id'] ) );
				$deconetwork_color_id = sanitize_text_field( wp_unslash( $_POST['deconetwork_color_id'] ) );
				$deconetwork_design_id = sanitize_text_field( wp_unslash( $_POST['deconetwork_design_id'] ) );

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_deconetwork = %d, deconetwork_mode = %s, deconetwork_product_id = %s, deconetwork_size_id = %s, deconetwork_color_id = %s, deconetwork_design_id = %s WHERE product_id = %d', $is_deconetwork, $deconetwork_mode, $deconetwork_product_id, $deconetwork_size_id, $deconetwork_color_id, $deconetwork_design_id, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_subscription() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$product_pre_update = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
				$product_modifiers = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
				$is_subscription_item = (int) $_POST['is_subscription_item'];
				$subscription_bill_length = (int) $_POST['subscription_bill_length'];
				$subscription_bill_period = wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['subscription_bill_period'] ) ), array( 'D', 'W', 'M', 'Y' ) ); /* 6.0.3: days too ( the editor offers them; they saved as no period ) */
				$subscription_bill_duration = (int) $_POST['subscription_bill_duration'];
				$subscription_shipping_recurring = (int) $_POST['subscription_shipping_recurring'];
				$subscription_recurring_email = (int) $_POST['subscription_recurring_email'];
				$trial_period_days = (int) $_POST['trial_period_days'];
				$subscription_signup_fee = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['subscription_signup_fee'] ) ) );
				$allow_multiple_subscription_purchases = (int) $_POST['allow_multiple_subscription_purchases'];
				$subscription_prorate = (int) $_POST['subscription_prorate'];
				$subscription_plan_id = (int) $_POST['subscription_plan_id'];
				$membership_page = esc_url_raw( $_POST['membership_page'] );

				$found_price_change = false;
				if ( $subscription_shipping_recurring ) {
					$found_price_change = true;
				}
				if ( ! $found_price_change && $product_pre_update && 0 != $product_pre_update->option_id_1 ) {
					$option_items = $GLOBALS['ec_options']->get_optionitems( $product_pre_update->option_id_1 );
					foreach ( $option_items as $option_item ) {
						if ( $option_item->optionitem_price > 0 ) {
							$found_price_change = true;
						}
					}
				}
				if ( ! $found_price_change && $product_pre_update && 0 != $product_pre_update->option_id_2 ) {
					$option_items = $GLOBALS['ec_options']->get_optionitems( $product_pre_update->option_id_2 );
					foreach ( $option_items as $option_item ) {
						if ( $option_item->optionitem_price > 0 ) {
							$found_price_change = true;
						}
					}
				}
				if ( ! $found_price_change && $product_pre_update && 0 != $product_pre_update->option_id_3 ) {
					$option_items = $GLOBALS['ec_options']->get_optionitems( $product_pre_update->option_id_3 );
					foreach ( $option_items as $option_item ) {
						if ( $option_item->optionitem_price > 0 ) {
							$found_price_change = true;
						}
					}
				}
				if ( ! $found_price_change && $product_pre_update && 0 != $product_pre_update->option_id_4 ) {
					$option_items = $GLOBALS['ec_options']->get_optionitems( $product_pre_update->option_id_4 );
					foreach ( $option_items as $option_item ) {
						if ( $option_item->optionitem_price > 0 ) {
							$found_price_change = true;
						}
					}
				}
				if ( ! $found_price_change && $product_pre_update && 0 != $product_pre_update->option_id_5 ) {
					$option_items = $GLOBALS['ec_options']->get_optionitems( $product_pre_update->option_id_5 );
					foreach ( $option_items as $option_item ) {
						if ( $option_item->optionitem_price > 0 ) {
							$found_price_change = true;
						}
					}
				}
				if ( ! $found_price_change && $product_modifiers && count( $product_modifiers ) > 0 ) {
					foreach ( $product_modifiers as $product_modifier ) {
						if ( isset( $product_modifier ) && is_object( $product_modifier ) && isset( $product_modifier->optionitem_id ) ) {
							$option_item = $GLOBALS['ec_options']->get_optionitem( $product_modifier->optionitem_id );
							if ( $option_item && ( $option_item->optionitem_price > 0 || $option_item->optionitem_price_onetime > 0 || $option_item->optionitem_price_override > 0 ) ) {
								$found_price_change = true;
							}
						}
					}
				}
				if ( $found_price_change ) {
					$subscription_plan_id = 0;
				}

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_subscription_item = %d, subscription_bill_length = %s, subscription_bill_period = %s, subscription_bill_duration = %s, subscription_shipping_recurring = %d, subscription_recurring_email = %d, trial_period_days = %s, subscription_signup_fee = %s, allow_multiple_subscription_purchases = %s, subscription_prorate = %s, subscription_plan_id = %s, membership_page = %s WHERE product_id = %d', $is_subscription_item, $subscription_bill_length, $subscription_bill_period, $subscription_bill_duration, $subscription_shipping_recurring, $subscription_recurring_email, $trial_period_days, $subscription_signup_fee, $allow_multiple_subscription_purchases, $subscription_prorate, $subscription_plan_id, $membership_page, $product_id ) );

				/* 6.0.3: a new Stripe price when the amount or the interval changed, with the ids of the mode in use ( this save read
				 * the live ids in test mode, so every test-mode save made another Stripe product ). */
				if ( $is_subscription_item && class_exists( 'wp_easycart_subscription_prices' ) ) {
					wp_easycart_subscription_prices::sync( $product_id );
				}
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function save_product_details_seo() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_save_product_details_seo() checks the nonce ( verify_access() ) before calling this.
				$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
				/* 6.0.5: only the fields posted. With Yoast SEO's card in place of the listing card the editor shows the older
				   description alone ( print_seo_fallback_v2() ), and the keywords, excerpt and featured image must stay as they are. */
				$columns = array();
				foreach ( array( 'seo_description', 'seo_keywords' ) as $key ) {
					if ( isset( $_POST[ $key ] ) ) {
						$columns[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
					}
				}
				$post_excerpt   = isset( $_POST['post_excerpt'] ) ? sanitize_text_field( wp_unslash( $_POST['post_excerpt'] ) ) : null;
				$featured_image = isset( $_POST['featured_image'] ) ? (int) $_POST['featured_image'] : null;
				// phpcs:enable WordPress.Security.NonceVerification.Missing

				if ( $columns ) {
					$wpdb->update( 'ec_product', $columns, array( 'product_id' => $product_id ) );
				}

				$product_row = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				$own_post_id = ( $product_row && $product_row->post_id && ( null !== $post_excerpt || null !== $featured_image ) ) ? wp_easycart_post_sync()->own_post_id( 'product', $product_id, $product_row->post_id, true ) : 0; /* 6.0.4: only the product's own page */
				if ( $own_post_id ) {
					if ( null !== $post_excerpt ) {
						$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_excerpt = %s WHERE ID = %d', $post_excerpt, $own_post_id ) );
						clean_post_cache( $own_post_id );
					}
					if ( null !== $featured_image ) {
						if ( ! $featured_image ) {
							delete_post_thumbnail( $own_post_id );
						} else {
							set_post_thumbnail( $own_post_id, $featured_image );
						}
					}
				}
				ec_db::product_cache_changed();
				if ( $product_row ) {
					wp_cache_delete( 'wpeasycart-product-seo-' . $product_row->model_number, 'wpeasycart-product-seo' );
				}
			}
		}

		public function save_product_details_downloads() {
			if ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) ) {
				global $wpdb;
				$product_id = (int) $_POST['product_id'];
				$is_download = (int) $_POST['is_download'];
				$is_amazon_download = (int) $_POST['is_amazon_download'];
				$amazon_key = sanitize_text_field( wp_unslash( $_POST['amazon_key'] ) );
				$download_file_name = sanitize_text_field( wp_unslash( $_POST['download_file_name'] ) );
				$maximum_downloads_allowed = (int) $_POST['maximum_downloads_allowed'];
				$download_timelimit_seconds = (int) $_POST['download_timelimit_seconds'];

				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET is_download = %d, is_amazon_download = %s, amazon_key = %s, download_file_name = %s, maximum_downloads_allowed = %s, download_timelimit_seconds = %s WHERE product_id = %d', $is_download, $is_amazon_download, $amazon_key, $download_file_name, $maximum_downloads_allowed, $download_timelimit_seconds, $product_id ) );
				$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $product ) {
					ec_db::product_cache_changed();
				}
			}
		}

		public function verify_model_number( $model_number = '' ) {
			global $wpdb;
			if ( $model_number != '' ) {
				$possible_match = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_product.model_number FROM ec_product WHERE ec_product.model_number = %s', $model_number ) );
				if ( $possible_match )
					return false;
			} else {
				return '' === $this->model_number_problem();
			}
			return true;
		}

		/**
		 * What is wrong with the SKU the product editor posted ( model_number for product_id ), if anything.
		 *
		 * A SKU is required, holds only letters, numbers, slashes, underscores and dashes, and no other product may use it.
		 * A product keeping the SKU it has is not checked again ( stores can hold two products with one SKU from an
		 * import ); changing only its letter case is not a clash with itself.
		 *
		 * @since 6.0.4
		 * @param string|null $model_number SKU ( default the posted model_number ).
		 * @param int|null    $product_id   Product ( default the posted product_id; 0 = a new product ).
		 * @return string '' | 'required' | 'invalid' | 'duplicate'.
		 */
		public function model_number_problem( $model_number = null, $product_id = null ) {
			global $wpdb;
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- the calling handler verified the request.
			if ( null === $model_number ) {
				$model_number = isset( $_POST['model_number'] ) ? sanitize_text_field( wp_unslash( $_POST['model_number'] ) ) : '';
			}
			if ( null === $product_id ) {
				$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$model_number = (string) $model_number;
			$product_id   = (int) $product_id;
			if ( '' === trim( $model_number ) ) {
				return 'required';
			}
			if ( ! preg_match( '/^[a-zA-Z0-9-\/\_]*$/', $model_number ) ) {
				return 'invalid';
			}
			$current_model = ( $product_id > 0 ) ? $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) ) : null;
			if ( null === $current_model || (string) $current_model !== $model_number ) {
				$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d LIMIT 1', $model_number, $product_id ) );
				if ( $owner ) {
					return 'duplicate';
				}
			}
			return '';
		}

		/**
		 * The sentence for a model_number_problem() answer.
		 *
		 * @since 6.0.4
		 * @param string $problem required | invalid | duplicate.
		 * @return string
		 */
		public function model_number_message( $problem ) {
			if ( 'required' === $problem ) {
				return __( 'A SKU is required.', 'wp-easycart' );
			}
			if ( 'invalid' === $problem ) {
				return __( 'SKU values must only include letters, numbers, forward slashes, underscores, and dashes.', 'wp-easycart' );
			}
			return __( 'That SKU is already in use — choose another.', 'wp-easycart' );
		}

		/**
		 * Import one chunk of a products CSV.
		 *
		 * @param string $file_path_override Absolute path of the CSV to read ( @since 6.0.0, used by the V2 import
		 *                                   panel, admin/inc/wp_easycart_admin_product_import.php, which resolves
		 *                                   its upload token to a path ). When empty, the legacy Media Library
		 *                                   attachment in $_POST['import_file_url'] is read instead.
		 */
		public function run_importer( $file_path_override = '' ) {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return false;
			}
			global $wpdb;
			$this->db = $wpdb;
			$this->error_list = '';
			$this->import_inserted = 0;
			$this->import_updated = 0;
			$this->product_id_index = -1;
			$this->post_id_index = -1;
			$this->model_number_index = -1;
			$this->title_index = -1;
			$this->price_index = -1; /* 6.0.4: unset ( null ) matched column 0 in the value loops' == tests */
			$this->list_price_index = -1;
			$this->activate_in_store_index = -1;
			$this->is_subscription_index = -1;
			$this->bill_period_index = -1;
			$this->bill_length_index = -1;
			$this->trial_period_index = -1;
			$this->use_advanced_optionset_index = -1;
			$this->use_both_option_types_index = -1;
			$this->advanced_option_ids_index = -1;
			$this->categories_index = -1;
			$this->price_tiers_index = -1;
			$this->b2b_prices_index = -1;
			$this->product_images_index = -1;
			$this->pickup_locations_index = -1;
			$this->yoast_description_index = -1;
			/* Since 6.0.0 the import is chunked across AJAX calls ( admin/js/products.js loops ): each
			   request parses the header row, seeks to the byte offset the previous call returned and
			   processes $this->limit rows. 'line' is the number of data rows already handled, used for
			   the line numbers in error messages. Responds JSON { done, next, line, processed, errors }. */
			$this->limit = 100;

			require_once( 'Encoding.php' );

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- the callers verify the nonce before calling this: ec_admin_ajax_import_products() checks 'wp-easycart-start-import' through wp_easycart_admin_verification()->verify_access(); the V2 panel's ecv2_product_import_run handler checks 'wp-easycart-ecv2-product-import' through ecv2_product_import_guard().
			if ( '' !== $file_path_override || isset( $_POST['import_file_url'] ) ) {

				set_time_limit( 500 );

				$resume_offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
				$line_base     = isset( $_POST['line'] ) ? max( 0, (int) $_POST['line'] ) : 0;

				if ( '' !== $file_path_override ) {
					$file_path = $file_path_override;
				} else {
					$file_path = get_attached_file( (int) $_POST['import_file_url'] );
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				if ( ! $file_path ) {
					$this->importer_respond( true, 0, $line_base, __( 'Invalid file path.', 'wp-easycart' ) );
				}

				$file_type = wp_check_filetype( $file_path );
				if ( ! $file_type || ! isset( $file_type['ext'] ) || ! isset( $file_type['type'] ) || 'csv' != $file_type['ext'] || 'text/csv' != $file_type['type'] ) {
					$this->importer_respond( true, 0, $line_base, __( 'Invalid file type.', 'wp-easycart' ) );
				}

				/* 6.0.7: the file's path as it is. esc_url_raw() is for addresses: it gave '' for a Windows path ( C:\… reads as an
				   unknown scheme ), so every import on a Windows server stopped with a PHP error, and it would encode a space. The path
				   is the private upload's ( resolve_token() ) or a media file's ( get_attached_file() ); never a stream wrapper. */
				$file_path = (string) $file_path;
				$file      = ( '' !== $file_path && false === strpos( $file_path, '://' ) && is_file( $file_path ) ) ? fopen( $file_path, 'r' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed read of the import file.
				if ( ! $file ) {
					$this->importer_respond( true, 0, $line_base, __( 'Could not open your import file.', 'wp-easycart' ) );
				}

				$valid_headers_result = $this->db->get_results( 'SELECT `COLUMN_NAME` FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_NAME`="ec_product"', ARRAY_N );
				$valid_headers = array();

				foreach ( $valid_headers_result as $header ) {
					$valid_headers[] = $header[0];
				}
				$valid_headers[] = 'advanced_option_ids';
				$this->headers = fgetcsv( $file, 0, ',', '"', '\\' );

				for ( $i = 0; $i < count( $this->headers ); $i++ ) {

					/* 6.0.5: the UTF-8 mark ( every export starts with it now, and spreadsheets save one ) comes off whatever the first column is. */
					if ( 0 === $i && "\xEF\xBB\xBF" === substr( (string) $this->headers[ $i ], 0, 3 ) ) {
						$this->headers[ $i ] = substr( (string) $this->headers[ $i ], 3 );
					}
					$this->headers[ $i ] = trim( $this->headers[ $i ] );

					if ( $this->headers[ $i ] == chr(0xEF) . chr(0xBB) . chr(0xBF) . 'product_id' || $this->headers[ $i ] == 'product_id' ) { // do not add product id to list
						$this->product_id_index = $i;

					} else if ($this->headers[ $i ] == 'post_id' ) { // do not add post id to list
						$this->post_id_index = $i;

					} else if ($this->headers[ $i ] == 'activate_in_store' ) { // do not add post id to list
						$this->activate_in_store_index = $i;

					} else if ($this->headers[ $i ] == 'model_number' ) { // use to check for errors
						$this->model_number_index = $i;

					} else if ($this->headers[ $i ] == 'title' ) { // use to check for errors
						$this->title_index = $i;

					} else if ($this->headers[ $i ] == 'price' ) { // use to check for errors
						$this->price_index = $i;

					} else if ($this->headers[ $i ] == 'list_price' ) { // use to check for errors
						$this->list_price_index = $i;

					} else if ($this->headers[ $i ] == 'is_subscription_item' ) { // use to check for errors
						$this->is_subscription_index = $i;

					} else if ($this->headers[ $i ] == 'subscription_bill_period' ) { // use to check for errors
						$this->bill_period_index = $i;

					} else if ($this->headers[ $i ] == 'subscription_bill_length' ) { // use to check for errors
						$this->bill_length_index = $i;

					} else if ($this->headers[ $i ] == 'trial_period_days' ) { // use to check for errors
						$this->trial_period_index = $i;

					} else if ($this->headers[ $i ] == 'use_advanced_optionset' ) { // use to check for errors
						$this->use_advanced_optionset_index = $i;

					} else if ($this->headers[ $i ] == 'use_both_option_types' ) { // use to check for errors
						$this->use_both_option_types_index = $i;

					} else if ($this->headers[ $i ] == 'advanced_option_ids' ) { // use to check for errors
						$this->advanced_option_ids_index = $i;

					} else if ($this->headers[ $i ] == 'categories' ) { // use to check for errors
						$this->categories_index = $i;

					} else if ($this->headers[ $i ] == 'price_tiers' ) { // use to check for errors
						$this->price_tiers_index = $i;

					} else if ($this->headers[ $i ] == 'b2b_prices' ) { // use to check for errors
						$this->b2b_prices_index = $i;

					} else if ($this->headers[ $i ] == 'product_images' ) { // use to check for errors
						$this->product_images_index = $i;

					} else if ($this->headers[ $i ] == 'pickup_locations' ) { // use to check for errors
						$this->pickup_locations_index = $i;

					} else if ( self::YOAST_DESCRIPTION_COLUMN === $this->headers[ $i ] ) { // 6.0.5: written to the product's page, not ec_product
						$this->yoast_description_index = $i;

					} else if ( ! in_array( $this->headers[ $i ], $valid_headers ) ) { // error, invalid column
						$this->error_list .= sprintf( __( 'You have an invalid column header at column %d (value %s), please remove or correct the label of that column to continue.', 'wp-easycart' ), $i, $this->headers[ $i ] ) . "\r";

					}

				}

				if ( $this->product_id_index == -1 ) {
					$this->error_list .= __( 'Missing `product_id` Key field! Values for additions should be 0, updates should be the exported product_id value.', 'wp-easycart' ) . "\r";
				}

				if ( $this->model_number_index == -1 ) {
					$this->error_list .= __( 'Missing `model_number` Key field! Values must be unique from other imported products and those products already in your store.', 'wp-easycart' ) . "\r";
				}

				if ( $this->product_id_index == -1 || $this->model_number_index == -1 ) {
					/* Nothing sensible can be imported without the two key columns ( the old code read past the header and stopped on the first row anyway ). */
					fclose( $file );
					$this->importer_respond( true, 0, $line_base, '' );
				}

				/* 6.0.2: volume pricing ( price_tiers ) and role prices ( b2b_prices ) are Pro. Without it both columns are skipped:
				   nothing is deleted or added, so prices saved earlier stay as they are. Said once, with the first chunk. */
				$this->price_rules_locked = false;
				if ( -1 !== $this->price_tiers_index || -1 !== $this->b2b_prices_index ) {
					$price_rules_allowed = $this->price_rules_allowed( 'roles' );
					if ( is_wp_error( $price_rules_allowed ) ) {
						$this->price_rules_locked = true;
						if ( 0 === $resume_offset ) {
							if ( -1 !== $this->price_tiers_index ) {
								/* translators: 1: CSV column name, 2: why ( e.g. Volume pricing is included with Pro and Premium licenses. ). */
								$this->error_list .= sprintf( __( 'Column %1$s skipped, and volume prices already saved were kept: %2$s', 'wp-easycart' ), 'price_tiers', wp_easycart_admin_pro_gate::price_rules_message( 'tiers' ) ) . "\r";
							}
							if ( -1 !== $this->b2b_prices_index ) {
								/* translators: 1: CSV column name, 2: why ( e.g. Role pricing is included with Pro and Premium licenses. ). */
								$this->error_list .= sprintf( __( 'Column %1$s skipped, and role prices already saved were kept: %2$s', 'wp-easycart' ), 'b2b_prices', $price_rules_allowed->get_error_message() ) . "\r";
							}
						}
					}
				}

				if ( $resume_offset > 0 ) {
					fseek( $file, $resume_offset );
				}

				$insert_sql = 'INSERT INTO ec_product(';
				$update_sql = 'UPDATE ec_product SET ';

				$first = true;

				for ( $i = 0; $i < count( $this->headers ); $i++ ) {

					if ( ! $this->import_skips_column( $i ) ) { // the keys, and the columns written to their own tables
						if ( ! $first ) {
							$insert_sql .= ',';
							$update_sql .= ',';
						}

						$insert_sql .= '`' . $this->headers[ $i ] . '`';
						$update_sql .= '`' . $this->headers[ $i ] . '`=%s';
						$first = false;
					}
				}

				$insert_sql .= ', `post_id`) VALUES(';

				$first = true;

				for ( $i = 0; $i < count( $this->headers ); $i++ ) {
					if ( ! $this->import_skips_column( $i ) ) {
						if ( ! $first ) {
							$insert_sql .= ',';
						}
						$insert_sql .= '%s';
						$first = false;
					}
				}

				$insert_sql .= ',%d)';
				$update_sql .= ' WHERE ec_product.product_id = %s';

				/* Start through the rows: one chunk of $this->limit rows per request. Every request but the
				   last handles exactly $this->limit rows, so $line_base is a multiple of it and the
				   existing "( $current_iteration * $this->limit ) + ( $i + 1 )" line numbers stay right. */
				$current_iteration = (int) ( $line_base / $this->limit );
				$eof_reached = false;

				if ( ! feof( $file ) && ! $eof_reached ) {

					$rows = array();

					for ( $current_row = 0; ! feof( $file ) && ! $eof_reached && $current_row < $this->limit; $current_row++ ) {

						$this_row = fgetcsv( $file, 0, ',', '"', '\\' );

						if ( ! is_array( $this_row ) || ! isset( $this_row[ $this->model_number_index ] ) || strlen( trim( $this_row[ $this->model_number_index ] ) ) <= 0 ) {
							$eof_reached = true;

						} else {
							$rows[] = $this_row;

						}

					}

					/* Since 6.0.0: look up only this chunk's product ids and model numbers with one IN() query
					   each ( was: every id and model number in the store loaded into arrays, in_array() per row ).
					   Keys are the raw CSV values, matched exactly like the old in_array() did. */
					$valid_product_ids = array();
					$existing_model_numbers = array();
					$chunk_ids = array();
					$chunk_models = array();
					foreach ( $rows as $chunk_row ) {
						if ( isset( $chunk_row[ $this->product_id_index ] ) && '' != $chunk_row[ $this->product_id_index ] && 0 != $chunk_row[ $this->product_id_index ] ) {
							$chunk_ids[] = (int) $chunk_row[ $this->product_id_index ];
						}
						$chunk_models[] = (string) $chunk_row[ $this->model_number_index ];
					}
					if ( count( $chunk_ids ) > 0 ) {
						$found_ids = $this->db->get_col( $this->db->prepare( 'SELECT product_id FROM ec_product WHERE product_id IN (' . implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) ) . ')', $chunk_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholder list built with array_fill(); every id goes through prepare().
						foreach ( $found_ids as $found_id ) {
							$valid_product_ids[ (int) $found_id ] = true;
						}
					}
					if ( count( $chunk_models ) > 0 ) {
						$found_models = $this->db->get_col( $this->db->prepare( 'SELECT model_number FROM ec_product WHERE model_number IN (' . implode( ',', array_fill( 0, count( $chunk_models ), '%s' ) ) . ')', $chunk_models ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholder list built with array_fill(); every value goes through prepare().
						foreach ( $found_models as $found_model ) {
							$existing_model_numbers[ $found_model ] = true;
						}
					}

					for ( $i = 0; $i < count( $rows ); $i++ ) {

						$product_id = $rows[ $i ][ $this->product_id_index ];
						$post_id = ( -1 != $this->post_id_index && isset( $rows[ $i ][ $this->post_id_index ] ) ) ? $rows[ $i ][ $this->post_id_index ] : -1;
						$model_number = $rows[ $i ][ $this->model_number_index ];

						if ( $rows[ $i ][ $this->product_id_index ] != 0 && $rows[ $i ][ $this->product_id_index ] != '' ) { // product_id is available

							if ( ! isset( $valid_product_ids[ (int) $product_id ] ) ) {

								$this->error_list .= sprintf( __( 'Product %s on line %s failed to update, invalid product_id (if you are trying to add a new product use 0 for the product_id)', 'wp-easycart' ), $product_id, ( ( $current_iteration * $this->limit ) + ($i+1) ) ) . "\r";

							} else {

								$existing_model_numbers[ $model_number ] = true;

								$update_vals = array();
								$this->import_pickup_locations = array();
								/* 6.0.4: one value per header ( a short row's missing cells are empty ), so the values always match the placeholders. */
								for ( $j = 0; $j < count( $this->headers ); $j++ ) {
									if ( ! $this->import_skips_column( $j ) ) {
										$rows[ $i ][ $j ] = html_entity_decode( preg_replace( "/U\+([0-9A-F]{4})/", "&#x\\1;", isset( $rows[ $i ][ $j ] ) ? (string) $rows[ $i ][ $j ] : '' ), ENT_NOQUOTES, 'UTF-8' );
										$update_vals[] = $this->import_value( $j, $rows[ $i ][ $j ], false );
									}
								}
								$pickup_locations_arr = $this->import_pickup_locations;
								$update_vals[] = $product_id;

								/* 6.0.2: a product another service manages ( a fulfillment partner ) keeps what that service owns:
								   its stored columns go back after the row is written, and the import says so. */
								$locked_keep   = ( class_exists( 'wp_easycart_product_lock' ) && method_exists( 'wp_easycart_product_lock', 'locked_columns' ) ) ? wp_easycart_product_lock::locked_columns( (int) $product_id ) : array();
								$locked_fields = $locked_keep ? wp_easycart_product_lock::locked_fields( (int) $product_id ) : array();

								$result = $this->db->query( $this->db->prepare( $update_sql, $update_vals ) );
								if ( $result === false ) {
									$this->error_list .= sprintf( __( 'Product on line %s failed to update due to an error.', 'wp-easycart' ), ( ( $current_iteration * $this->limit ) + ($i+1) ) ) . "\r";
									//die();
								} else {
									$this->import_updated++;
								}
								if ( $locked_keep ) {
									$this->db->update( 'ec_product', $locked_keep, array( 'product_id' => (int) $product_id ) );
									wp_easycart_product_lock::forget( (int) $product_id );
									if ( isset( $locked_keep['model_number'] ) ) {
										$rows[ $i ][ $this->model_number_index ] = (string) $locked_keep['model_number'];
									}
									if ( isset( $locked_keep['title'] ) && -1 != $this->title_index ) {
										$rows[ $i ][ $this->title_index ] = (string) $locked_keep['title'];
									}
									if ( $locked_fields ) {
										/* translators: 1: product ID, 2: line number, 3: what was kept, e.g. "title, price", 4: the service, e.g. Printful. */
										$this->error_list .= sprintf( __( 'Product %1$s on line %2$s: %3$s kept as they are, because %4$s manages them.', 'wp-easycart' ), $product_id, ( ( $current_iteration * $this->limit ) + ( $i + 1 ) ), wp_easycart_product_lock::field_names( $locked_fields ), wp_easycart_product_lock::label( wp_easycart_product_lock::managed_by( (int) $product_id ) ) ) . "\r";
									}
								}

								$status = false;
								if ( -1 != $this->activate_in_store_index && isset( $rows[ $i ][ $this->activate_in_store_index ] ) && $rows[ $i ][ $this->activate_in_store_index ] ) {
									$status = 'publish';
								} else if ( -1 != $this->activate_in_store_index && isset( $rows[ $i ][ $this->activate_in_store_index ] ) && ! $rows[ $i ][ $this->activate_in_store_index ] ) {
									$status = 'private';
								}

								/* 6.0.4: the product's own page, from its row, with the model number the row now holds. Never the file's
								   post_id cell: a file from another store, or one with the 6.0.3 import's wrong numbers, names pages, menu
								   items or images there. */
								$own_row = $this->db->get_row( $this->db->prepare( 'SELECT post_id, model_number FROM ec_product WHERE product_id = %d', (int) $product_id ) );
								$post_id = $own_row ? wp_easycart_post_sync()->own_post_id( 'product', (int) $product_id, (int) $own_row->post_id, true ) : 0;
								if ( $post_id ) {
									$post_sql_items = array( '[ec_store modelnumber="' . $own_row->model_number . '"]' );
									$post_sql = 'UPDATE ' . $wpdb->prefix . 'posts SET post_content = %s';
									if ( $status ) {
										$post_sql .= ', post_status = %s';
										$post_sql_items[] = $status;
									}
									if ( -1 != $this->title_index && isset( $rows[ $i ][ $this->title_index ] ) ) {
										$post_sql .= ', post_title = %s';
										$post_sql_items[] = wp_easycart_language()->convert_text( $rows[ $i ][ $this->title_index ] );
									}
									$post_sql .= ', post_modified = NOW(), post_modified_gmt = UTC_TIMESTAMP() WHERE ID = %d';
									$post_sql_items[] = $post_id;
									$wpdb->query( $wpdb->prepare( $post_sql, $post_sql_items ) );
									clean_post_cache( $post_id );
									$this->import_yoast_description( $post_id, $rows[ $i ] );
								}

								if ( ! in_array( 'options', $locked_fields, true ) && ( ( $this->use_advanced_optionset_index != -1 && $this->advanced_option_ids_index != -1 && $rows[ $i ][ $this->use_advanced_optionset_index ] == '1' ) || ( $this->use_both_option_types_index != -1 && $this->use_both_option_types_index != -1 && $rows[ $i ][ $this->use_both_option_types_index ] == '1' ) ) ) {
									$advanced_options_current = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
									$advanced_option_ids_string = str_replace( ' ', '', $rows[ $i ][ $this->advanced_option_ids_index ] );
									$advanced_option_ids = explode( ',', $advanced_option_ids_string );
									// Remove options no longer in list
									for ( $j = 0; $j < count( $advanced_options_current ); $j++ ) {
										if ( ! in_array( $advanced_options_current[$j]->option_id, $advanced_option_ids ) ) {
											$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE option_id = %d AND product_id = %d', $advanced_options_current[$j]->option_id, $product_id ) );
										}
									}
									// Add new options
									for ( $j = 0; $j < count( $advanced_option_ids ); $j++ ) {
										$found = false;
										for ( $k = 0; $k < count( $advanced_options_current ); $k++ ) {
											if ( $advanced_options_current[$k]->option_id == $advanced_option_ids[$j] ) {
												$found = true;
											}
										}
										if ( ! $found ) {
											$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( option_id, product_id ) VALUES( %d, %d )', $advanced_option_ids[$j], $product_id ) );
											do_action( 'wp_easycart_option_to_product_created', (int) $advanced_option_ids[$j], (int) $product_id );
										}
									}
								}

								if ( $this->categories_index != -1 && ! in_array( 'categories', $locked_fields, true ) ) {
									$categories_ids_string = str_replace( ' ', '', $rows[ $i ][ $this->categories_index ] );
									$categories_ids = $this->import_ids( $categories_ids_string ); /* 6.0.4: an empty cell added category 0 */
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d;', $product_id ) );
									if ( count( $categories_ids ) > 0 ) {
										$sql = 'INSERT INTO ec_categoryitem( product_id, category_id ) VALUES';
										for ( $j = 0; $j < count( $categories_ids ); $j++ ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %d)', $product_id, $categories_ids[ $j ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->price_tiers_index && ! $this->price_rules_locked ) {
									$price_tiers_string = str_replace( ' ', '', $rows[ $i ][ $this->price_tiers_index ] );
									$price_tiers_items = explode( ',', $price_tiers_string );
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d;', $product_id ) );
									if ( count( $price_tiers_items ) > 1 ) { /* 6.0.2: at least one quantity, price pair ( an empty cell ran INSERT … VALUES with no rows ) */
										$sql = 'INSERT INTO ec_pricetier( product_id, quantity, price ) VALUES';
										for ( $j = 0; $j < count( $price_tiers_items ) - 1; $j+=2 ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %s, %s)', $product_id, $price_tiers_items[ $j ], $price_tiers_items[ $j + 1 ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->b2b_prices_index && ! $this->price_rules_locked ) {
									$b2b_prices_string = str_replace( ' ', '', $rows[ $i ][ $this->b2b_prices_index ] );
									$b2b_prices_items = explode( ',', $b2b_prices_string );
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d;', $product_id ) );
									if ( count( $b2b_prices_items ) > 1 ) { /* 6.0.2: at least one role, price pair */
										$sql = 'INSERT INTO ec_roleprice( product_id, role_label, role_price ) VALUES';
										for ( $j = 0; $j < count( $b2b_prices_items ) - 1; $j+=2 ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %s, %s)', $product_id, $b2b_prices_items[ $j ], $b2b_prices_items[ $j + 1 ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->pickup_locations_index ) {
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_location_to_product WHERE product_id = %d', $product_id ) );
									if ( isset( $pickup_locations_arr ) && count( $pickup_locations_arr ) > 0 ) {
										$sql = 'INSERT INTO ec_location_to_product( product_id, location_id ) VALUES';
										for ( $j = 0; $j < count( $pickup_locations_arr ); $j++ ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '(%d,%d)', $product_id, $pickup_locations_arr[ $j ] );
										}
										$wpdb->query( $sql );
									}
									if ( class_exists( 'wp_easycart_locations' ) && method_exists( 'wp_easycart_locations', 'sync_product_text' ) ) {
										wp_easycart_locations::sync_product_text( array( $product_id ) ); /* 6.0.8: the product's pickup_locations column from its links */
									}
								}
							}

						} else {

							if ( isset( $existing_model_numbers[ $model_number ] ) ) {

								$this->error_list .= sprintf( __( 'Product on line %s failed to update, duplicate model number listed for this product.', 'wp-easycart' ), ( ( $current_iteration * $this->limit ) + ($i+1) ) ) . "\r";

							} else {

								$existing_model_numbers[ $model_number ] = true;
								$insert_vals = array();
								$this->import_pickup_locations = array();
								/* 6.0.4: the same columns as the INSERT's column list ( import_skips_column() ). This loop used to keep
								   categories, price_tiers and b2b_prices, so every value after them moved one place and the post_id slot
								   took the categories value ( post_id 27 for categories "27,19,12" ). */
								for ( $j = 0; $j < count( $this->headers ); $j++ ) {
									if ( ! $this->import_skips_column( $j ) ) {
										$rows[ $i ][ $j ] = html_entity_decode( preg_replace( "/U\+([0-9A-F]{4})/", "&#x\\1;", isset( $rows[ $i ][ $j ] ) ? (string) $rows[ $i ][ $j ] : '' ), ENT_NOQUOTES, 'UTF-8' );
										$insert_vals[] = $this->import_value( $j, $rows[ $i ][ $j ], true );
									}
								}
								$pickup_locations_arr = $this->import_pickup_locations;
								/* 6.0.4: the model number as the row stores it ( punctuation taken out ), so the page's shortcode finds the product. */
								$import_model = $this->import_value( $this->model_number_index, $rows[ $i ][ $this->model_number_index ], true );

								// Insert WordPress Post
								if ( -1 != $this->activate_in_store_index && isset( $rows[ $i ][ $this->activate_in_store_index ] ) && $rows[ $i ][ $this->activate_in_store_index ] ) {
									$status = 'publish';
								} else {
									$status = 'private';
								}

								$post_slug = rand( 100000000000, 999999999999999 );
								$post_title = '';
								if ( -1 != $this->title_index && isset( $rows[ $i ][ $this->title_index ] ) ) {
									$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( '/[^A-Za-z0-9\-]/', '', str_replace( ' ', '-', stripslashes_deep( strtolower( $rows[ $i ][ $this->title_index ] ) ) ) ) );
									$post_title =  wp_easycart_language()->convert_text( $rows[ $i ][ $this->title_index ] );
								}
								$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
								if ( strstr( $store_page, '?' ) ) { 
									$guid = $store_page . '&model_number=' . $import_model;
								} else if ( substr( $store_page, strlen( $store_page ) - 1 ) == '/' ) { 
									$guid = $store_page . $post_slug;
								} else {
									$guid = $store_page . '/' . $post_slug;
								}

								$guid = strtolower( $guid );
								$post_slug_orig = $post_slug;
								$guid_orig = $guid;
								$guid = $guid . '/';
								$k=1;
								while( $guid_check = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid FROM ' . $wpdb->prefix . 'posts WHERE ' . $wpdb->prefix . 'posts.guid = %s', $guid ) ) ) {
									$guid = $guid_orig . '-' . $k . '/';
									$post_slug = $post_slug_orig . '-' . $k;
									$k++;
								} 

								/* Manually Insert Post */
								$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . 'posts( post_content, post_status, post_title, post_name, guid, post_type, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, NOW(), UTC_TIMESTAMP(), NOW(), UTC_TIMESTAMP(), "closed" )', '[ec_store modelnumber="' . $import_model . '"]', $status, $post_title, $post_slug, $guid, 'ec_store' ) );
								$post_id = $wpdb->insert_id;
								clean_post_cache( $post_id );
								wp_set_post_tags( $post_id, array( 'product' ), true );

								$insert_vals[] = $post_id;

								$this->db->query( $this->db->prepare( $insert_sql, $insert_vals ) );
								$product_id = $this->db->insert_id;

								if ( ! $product_id ) {
									wp_delete_post( $post_id, true );
									$this->error_list .= sprintf( __( 'Product on line %s never inserted', 'wp-easycart' ), ( ( $current_iteration * $this->limit ) + ($i+1) ) ) . "\r";
								} else {
									wp_easycart_post_sync()->tag_post( $post_id, 'product', $product_id ); /* 6.0.4 */
									$this->import_yoast_description( $post_id, $rows[ $i ] );
									/* 6.0.9: the store's hover effect and frame, when the file has neither column. */
									if ( class_exists( 'wp_easycart_product_badge' ) && ! in_array( 'image_hover_type', (array) $this->headers, true ) && ! in_array( 'image_effect_type', (array) $this->headers, true ) ) {
										wp_easycart_product_badge::start_look( $product_id );
									}
									$this->import_inserted++;
								}

								if ( $this->is_subscription_index != -1 && $product_id && ( get_option( 'ec_option_payment_process_method' ) == 'stripe' || get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' ) && $rows[ $i ][ $this->is_subscription_index ] == '1' ) {
									$stripe_plan = ( object ) array(
											'price' => $rows[ $i ][ $this->price_index ],
											'product_id' => $product_id,
											'title' => $rows[ $i ][ $this->title_index ]
									);
									if ( $this->bill_period_index != -1 )
										$stripe_plan->subscription_bill_period = $rows[ $i ][ $this->bill_period_index ];
									else
										$stripe_plan->subscription_bill_period = 'M';
									if ( $this->bill_length_index != -1 )
										$stripe_plan->subscription_bill_length = $rows[ $i ][ $this->bill_length_index ];
									else
										$stripe_plan->subscription_bill_length = 1;
									if ( $this->trial_period_index != -1 )
										$stripe_plan->trial_period_days = $rows[ $i ][ $this->trial_period_index ];
									else
										$stripe_plan->trial_period_days = 0;

									if ( get_option( 'ec_option_payment_process_method' ) == 'stripe' )
										$stripe = new ec_stripe();
									else
										$stripe = new ec_stripe_connect();
									$response = $stripe->insert_plan( $stripe_plan );

								}

								// If Advanced Option, Lets Insert
								if ( ( $this->use_advanced_optionset_index != -1 && $this->advanced_option_ids_index != -1 && $rows[ $i ][ $this->use_advanced_optionset_index ] ) || ( $this->use_both_option_types_index != -1 && $this->use_both_option_types_index != -1 && $rows[ $i ][ $this->use_both_option_types_index ] ) ) {
									$advanced_option_ids_string = str_replace( ' ', '', $rows[ $i ][ $this->advanced_option_ids_index ] );
									$advanced_option_ids = explode( ',', $advanced_option_ids_string );
									if ( count( $advanced_option_ids ) > 0 && trim( $advanced_option_ids[0] ) != '' ) {
										$new_adv_opt_sql = 'INSERT INTO ec_option_to_product( option_id, product_id ) VALUES';
										for ( $adv_ins_index = 0; $adv_ins_index < count( $advanced_option_ids ); $adv_ins_index++ ) {
											if ( $adv_ins_index != 0 )
												$new_adv_opt_sql .= ',';
											$new_adv_opt_sql .= $wpdb->prepare( '(%d, %d)', $advanced_option_ids[ $adv_ins_index ], $product_id );
										}
										$wpdb->query( $new_adv_opt_sql );
										do_action( 'wp_easycart_option_to_product_created', (int) $advanced_option_ids[ $adv_ins_index ], (int) $product_id );
									}
								}

								// Process categories if available
								if ( $this->categories_index != -1 ) {
									$categories_ids_string = str_replace( ' ', '', $rows[ $i ][ $this->categories_index ] );
									$categories_ids = $this->import_ids( $categories_ids_string ); /* 6.0.4: an empty cell added category 0 */
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d;', $product_id ) );
									if ( count( $categories_ids ) > 0 ) {
										$sql = 'INSERT INTO ec_categoryitem( product_id, category_id ) VALUES';
										for ( $j = 0; $j < count( $categories_ids ); $j++ ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %d)', $product_id, $categories_ids[ $j ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->price_tiers_index && ! $this->price_rules_locked ) {
									$price_tiers_string = str_replace( ' ', '', $rows[ $i ][ $this->price_tiers_index ] );
									$price_tiers_items = explode( ',', $price_tiers_string );
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d;', $product_id ) );
									if ( count( $price_tiers_items ) > 1 ) { /* 6.0.2: at least one quantity, price pair ( an empty cell ran INSERT … VALUES with no rows ) */
										$sql = 'INSERT INTO ec_pricetier( product_id, quantity, price ) VALUES';
										for ( $j = 0; $j < count( $price_tiers_items ) - 1; $j+=2 ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %s, %s)', $product_id, $price_tiers_items[ $j ], $price_tiers_items[ $j + 1 ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->b2b_prices_index && ! $this->price_rules_locked ) {
									$b2b_prices_string = str_replace( ' ', '', $rows[ $i ][ $this->b2b_prices_index ] );
									$b2b_prices_items = explode( ',', $b2b_prices_string );
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d;', $product_id ) );
									if ( count( $b2b_prices_items ) > 1 ) { /* 6.0.2: at least one role, price pair */
										$sql = 'INSERT INTO ec_roleprice( product_id, role_label, role_price ) VALUES';
										for ( $j = 0; $j < count( $b2b_prices_items ) - 1; $j+=2 ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '( %d, %s, %s)', $product_id, $b2b_prices_items[ $j ], $b2b_prices_items[ $j + 1 ] );
										}
										$wpdb->query( $sql );
									}
								}

								if ( -1 != $this->pickup_locations_index && $product_id ) {
									$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_location_to_product WHERE product_id = %d', $product_id ) );
									if ( count( $pickup_locations_arr ) > 0 ) {
										/* 6.0.4: this query lost its "INSERT … VALUES" ( it sent only the rows ) and read the list a row before had left. */
										$sql = 'INSERT INTO ec_location_to_product( product_id, location_id ) VALUES';
										for ( $j = 0; $j < count( $pickup_locations_arr ); $j++ ) {
											if ( $j > 0 ) {
												$sql .= ',';
											}
											$sql .= $wpdb->prepare( '(%d,%d)', $product_id, $pickup_locations_arr[ $j ] );
										}
										$wpdb->query( $sql );
									}
									if ( class_exists( 'wp_easycart_locations' ) && method_exists( 'wp_easycart_locations', 'sync_product_text' ) ) {
										wp_easycart_locations::sync_product_text( array( $product_id ) ); /* 6.0.8: the product's pickup_locations column from its links */
									}
								}

							}// model number duplicate check

						}// close check for insert or update

					} // Close iteration for loop

					$processed = count( $rows );
					unset( $rows );

					$current_iteration++;

				} else {
					$processed = 0;
					$eof_reached = true;
				}

				unset( $this->headers );

				$next_offset = (int) ftell( $file );
				$done = $eof_reached || feof( $file ) || $processed < $this->limit;
				fclose( $file );
				wp_cache_flush();

				$this->importer_respond( $done, $done ? 0 : $next_offset, $line_base + $processed, '' );

			} else {
				$this->importer_respond( true, 0, 0, __( 'No URL', 'wp-easycart' ) );
			}
			die();
		}

		/**
		 * A file column the INSERT and the UPDATE of ec_product leave out: the two keys, and the columns written to their own tables
		 * after the row ( advanced_option_ids, categories, price_tiers, b2b_prices ). The one list for the column names and both
		 * value loops ( 6.0.4 ).
		 *
		 * @since 6.0.4
		 * @param int $i Column index.
		 * @return bool
		 */
		private function import_skips_column( $i ) {
			return in_array( (int) $i, array( $this->product_id_index, $this->post_id_index, $this->advanced_option_ids_index, $this->categories_index, $this->price_tiers_index, $this->b2b_prices_index, $this->yoast_description_index ), true );
		}

		/**
		 * Whether the products CSV export carries Yoast SEO's meta description ( YOAST_DESCRIPTION_COLUMN, after
		 * advanced_option_ids ). With Yoast SEO active, the product editor shows Yoast's meta description in place of WP
		 * EasyCart's own ( seo_description ), so an export without it lacked the description the merchant sees, and showed an
		 * older one the editor hides ( a customer's report ).
		 *
		 * @since 6.0.5
		 * @return bool
		 */
		public static function export_yoast_description() {
			/**
			 * Whether the products CSV export adds the yoast_meta_description column.
			 *
			 * @since 6.0.5
			 * @param bool $add Yoast SEO is active.
			 */
			return (bool) apply_filters( 'wp_easycart_product_export_yoast_description', defined( 'WPSEO_VERSION' ) );
		}

		/**
		 * Yoast SEO's meta description of each product page given: post id => text, in one query. Only store pages ( ec_store )
		 * count, so a product whose post_id names another kind of post exports none. The first value wins, as get_post_meta().
		 *
		 * @since 6.0.5
		 * @param int[] $post_ids The products' post ids.
		 * @return array
		 */
		public static function yoast_descriptions( $post_ids ) {
			global $wpdb;
			$post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );
			$found    = array();
			if ( ! $post_ids ) {
				return $found;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT pm.post_id, pm.meta_value FROM ' . $wpdb->postmeta . ' AS pm INNER JOIN ' . $wpdb->posts . ' AS p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND pm.post_id IN ( ' . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ' ) ORDER BY pm.meta_id ASC', array_merge( array( self::YOAST_DESCRIPTION_META, 'ec_store' ), $post_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from $wpdb; the only interpolation is a list of %d placeholders, every value goes through prepare().
			foreach ( (array) $rows as $row ) {
				if ( ! isset( $found[ (int) $row->post_id ] ) ) {
					$found[ (int) $row->post_id ] = (string) $row->meta_value;
				}
			}
			return $found;
		}

		/**
		 * A row's YOAST_DESCRIPTION_COLUMN cell, written to Yoast SEO's meta description on the product's own page, as the
		 * product editor's Yoast card saves it: plain text, and an empty cell deletes it ( Yoast then uses its template ). A
		 * row without the cell leaves the page alone.
		 *
		 * @since 6.0.5
		 * @param int   $post_id The product's own page.
		 * @param array $row     The CSV row.
		 */
		private function import_yoast_description( $post_id, $row ) {
			if ( -1 === $this->yoast_description_index || ! $post_id || ! is_array( $row ) || ! array_key_exists( $this->yoast_description_index, $row ) ) {
				return;
			}
			$value = sanitize_text_field( (string) $row[ $this->yoast_description_index ] );
			if ( '' === $value ) {
				delete_post_meta( (int) $post_id, self::YOAST_DESCRIPTION_META );
			} else {
				update_post_meta( (int) $post_id, self::YOAST_DESCRIPTION_META, wp_slash( $value ) );
			}
		}

		/**
		 * One cell's value for its ec_product column ( 6.0.4: one rule for new and updated products ). Prices lose their thousands
		 * separator, the model number its punctuation, product images their "ml:" prefix, pickup locations become ids ( kept in
		 * $this->import_pickup_locations for ec_location_to_product ). Description, short description and specifications keep their
		 * HTML, filtered as the product editor saves them ( wp_easycart_escape_html(); a new product's went through
		 * sanitize_text_field() and lost every tag and line break ). Any other column: a new product's is plain text, an updated
		 * product's is written as it is, as before.
		 *
		 * @since 6.0.4
		 * @param int    $j      Column index.
		 * @param string $value  The cell, entities decoded.
		 * @param bool   $is_new A new product ( INSERT ).
		 * @return string
		 */
		private function import_value( $j, $value, $is_new ) {
			$value = (string) $value;
			if ( $j === $this->price_index || $j === $this->list_price_index ) {
				return str_replace( ',', '', $value );
			}
			if ( $j === $this->model_number_index ) {
				$chars = "!@#$%^&*()+={}[]|\'\";:,<.>/?`~*";
				return preg_replace( '/[' . preg_quote( $chars, '/' ) . ']/', '', $value );
			}
			if ( $j === $this->product_images_index ) {
				$product_images = array();
				foreach ( ( '' !== $value ) ? explode( ',', $value ) : array() as $product_image ) {
					$product_images[] = ( 'ml:' === substr( $product_image, 0, 3 ) ) ? substr( $product_image, 3 ) : $product_image;
				}
				return implode( ',', $product_images );
			}
			if ( $j === $this->pickup_locations_index ) {
				$this->import_pickup_locations = array();
				foreach ( ( '' !== $value ) ? explode( ',', $value ) : array() as $pickup_location ) {
					$this->import_pickup_locations[] = (int) $pickup_location;
				}
				return implode( ',', $this->import_pickup_locations );
			}
			if ( isset( $this->headers[ $j ] ) && in_array( $this->headers[ $j ], self::IMPORT_HTML_COLUMNS, true ) ) {
				if ( function_exists( 'wp_easycart_escape_html' ) ) {
					return wp_easycart_escape_html( $value );
				}
				return function_exists( 'wp_kses_post' ) ? wp_kses_post( $value ) : sanitize_text_field( $value );
			}
			return $is_new ? sanitize_text_field( $value ) : $value;
		}

		/**
		 * The ids in a list cell ( "27, 19,12" ): whole numbers above 0, so an empty cell adds nothing ( it added category 0 ).
		 *
		 * @since 6.0.4
		 * @param string $cell The cell.
		 * @return int[]
		 */
		private function import_ids( $cell ) {
			$ids = array();
			foreach ( explode( ',', str_replace( ' ', '', (string) $cell ) ) as $id ) {
				if ( (int) $id > 0 ) {
					$ids[] = (int) $id;
				}
			}
			return $ids;
		}

		/**
		 * JSON reply for one product import chunk and stop ( since 6.0.0 ).
		 *
		 * @param bool   $done    No more rows to process.
		 * @param int    $next    Byte offset the next request should fseek() to ( 0 when done ).
		 * @param int    $line    Data rows handled so far ( passed back as 'line' ).
		 * @param string $message Extra error text prepended to the accumulated error list.
		 */
		private function importer_respond( $done, $next, $line, $message ) {
			$errors = ( '' != $message ) ? $message . "\r" . $this->error_list : $this->error_list;
			wp_send_json( array(
				'done'      => (bool) $done,
				'next'      => (int) $next,
				'line'      => (int) $line,
				'processed' => (int) $line,
				'inserted'  => (int) $this->import_inserted,
				'updated'   => (int) $this->import_updated,
				'errors'    => $errors,
			) );
		}

		function get_product_link( $product_id ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( $product ) {
				if ( ! get_option( 'ec_option_use_old_linking_style' ) ) {
					return get_permalink( $product->post_id );
				} else {
					$storepageid = get_option( 'ec_option_storepage' );
					$store_page = get_permalink( $storepageid );
					if ( substr_count( $store_page, '?' ) )
						$permalink_divider = '&';
					else
						$permalink_divider = '?';
					return $store_page . $permalink_divider . 'model_number=' . $product->model_number;
				}
			} else {
				return '';
			}
		}

		public function save_product_advanced_option_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return false;
			}
			global $wpdb;
			$sort_order = (array) $_POST['sort_order']; // XSS OK. Forced array and each item sanitized.
			$product_id = (int) $_POST['product_id'];

			foreach ( $sort_order as $sort_item ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET option_order = %d WHERE option_to_product_id = %d AND product_id = %d', 
					(int) $sort_item['order'],
					(int) $sort_item['id'],
					$product_id
				) );
			}
		}

		public function save_logic() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return false;
			}
			global $wpdb;
			$option_to_product_id = (int) $_POST['option_to_product_id'];
			$enabled = (bool) $_POST['enabled'];
			$show_field = (bool) $_POST['show_field'];
			$and_rules = wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['and_rules'] ) ), array( 'AND', 'OR' ) );
			$rules = json_decode( stripslashes( $_POST['rules'] ) ); // XSS OK - Pass JSON Rules, Process, Sanitize Each Value, Then Store.
			$rules_clean = array();
			if ( $rules && is_array( $rules ) ) {
				foreach ( (array) $rules as $rule ) { // XSS OK. Forced array and each item sanitized.
					$rules_clean[] = (object) array(
						'option_id' => (int) $rule->option_id,
						'operator' => wp_easycart_admin_verification()->filter_list( sanitize_text_field( $rule->operator ), array( '=', '!=' ) ),
						'optionitem_id' => (int) $rule->optionitem_id,
						'optionitem_value' => sanitize_text_field( $rule->optionitem_value ),
					);
				}
			}

			$meta = (object) array(
				'enabled' => $enabled,
				'show_field' => $show_field,
				'and_rules' => $and_rules,
				'rules' => $rules_clean,
			);
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET conditional_logic = %s WHERE option_to_product_id = %d', json_encode( $meta ), $option_to_product_id ) );
		}

		public function get_quick_product( $product_id ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			$product->price = $GLOBALS['currency']->get_number_only( $product->price );
			$product->list_price = $GLOBALS['currency']->get_number_only( $product->list_price );
			return $product;
		}

		public function product_quick_update() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return false;
			}
			global $wpdb;
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_product_quick_update() verified the request ( verify_access() ).
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
			$activate   = isset( $_POST['activate_in_store'] ) ? (int) $_POST['activate_in_store'] : 0;
			$new_sku = sanitize_text_field( wp_unslash( $_POST['model_number'] ) );
			$sku_owner = $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d', $new_sku, $product_id ) );
			if ( $sku_owner ) {
				return 'model-number-error';
			}
			/* 6.0.4: the product's own page, found while the row still names its SKU ( an older page is known by its shortcode ). */
			$before = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, activate_in_store FROM ec_product WHERE product_id = %d', $product_id ) );
			$own_post_id = ( $before && function_exists( 'wp_easycart_post_sync' ) ) ? (int) wp_easycart_post_sync()->find_own_post( 'product', $product_id, (int) $before->post_id ) : 0;
			$is_taxable = $vat_rate = $show_stock_quantity = $use_optionitem_quantity_tracking = $stock_quantity = 0;
			if ( $_POST['is_taxable'] == '1' || $_POST['is_taxable'] == '3' ) {
				$is_taxable = 1;
			}
			if ( $_POST['is_taxable'] == '2' || $_POST['is_taxable'] == '3' ) {
				$vat_rate = 1;
			}
			if ( $_POST['stock_option'] != '0' ) {
				$show_stock_quantity = 1;
				$stock_quantity = (int) $_POST['stock_quantity'];
			}
			if ( $_POST['stock_option'] == '2' ) {
				$use_optionitem_quantity_tracking = 1;
			}
			$sort_position = ( isset( $_POST['sort_position'] ) ) ? (int) $_POST['sort_position'] : 0;
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET
				activate_in_store = %d, show_on_startup = %d, title = %s, model_number = %s, manufacturer_id = %d,
				price = %s, list_price = %s, image1 = %s, show_stock_quantity = %d, use_optionitem_quantity_tracking = %d, is_shippable = %d,
				weight = %s, length = %s, width = %s, height = %s, is_taxable = %d, vat_rate = %s, sort_position = %d
				WHERE product_id = %d',
				$activate,
				(int) $_POST['show_on_startup'],
				wp_easycart_escape_html( wp_unslash( $_POST['title'] ) ), // XSS OK.
				sanitize_text_field( wp_unslash( $_POST['model_number'] ) ),
				ec_admin_ecv2_resolve_manufacturer( (int) $_POST['manufacturer_id'], isset( $_POST['manufacturer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['manufacturer_name'] ) ) : '' ),
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price'] ) ) ),
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['list_price'] ) ) ),
				sanitize_text_field( wp_unslash( $_POST['image1'] ) ),
				(int) $show_stock_quantity,
				(int) $use_optionitem_quantity_tracking,
				(int) $_POST['is_shippable'],
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['weight'] ) ) ),
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['length'] ) ) ),
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['width'] ) ) ),
				wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['height'] ) ) ),
				$is_taxable, $vat_rate, $sort_position,
				$product_id
			) );
			/* 6.0.4: a product tracked per variation counts its variations' stock; the panel posts 0 for it, which overwrote the
			 * total. The total is worked out from the variations instead ( it also is when the panel switches the product to them ). */
			if ( $use_optionitem_quantity_tracking ) {
				if ( class_exists( 'wp_easycart_variants' ) ) {
					wp_easycart_variants::rollup_stock( $product_id );
				}
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = %d WHERE product_id = %d', (int) $stock_quantity, $product_id ) );
			}
			/* 6.0.4: the product's page follows its title, SKU and status, as the editor's save writes them. */
			$this->sync_product_post( $product_id, $own_post_id );
			if ( $before && (int) $before->activate_in_store !== $activate ) {
				if ( $activate ) {
					do_action( 'wpeasycart_product_activated', $product_id );
				} else {
					do_action( 'wpeasycart_product_deactivated', $product_id );
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_cache_flush();
		}

		public function google_merchant_fields() {
			$upgrade_icon = 'dashicons-admin-generic';
			$upgrade_title = __( 'Google Merchant Setup', 'wp-easycart' );
			$upgrade_subtitle = '';
			$upgrade_checkbox_label = apply_filters( 'wp_easycart_admin_lock_icon', ' <span class="dashicons dashicons-lock" style="color:#FC0; margin-top:5px;"></span>' ) . __( 'Enable Google Merchant on this product.', 'wp-easycart' );
			$upgrade_button_label = __( 'Save Setup', 'wp-easycart' );
			include( $this->upgrade_file );
		}

	}
endif; // End if class_exists check

function wp_easycart_admin_products() {
	return wp_easycart_admin_products::instance();
}
wp_easycart_admin_products();

/**
 * Whether the V2 product editor is in use.
 *
 * Always true since 6.0.0: the legacy product editor ( and the
 * ec_option_admin_enable_product_details_v2 switch ) were removed. Kept
 * because PRO calls it before attaching its editor scripts.
 *
 * @since 6.0.0 Always returns true.
 *
 * @return bool
 */
function wp_easycart_product_details_v2_enabled() {
	return true;
}

if ( ! function_exists( 'ecv2_product_save_hold' ) ) {
	/**
	 * Before a product editor save ( the handler has verified the request ): a field the product's managing service owns
	 * ( wp_easycart_product_lock, e.g. a fulfillment partner ) keeps its stored value, and a save that changes something
	 * locked as a whole ( option sets, images, categories, variant rows ) stops here with a JSON error.
	 *
	 * @since 6.0.2
	 * @param string   $section    A wp_easycart_product_lock::sections() key, or '' ( nothing locked, only the update event ).
	 * @param int|null $product_id Product ( default the posted product_id ).
	 * @return array Hold for ecv2_product_save_done().
	 */
	function ecv2_product_save_hold( $section, $product_id = null ) {
		if ( null === $product_id ) {
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the calling handler verified the request.
		}
		$hold = wp_easycart_product_lock::hold( (int) $product_id, (string) $section );
		if ( $hold['blocked'] ) {
			wp_send_json_error(
				array(
					'message'    => wp_easycart_product_lock::message( (int) $product_id ),
					'managed_by' => $hold['managed_by'],
					'locked'     => $hold['locked'],
				)
			);
		}
		return $hold;
	}

	/**
	 * After a product editor save: locked columns are put back if the save changed them anyway, and
	 * wpeasycart_product_updated goes out once for the product in this request.
	 *
	 * @since 6.0.2
	 * @param array $hold From ecv2_product_save_hold().
	 */
	function ecv2_product_save_done( $hold ) {
		wp_easycart_product_lock::release( $hold );
	}
}

/* Product editor V2 Reviews tab: its allow-reviews toggle ( wp_ajax_ecdv2_reviews_toggle ) must be registered on
 * admin-ajax requests too, not only while the editor page renders. The file guards against double registration. */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_reviews_card.php' );

add_action( 'wp_ajax_ec_admin_ajax_ecdv2_activity', 'ec_admin_ajax_ecdv2_activity' );
function ec_admin_ajax_ecdv2_activity() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		wp_send_json_error();
	}
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error();
	}
	global $wpdb;
	$product_id = (int) $_POST['product_id'];

	$totals = $wpdb->get_row( $wpdb->prepare(
		'SELECT COALESCE( SUM( quantity ), 0 ) AS units, COALESCE( SUM( quantity * unit_price ), 0 ) AS revenue, COUNT( DISTINCT order_id ) AS order_count
		 FROM ec_orderdetail WHERE product_id = %d', $product_id
	) );

	$recent_orders = $wpdb->get_results( $wpdb->prepare(
		'SELECT ec_order.order_id, ec_order.order_date, ec_order.orderstatus_id, ec_order.billing_first_name, ec_order.billing_last_name, ec_order.user_email,
				ec_orderdetail.quantity, ec_orderdetail.unit_price
		 FROM ec_orderdetail
		 INNER JOIN ec_order ON ec_order.order_id = ec_orderdetail.order_id
		 WHERE ec_orderdetail.product_id = %d
		 ORDER BY ec_order.order_date DESC LIMIT 8', $product_id
	) );

	$top_customers = $wpdb->get_results( $wpdb->prepare(
		'SELECT ec_order.user_id, ec_order.user_email, ec_order.billing_first_name, ec_order.billing_last_name,
				SUM( ec_orderdetail.quantity ) AS units, COUNT( DISTINCT ec_order.order_id ) AS orders
		 FROM ec_orderdetail
		 INNER JOIN ec_order ON ec_order.order_id = ec_orderdetail.order_id
		 WHERE ec_orderdetail.product_id = %d
		 GROUP BY ec_order.user_id, ec_order.user_email, ec_order.billing_first_name, ec_order.billing_last_name
		 ORDER BY units DESC LIMIT 5', $product_id
	) );

	/* Reviews are not part of Activity ( 6.0.0 ): the product editor has its own Reviews tab. */

	$subscribers = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_product_subscriber WHERE product_id = %d AND status = 'subscribed'", $product_id ) );
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT views, last_viewed FROM ec_product WHERE product_id = %d', $product_id ) );

	$status_labels = apply_filters( 'wp_easycart_admin_v2_order_status_labels', array() );

	$recent_orders = stripslashes_deep( $recent_orders );
	$top_customers = stripslashes_deep( $top_customers );

	wp_send_json_success( array(
		'units'           => (int) $totals->units,
		'revenue'         => (float) $totals->revenue,
		'order_count'     => (int) $totals->order_count,
		'views'           => $product ? (int) $product->views : 0,
		'last_viewed'     => ( $product && '0000-00-00 00:00:00' !== $product->last_viewed ) ? $product->last_viewed : '',
		'subscribers'     => $subscribers,
		'recent_orders'   => $recent_orders,
		'top_customers'   => $top_customers,
		'status_labels'   => $status_labels,
	) );
}

add_action( 'wp_ajax_ec_admin_ajax_ecdv2_review_status', 'ec_admin_ajax_ecdv2_review_status' );
function ec_admin_ajax_ecdv2_review_status() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		wp_send_json_error();
	}
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error();
	}
	$review_id = isset( $_POST['review_id'] ) ? (int) $_POST['review_id'] : 0;
	$approved  = ! empty( $_POST['approved'] ) ? 1 : 0;
	/* 6.0.7: through the review writer, which also forgets the rating summary and product rows ( this switch only fired wpeasycart_review_status_updated ). */
	$done = wp_easycart_review_writer::set_approved( $review_id, $approved, 'product_editor' );
	if ( is_wp_error( $done ) ) {
		wp_send_json_error( array( 'message' => $done->get_error_message() ) );
	}
	wp_send_json_success( array( 'approved' => $approved ) );
}







add_action( 'wp_ajax_ec_admin_ajax_save_product_details_basic', 'ec_admin_ajax_save_product_details_basic' );
function ec_admin_ajax_save_product_details_basic() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}
	global $wpdb;
	$wpec_hold = ecv2_product_save_hold( 'basic' ); /* 6.0.2: locked fields keep their stored value */
	/* 6.0.4: a SKU another product uses ( or none, or characters a SKU can't hold ) refuses the save with the reason, which the
	 * editor shows under the SKU field. The save used to skip every change on General and still answer as saved. */
	$sku_problem = wp_easycart_admin_products()->model_number_problem();
	if ( '' !== $sku_problem ) {
		wp_easycart_product_lock::release( $wpec_hold, false );
		wp_send_json_error(
			array(
				'message' => wp_easycart_admin_products()->model_number_message( $sku_problem ),
				'field'   => 'model_number',
				'code'    => $sku_problem,
			)
		);
	}
	/* 6.0.4 ( editor plan Phase 2 ): a new product's draft becomes a product on its first Save, which announces it as added
	 * ( as Quick add does ), not as updated. */
	$wpec_draft = isset( $_POST['product_id'] ) && (int) $_POST['product_id'] > 0 && class_exists( 'wp_easycart_product_drafts' ) && wp_easycart_product_drafts::is_draft( (int) $_POST['product_id'] );
	if ( $wpec_draft ) {
		wp_easycart_product_writer::hold_updated( (int) $_POST['product_id'] );
	}
	$result = wp_easycart_admin_products()->save_product_details_basic();
	ecv2_product_save_done( $wpec_hold );
	if ( $wpec_draft ) {
		wp_easycart_product_drafts::promote( (int) $_POST['product_id'] );
	}
	if ( $_POST['product_id'] == '0' ) {
		$product_id = $result;
	} else {
		$product_id = (int) $_POST['product_id'];
	}
	$page_row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $wpdb->prefix . 'posts.guid, ' . $wpdb->prefix . 'posts.post_name FROM ec_product LEFT JOIN ' . $wpdb->prefix . 'posts ON ' . $wpdb->prefix . 'posts.ID = ec_product.post_id WHERE product_id = %d', $product_id ) );
	echo json_encode( array(
		'product_id' => (int) $product_id,
		'link' => wp_easycart_admin_products()->get_product_link( $product_id ),
		'post_slug' => ( $page_row && '' !== (string) $page_row->post_name ) ? $page_row->post_name : basename( $page_row ? (string) $page_row->guid : '' ) /* 6.0.8: the page's own name */
	) );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_options', 'ec_admin_ajax_save_product_details_options' );
function ec_admin_ajax_save_product_details_options() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'options' );
	$saved     = wp_easycart_admin_products()->save_product_details_options();
	if ( is_wp_error( $saved ) ) {
		/* 6.0.2: too many variants; nothing was changed. */
		wp_easycart_product_lock::release( $wpec_hold, false );
		wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
	}
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_add_advanced_option', 'ec_admin_ajax_product_details_add_advanced_option' );
function ec_admin_ajax_product_details_add_advanced_option() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	$option_to_product_id = wp_easycart_admin_products()->add_advanced_option();
	ecv2_product_save_done( $wpec_hold );
	$product_id = (int) $_POST['product_id'];
	global $wpdb;
	$advanced_options = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_option.*, ec_option_to_product.product_id, ec_option_to_product.option_to_product_id, ec_option_to_product.conditional_logic FROM ec_option_to_product, ec_option WHERE ec_option_to_product.product_id = %d AND ec_option.option_id = ec_option_to_product.option_id ORDER BY ec_option_to_product.option_order', $product_id ) );
	foreach ( $advanced_options as $advanced_option ) {
		echo '<div class="ec_admin_option_row" id="ec_admin_product_details_advanced_option_row_' . esc_attr( $advanced_option->option_to_product_id ) . '" data-id="' . esc_attr( $advanced_option->option_to_product_id ) . '"><span>' . esc_attr( $advanced_option->option_name ) . '</span><span>' . esc_attr( $advanced_option->option_type ) . '</span><span>' . ( $advanced_option->option_required ? 'Yes' : 'No' ) . '</span><span><a href="" onclick="return ec_admin_product_details_delete_advanced_option( \'' . esc_attr( $advanced_option->option_to_product_id ) . '\' );"><div class="dashicons-before dashicons-trash"></div></a></span>';
		do_action( 'wp_easycart_admin_product_advanced_option_row_end', $advanced_option );
		echo '</div>';
	}
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_delete_advanced_option', 'ec_admin_ajax_product_details_delete_advanced_option' );
function ec_admin_ajax_product_details_delete_advanced_option() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	global $wpdb;
	$option_to_product_id = (int) $_POST['option_to_product_id'];
	$product_id = $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_option_to_product WHERE option_to_product_id = %d', $option_to_product_id ) );
	$wpec_hold = ecv2_product_save_hold( '', (int) $product_id );
	wp_easycart_admin_products()->delete_advanced_option();
	ecv2_product_save_done( $wpec_hold );
	$advanced_options = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_option.*, ec_option_to_product.product_id, ec_option_to_product.option_to_product_id, ec_option_to_product.conditional_logic FROM ec_option_to_product, ec_option WHERE ec_option_to_product.product_id = %d AND ec_option.option_id = ec_option_to_product.option_id ORDER BY ec_option_to_product.option_order', $product_id ) );
	foreach ( $advanced_options as $advanced_option ) {
		echo '<div class="ec_admin_option_row" id="ec_admin_product_details_advanced_option_row_' . esc_attr( $advanced_option->option_to_product_id ) . '" data-id="' . esc_attr( $advanced_option->option_to_product_id ) . '"><span>' . esc_attr( $advanced_option->option_name ) . '</span><span>' . esc_attr( $advanced_option->option_type ) . '</span><span>' . ( $advanced_option->option_required ? 'Yes' : 'No' ) . '</span><span><a href="" onclick="return ec_admin_product_details_delete_advanced_option( \'' . esc_attr( $advanced_option->option_to_product_id ) . '\' );"><div class="dashicons-before dashicons-trash"></div></a></span>';
		do_action( 'wp_easycart_admin_product_advanced_option_row_end', $advanced_option );
		echo '</div>';
	}
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_images', 'ec_admin_ajax_save_product_details_images' );
function ec_admin_ajax_save_product_details_images() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'images' );
	wp_easycart_admin_products()->save_product_details_images();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_menus', 'ec_admin_ajax_save_product_details_menus' );
function ec_admin_ajax_save_product_details_menus() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_menus();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_add_category', 'ec_admin_ajax_product_details_add_category' );
function ec_admin_ajax_product_details_add_category() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'categories' );
	$categoryitem_id = wp_easycart_admin_products()->add_category();
	ecv2_product_save_done( $wpec_hold );
	global $wpdb;
	$category = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_categoryitem.category_id, ec_category.category_name FROM ec_categoryitem, ec_category WHERE ec_categoryitem.categoryitem_id = %d AND ec_category.category_id = ec_categoryitem.category_id', $categoryitem_id ) );
	echo '<div class="ec_admin_category_row" id="ec_admin_product_details_category_row_' . esc_attr( $category->category_id ) . '"><span>' . esc_attr( $category->category_name ) . '</span><span><a href="" onclick="return ec_admin_product_details_delete_category( \'' . esc_attr( $category->category_id ) . '\' );"><div class="dashicons-before dashicons-trash"></div></a></span></div>';
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_create_category', 'ec_admin_ajax_product_details_create_category' );
function ec_admin_ajax_product_details_create_category() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}
	global $wpdb;
	$category_name = isset( $_POST['category_name'] ) ? sanitize_text_field( wp_unslash( $_POST['category_name'] ) ) : '';
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( '' === $category_name || ! $product_id ) {
		wp_send_json_error( array( 'message' => __( 'Enter a category name.', 'wp-easycart' ) ) );
	}
	$wpec_hold = ecv2_product_save_hold( 'categories', $product_id ); /* 6.0.2 */

	/* Reuse an existing category on a case-insensitive name match rather than
	 * creating near-duplicates ( "sale" vs "Sale" ). */
	$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT category_id, category_name FROM ec_category WHERE LOWER( category_name ) = %s', strtolower( $category_name ) ) );
	if ( $existing ) {
		$category_id = (int) $existing->category_id;
		$category_name = $existing->category_name;
		$existed = true;
	} else {
		$wpdb->insert( 'ec_category', array( 'category_name' => $category_name ), array( '%s' ) );
		$category_id = (int) $wpdb->insert_id;
		if ( ! $category_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not create the category.', 'wp-easycart' ) ) );
		}
		$existed = false;
		/* Storefront page, matching the categories admin ( non-fatal: the
		 * categories manager heals a missing post ). */
		if ( function_exists( 'wp_easycart_post_sync' ) ) {
			wp_easycart_post_sync()->insert( 'category', $category_id, array(
				'post_title'   => $category_name,
				'post_name'    => sanitize_title( $category_name ),
				'post_content' => '[ec_store groupid="' . $category_id . '"]',
			) );
		}
	}

	/* Assign to the product ( skip when already assigned ). 6.0.4: the editor posts assign=0 and adds it to the product with
	 * the rest of its changes when it is saved; a new category is a record of its own, made at once. */
	$already = $wpdb->get_var( $wpdb->prepare( 'SELECT categoryitem_id FROM ec_categoryitem WHERE product_id = %d AND category_id = %d', $product_id, $category_id ) );
	if ( ! $already && ( ! isset( $_POST['assign'] ) || '0' !== sanitize_text_field( wp_unslash( $_POST['assign'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_access() checked the nonce above.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_categoryitem( product_id, category_id ) VALUES( %d, %d )', $product_id, $category_id ) );
	}
	wp_cache_flush();
	ecv2_product_save_done( $wpec_hold );
	do_action( 'wpeasycart_category_created_inline', $category_id, $product_id, $existed );
	wp_send_json_success( array( 'category_id' => $category_id, 'category_name' => $category_name, 'existed' => $existed, 'already_assigned' => (bool) $already ) );
}
/* 6.0.4 ( editor plan Phase 2 ): the editor's categories save with the product. */
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_categories', 'ec_admin_ajax_save_product_details_categories' );
function ec_admin_ajax_save_product_details_categories() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify_access() checked the nonce above.
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id || ! isset( $_POST['categories_sent'] ) ) {
		wp_send_json_error( array( 'message' => __( 'The categories could not be saved.', 'wp-easycart' ) ) );
	}
	$wanted = isset( $_POST['category_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['category_ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every id goes through intval().
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$wpec_hold = ecv2_product_save_hold( 'categories', $product_id );
	$changed = wp_easycart_admin_products()->set_categories( $product_id, $wanted );
	ecv2_product_save_done( $wpec_hold );
	wp_send_json_success( $changed );
}
/* 6.0.4 ( editor plan Phase 2 ): volume pricing and role prices save with the product. */
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_price_rules', 'ec_admin_ajax_save_product_details_price_rules' );
function ec_admin_ajax_save_product_details_price_rules() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify_access() checked the nonce above.
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id || ! isset( $_POST['price_rules_sent'] ) ) {
		wp_send_json_error( array( 'message' => __( 'The price breaks could not be saved.', 'wp-easycart' ) ) );
	}
	/* A list on the page is sent with its flag even when empty ( every row removed ); a list not on the page is left alone. */
	$tiers = ! empty( $_POST['tiers_shown'] ) ? ( isset( $_POST['tiers'] ) ? (array) wp_unslash( $_POST['tiers'] ) : array() ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_price_rules() sanitizes every value.
	$roles = ! empty( $_POST['roles_shown'] ) ? ( isset( $_POST['roles'] ) ? (array) wp_unslash( $_POST['roles'] ) : array() ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_price_rules() sanitizes every value.
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$wpec_hold = ecv2_product_save_hold( '', $product_id );
	$saved = wp_easycart_admin_products()->save_price_rules( $product_id, $tiers, $roles );
	ecv2_product_save_done( $wpec_hold );
	if ( is_wp_error( $saved ) ) {
		wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
	}
	wp_send_json_success( $saved );
}
if ( ! function_exists( 'wp_easycart_admin_product_new_url' ) ) {
	/**
	 * Add product's address: the product builder ( 6.0.7, D5; load_products_list() ). Every Add product goes there ( Matt
	 * 2026-10-10: one Add product, nothing made until Create, never the editor on a draft ); a draft link from a page opened before
	 * lands here too.
	 *
	 * @since 6.0.4
	 * @param array $args 6.0.7: query arguments for the builder ( category => id preselects a category ).
	 * @return string
	 */
	function wp_easycart_admin_product_new_url( $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', (array) $args ), admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=add-new' ) );
	}
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_delete_category', 'ec_admin_ajax_product_details_delete_category' );
function ec_admin_ajax_product_details_delete_category() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'categories' );
	wp_easycart_admin_products()->delete_category();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_quantities', 'ec_admin_ajax_save_product_details_quantities' );
function ec_admin_ajax_save_product_details_quantities() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'quantities' );
	wp_easycart_admin_products()->save_product_details_quantities();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_add_optionitem_quantity', 'ec_admin_ajax_product_details_add_optionitem_quantity' );
function ec_admin_ajax_product_details_add_optionitem_quantity() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'variant_rows' );
	$optionitemquantity_id = wp_easycart_admin_products()->add_optionitem_quantity();
	ecv2_product_save_done( $wpec_hold );
	global $wpdb;
	$option_item_quantity = $wpdb->get_row( $wpdb->prepare( 'SELECT 
				ec_optionitemquantity.*, 
				optionitem1.optionitem_name as optionitem_name_1, 
				optionitem2.optionitem_name as optionitem_name_2, 
				optionitem3.optionitem_name as optionitem_name_3, 
				optionitem4.optionitem_name as optionitem_name_4, 
				optionitem5.optionitem_name as optionitem_name_5
			FROM 
				ec_optionitemquantity 
				LEFT JOIN ec_optionitem AS optionitem1 ON ( optionitem1.optionitem_id = ec_optionitemquantity.optionitem_id_1 )
				LEFT JOIN ec_optionitem AS optionitem2 ON ( optionitem2.optionitem_id = ec_optionitemquantity.optionitem_id_2 )
				LEFT JOIN ec_optionitem AS optionitem3 ON ( optionitem3.optionitem_id = ec_optionitemquantity.optionitem_id_3 )
				LEFT JOIN ec_optionitem AS optionitem4 ON ( optionitem4.optionitem_id = ec_optionitemquantity.optionitem_id_4 )
				LEFT JOIN ec_optionitem AS optionitem5 ON ( optionitem5.optionitem_id = ec_optionitemquantity.optionitem_id_5 )
			WHERE 
				ec_optionitemquantity.optionitemquantity_id = %d', $optionitemquantity_id ) );
	echo '<div id="ec_admin_product_details_optionitem_quantity_row_' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '" class="ec_admin_opionitem_quantity_row"><label>';
				echo esc_attr( $option_item_quantity->optionitem_name_1 );
				if ( $option_item_quantity->optionitem_id_2 )
					echo ', ' . esc_attr( $option_item_quantity->optionitem_name_2 );
				if ( $option_item_quantity->optionitem_id_3 )
					echo ', ' . esc_attr( $option_item_quantity->optionitem_name_3 );
				if ( $option_item_quantity->optionitem_id_4 )
					echo ', ' . esc_attr( $option_item_quantity->optionitem_name_4 );
				if ( $option_item_quantity->optionitem_id_5 )
					echo ', ' . esc_attr( $option_item_quantity->optionitem_name_5 );

				echo '</label><input type="number" name="optionitem_quantity_' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '" id="optionitem_quantity_' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '" value="' . esc_attr( $option_item_quantity->quantity ) . '" onchange="return ec_admin_product_details_update_optionitem_quantity( \'' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '\' )" /><span><a href="#" onclick="return ec_admin_product_details_delete_optionitem_quantity( \'' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '\' )" title="' . esc_attr__( 'Delete', 'wp-easycart' ) . '"><div class="dashicons-before dashicons-trash"></div></a> <a href="#" onclick="return ec_admin_product_details_update_optionitem_quantity( \'' . esc_attr( $option_item_quantity->optionitemquantity_id ) . '\' )" title="' . esc_attr__( 'Save', 'wp-easycart' ) . '"><div class="dashicons-before dashicons-yes"></div></a>';
				echo '</div>';
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_update_optionitem_quantity', 'ec_admin_ajax_product_details_update_optionitem_quantity' );
function ec_admin_ajax_product_details_update_optionitem_quantity() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'variant_stock' );
	wp_easycart_admin_products()->update_optionitem_quantity();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_delete_optionitem_quantity', 'ec_admin_ajax_product_details_delete_optionitem_quantity' );
function ec_admin_ajax_product_details_delete_optionitem_quantity() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'variant_rows' );
	wp_easycart_admin_products()->delete_optionitem_quantity();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_pricing', 'ec_admin_ajax_save_product_details_pricing' );
function ec_admin_ajax_save_product_details_pricing() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'pricing' );
	wp_easycart_admin_products()->save_product_details_pricing();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_add_price_tier', 'ec_admin_ajax_product_details_add_price_tier' );
function ec_admin_ajax_product_details_add_price_tier() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	$pricetier_id = wp_easycart_admin_products()->add_price_tier();
	ecv2_product_save_done( $wpec_hold );
	/* 6.0.2: a refused tier ( volume pricing is Pro ) answers why instead of a row. */
	if ( is_wp_error( $pricetier_id ) || ! $pricetier_id ) {
		wp_send_json_error( array( 'message' => is_wp_error( $pricetier_id ) ? $pricetier_id->get_error_message() : __( 'The price tier could not be added.', 'wp-easycart' ) ) );
	}
	global $wpdb;
	$price_tier = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_pricetier.* FROM ec_pricetier WHERE pricetier_id = %d ORDER BY quantity ASC', $pricetier_id ) );
	echo '<div class="ec_admin_price_tier_row" id="ec_admin_product_details_price_tier_row_' . esc_attr( $price_tier->pricetier_id ) . '"><span><input type="number" value="' . esc_attr( $price_tier->quantity ) . '" id="ec_admin_product_details_price_tier_row_' . esc_attr( $price_tier->pricetier_id ) . '_quantity" onchange="ec_admin_product_details_edit_price_tier( \'' . esc_attr( $price_tier->pricetier_id ) . '\' );" /></span><span><input type="number" min="0" step=".001" value="' . esc_attr( number_format( $price_tier->price, 2, '.', '' ) ) . '" id="ec_admin_product_details_price_tier_row_' . esc_attr( $price_tier->pricetier_id ) . '_price" onchange="ec_admin_product_details_edit_price_tier( \'' . esc_attr( $price_tier->pricetier_id ) . '\' );" /></span><span><a href="" onclick="return ec_admin_product_details_delete_price_tier( \'' . esc_attr( $price_tier->pricetier_id ) . '\' );" title="' . esc_attr__( 'Delete', 'wp-easycart' ) . '"><div class="dashicons-before dashicons-trash"></div></a><a href="" onclick="return ec_admin_product_details_edit_price_tier( \'' . esc_attr( $price_tier->pricetier_id ) . '\' );" title="' . esc_attr__( 'Save', 'wp-easycart' ) . '"><div class="dashicons-before dashicons-yes"></div></a></span></div>';
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_update_price_tier', 'ec_admin_ajax_product_details_update_price_tier' );
function ec_admin_ajax_product_details_update_price_tier() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	$pricetier_id = wp_easycart_admin_products()->update_price_tier();
	ecv2_product_save_done( $wpec_hold );
	if ( is_wp_error( $pricetier_id ) ) {
		wp_send_json_error( array( 'message' => $pricetier_id->get_error_message() ) );
	}
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_delete_price_tier', 'ec_admin_ajax_product_details_delete_price_tier' );
function ec_admin_ajax_product_details_delete_price_tier() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->delete_price_tier();
	ecv2_product_save_done( $wpec_hold );
	die();

}
add_action( 'wp_ajax_ec_admin_ajax_product_details_add_role_price', 'ec_admin_ajax_product_details_add_role_price' );
function ec_admin_ajax_product_details_add_role_price() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	$roleprice_id = wp_easycart_admin_products()->add_role_price();
	ecv2_product_save_done( $wpec_hold );
	/* 6.0.2: a refused role price ( Pro, no role chosen, an unknown role or a second price for the role ) answers why. */
	if ( is_wp_error( $roleprice_id ) || ! $roleprice_id ) {
		wp_send_json_error( array( 'message' => is_wp_error( $roleprice_id ) ? $roleprice_id->get_error_message() : __( 'Could not add the role price.', 'wp-easycart' ) ) );
	}
	global $wpdb;
	$role_price = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_roleprice.* FROM ec_roleprice WHERE roleprice_id = %d ORDER BY role_label ASC', $roleprice_id ) );
	echo '<div class="ec_admin_role_price_row" id="ec_admin_product_details_role_price_row_' . esc_attr( $role_price->roleprice_id ) . '"><span>' . esc_attr( $role_price->role_label ) . '</span><span>' . esc_attr( $GLOBALS['currency']->get_currency_display( $role_price->role_price ) ) . '</span><span><a href="" onclick="return ec_admin_product_details_delete_role_price( \'' . esc_attr( $role_price->roleprice_id ) . '\' );"><div class="dashicons-before dashicons-trash"></div></a></span></div>';
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_details_delete_role_price', 'ec_admin_ajax_product_details_delete_role_price' );
function ec_admin_ajax_product_details_delete_role_price() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->delete_role_price();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_packaging', 'ec_admin_ajax_save_product_details_packaging' );
function ec_admin_ajax_save_product_details_packaging() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'packaging' );
	wp_easycart_admin_products()->save_product_details_packaging();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_customs', 'ec_admin_ajax_save_product_details_customs' );
function ec_admin_ajax_save_product_details_customs() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'customs' );
	wp_easycart_admin_products()->save_product_details_customs();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_shipping', 'ec_admin_ajax_save_product_details_shipping' );
function ec_admin_ajax_save_product_details_shipping() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'shipping' );
	wp_easycart_admin_products()->save_product_details_shipping();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_short_description', 'ec_admin_ajax_save_product_details_short_description' );
function ec_admin_ajax_save_product_details_short_description() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_short_description();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_specifications', 'ec_admin_ajax_save_product_details_specifications' );
function ec_admin_ajax_save_product_details_specifications() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_specifications();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_order_completed_note', 'ec_admin_ajax_save_product_details_order_completed_note' );
function ec_admin_ajax_save_product_details_order_completed_note() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_order_completed_note();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_order_completed_email_note', 'ec_admin_ajax_save_product_details_order_completed_email_note' );
function ec_admin_ajax_save_product_details_order_completed_email_note() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_order_completed_email_note();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_order_completed_details_note', 'ec_admin_ajax_save_product_details_order_completed_details_note' );
function ec_admin_ajax_save_product_details_order_completed_details_note() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_order_completed_details_note();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_tags', 'ec_admin_ajax_save_product_details_tags' );
function ec_admin_ajax_save_product_details_tags() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_tags();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_featured_products', 'ec_admin_ajax_save_product_details_featured_products' );
function ec_admin_ajax_save_product_details_featured_products() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_featured_products();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_general_options', 'ec_admin_ajax_save_product_details_general_options' );
function ec_admin_ajax_save_product_details_general_options() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_general_options();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_tax', 'ec_admin_ajax_save_product_details_tax' );
function ec_admin_ajax_save_product_details_tax() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_tax();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_deconetwork', 'ec_admin_ajax_save_product_details_deconetwork' );
function ec_admin_ajax_save_product_details_deconetwork() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_deconetwork();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_subscription', 'ec_admin_ajax_save_product_details_subscription' );
function ec_admin_ajax_save_product_details_subscription() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'subscription' ); /* 6.0.3: a plan group's products keep their billing */
	wp_easycart_admin_products()->save_product_details_subscription();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_seo', 'ec_admin_ajax_save_product_details_seo' );
function ec_admin_ajax_save_product_details_seo() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_seo();
	ecv2_product_save_done( $wpec_hold );
	die();

}

add_action( 'wp_ajax_ec_admin_ajax_save_product_details_yoast_seo', 'ec_admin_ajax_save_product_details_yoast_seo' );
/**
 * Product editor V2, SEO tab: save the Yoast SEO card to the product post's Yoast meta.
 * Empty values delete the meta so Yoast falls back to its templates, as Yoast itself does.
 *
 * @since 6.0.0
 */
function ec_admin_ajax_save_product_details_yoast_seo() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ), 403 );
	}
	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-product-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ), 403 );
	}
	if ( ! defined( 'WPSEO_VERSION' ) ) {
		wp_send_json_error( array( 'message' => __( 'Yoast SEO is not active.', 'wp-easycart' ) ), 400 );
	}
	global $wpdb;
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, model_number FROM ec_product WHERE product_id = %d', $product_id ) );
	$post_id    = $product ? (int) $product->post_id : 0;
	if ( ! $post_id || ! get_post( $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'This product has no WordPress page to store Yoast data on.', 'wp-easycart' ) ), 400 );
	}

	$noindex = isset( $_POST['yoast_noindex'] ) ? sanitize_key( wp_unslash( $_POST['yoast_noindex'] ) ) : '0';
	$values  = array(
		'_yoast_wpseo_title'               => isset( $_POST['yoast_title'] ) ? sanitize_text_field( wp_unslash( $_POST['yoast_title'] ) ) : '',
		'_yoast_wpseo_metadesc'            => isset( $_POST['yoast_metadesc'] ) ? sanitize_text_field( wp_unslash( $_POST['yoast_metadesc'] ) ) : '',
		'_yoast_wpseo_focuskw'             => isset( $_POST['yoast_focuskw'] ) ? sanitize_text_field( wp_unslash( $_POST['yoast_focuskw'] ) ) : '',
		'_yoast_wpseo_canonical'           => isset( $_POST['yoast_canonical'] ) ? esc_url_raw( trim( wp_unslash( $_POST['yoast_canonical'] ) ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by esc_url_raw().
		'_yoast_wpseo_meta-robots-noindex' => in_array( $noindex, array( '1', '2' ), true ) ? $noindex : '',
	);
	foreach ( $values as $meta_key => $meta_value ) {
		if ( '' === $meta_value ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, $meta_value );
		}
	}
	/* Yoast's post meta watcher refreshes the post's indexable from these meta writes. */
	do_action( 'wp_easycart_product_yoast_seo_saved', $product_id, $post_id, $values );
	wp_cache_delete( 'wpeasycart-product-seo-' . $product->model_number, 'wpeasycart-product-seo' );
	ecv2_product_save_done( ecv2_product_save_hold( '', $product_id ) ); /* 6.0.2: wpeasycart_product_updated */
	wp_send_json_success( array( 'saved' => true ) );
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_downloads', 'ec_admin_ajax_save_product_details_downloads' );
function ec_admin_ajax_save_product_details_downloads() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_details_downloads();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_get_optionitem_images_content', 'ec_admin_ajax_get_optionitem_images_content' );
function ec_admin_ajax_get_optionitem_images_content() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	global $wpdb;
	$optionitems = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.*, ec_optionitemimage.image1, ec_optionitemimage.image2, ec_optionitemimage.image3, ec_optionitemimage.image4, ec_optionitemimage.image5 FROM ec_optionitem LEFT JOIN ec_optionitemimage ON ( ec_optionitemimage.optionitem_id = ec_optionitem.optionitem_id AND ec_optionitemimage.product_id = %d ) WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['product_id'], (int) $_POST['option_id'] ) );
	$advanced_options = $wpdb->get_results( 'SELECT * FROM ec_option WHERE option_type != "basic-combo" AND option_type != "basic-swatch" ORDER BY option_label ASC' );

	echo '<div id="ec_admin_add_new_optionitem_image_row">';
	echo '<label>' . esc_attr__( 'Choose Option', 'wp-easycart' ) . ':</label>';
	echo '<select name="optionitems_images" id="optionitems_images" onchange="ec_admin_product_details_update_optionitem_images();">';
	foreach ( $optionitems as $optionitem ) {
		echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '<div id="optionitem_images_holder">';
	for ( $i = 0; $i < count( $optionitems ); $i++ ) {
		echo '<div class="ec_admin_optionitem_image_row';
		if ( 0 != $i ) {
			echo ' ec_admin_hidden';
		}
		echo '" id="ec_admin_product_details_optionitem_image_row_' . esc_attr( $optionitems[ $i ]->optionitem_id ) . '">';
		echo '<div class="ec_admin_product_details_optionitem_image_row_label">' . esc_attr__( 'Images for', 'wp-easycart' ) . ' ' . esc_attr( $optionitems[ $i ]->optionitem_name ) . '</div>';
		$fields = array(
			array(
				'name'				=> 'image1_' . $optionitems[ $i ]->optionitem_id,
				'type'				=> 'image_upload',
				'label'				=> __( 'Image 1', 'wp-easycart' ),
				'required' 			=> false,
				'validation_type' 	=> 'image',
				'visible'			=> true,
				'value'				=> $optionitems[ $i ]->image1
			),
			array(
				'name'				=> 'image2_' . $optionitems[ $i ]->optionitem_id,
				'type'				=> 'image_upload',
				'label'				=> __( 'Image 2', 'wp-easycart' ),
				'required' 			=> false,
				'validation_type' 	=> 'image',
				'visible'			=> true,
				'value'				=> $optionitems[ $i ]->image2
			),
			array(
				'name'				=> 'image3_' . $optionitems[ $i ]->optionitem_id,
				'type'				=> 'image_upload',
				'label'				=> __( 'Image 3', 'wp-easycart' ),
				'required' 			=> false,
				'validation_type' 	=> 'image',
				'visible'			=> true,
				'value'				=> $optionitems[ $i ]->image3
			),
			array(
				'name'				=> 'image4_' . $optionitems[ $i ]->optionitem_id,
				'type'				=> 'image_upload',
				'label'				=> __( 'Image 4', 'wp-easycart' ),
				'required' 			=> false,
				'validation_type' 	=> 'image',
				'visible'			=> true,
				'value'				=> $optionitems[ $i ]->image4
			),
			array(
				'name'				=> 'image5_' . $optionitems[ $i ]->optionitem_id,
				'type'				=> 'image_upload',
				'label'				=> __( 'Image 5', 'wp-easycart' ),
				'required' 			=> false,
				'validation_type' 	=> 'image',
				'visible'			=> true,
				'value'				=> $optionitems[ $i ]->image5
			)
		);
		$details = new wp_easycart_admin_details();
		$details->print_fields( $fields );
		echo '</div>';
	}
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_get_optionitem_quantity_content', 'ec_admin_ajax_get_optionitem_quantity_content' );
function ec_admin_ajax_get_optionitem_quantity_content() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	global $wpdb;
	$optionitems1 = array();
	$optionitems2 = array();
	$optionitems3 = array();
	$optionitems4 = array();
	$optionitems5 = array();
	if ( isset( $_POST['option1'] ) )
		$optionitems1 = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.* FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['option1'] ) );
	if ( isset( $_POST['option2'] ) )
		$optionitems2 = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.* FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['option2'] ) );
	if ( isset( $_POST['option3'] ) )
		$optionitems3 = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.* FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['option3'] ) );
	if ( isset( $_POST['option4'] ) )
		$optionitems4 = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.* FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['option4'] ) );
	if ( isset( $_POST['option5'] ) )
		$optionitems5 = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitem.* FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', (int) $_POST['option5'] ) );

	$option_item_quantities = $wpdb->get_results( $wpdb->prepare( 'SELECT 
			ec_optionitemquantity.*, 
			optionitem1.optionitem_name as optionitem_name_1, 
			optionitem2.optionitem_name as optionitem_name_2, 
			optionitem3.optionitem_name as optionitem_name_3, 
			optionitem4.optionitem_name as optionitem_name_4, 
			optionitem5.optionitem_name as optionitem_name_5
		FROM 
			ec_optionitemquantity 
			LEFT JOIN ec_optionitem AS optionitem1 ON ( optionitem1.optionitem_id = ec_optionitemquantity.optionitem_id_1 )
			LEFT JOIN ec_optionitem AS optionitem2 ON ( optionitem2.optionitem_id = ec_optionitemquantity.optionitem_id_2 )
			LEFT JOIN ec_optionitem AS optionitem3 ON ( optionitem3.optionitem_id = ec_optionitemquantity.optionitem_id_3 )
			LEFT JOIN ec_optionitem AS optionitem4 ON ( optionitem4.optionitem_id = ec_optionitemquantity.optionitem_id_4 )
			LEFT JOIN ec_optionitem AS optionitem5 ON ( optionitem5.optionitem_id = ec_optionitemquantity.optionitem_id_5 )
		WHERE 
			ec_optionitemquantity.product_id = %d', 
	(int) $_POST['product_id'] ) );

	// 6.0.2: the import form carries the nonce WP EasyCart PRO's Import Variations checks ( wp_easycart_variant_import_nonce ).
	$import_product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_access() checked the nonce above.
	echo '<div id="ec_admin_add_new_optionitem_quantity_row"><h3>' . esc_attr__( 'Add New Quantity Item', 'wp-easycart' ) . ' <a href="admin.php?page=wp-easycart-products&subpage=products&product_id=' . esc_attr( (int) $_POST['product_id'] ) . '&ec_admin_form_action=export-option-item-quantities" target="_blank"' . wp_easycart_escape_html( apply_filters( 'wp_easycart_admin_lock_icon', ' onclick="return show_pro_required();"' ) ) . '>' . esc_attr__( 'Export', 'wp-easycart' ) . wp_easycart_escape_html( apply_filters( 'wp_easycart_admin_lock_icon', ' <span class="dashicons dashicons-lock" style="color:#FC0; margin-top:8px;"></span>' ) ) . '</a><form action="" method="POST" enctype="multipart/form-data" style="float:right; border:1px solid #CCC; padding:5px;"><input type="hidden" name="ec_admin_form_action" value="import-option-item-quantities" /><input type="hidden" name="product_id" id="product_id" value="' . esc_attr( (int) $_POST['product_id'] ) . '" />';
	wp_nonce_field( 'wp-easycart-variant-import-' . $import_product_id, 'wp_easycart_variant_import_nonce', false );
	echo '<input type="file" placeholder="' . esc_attr__( 'Choose Quantity File', 'wp-easycart' ) . '" name="import_file" /><input type="submit" value="' . esc_attr__( 'Import Quantities', 'wp-easycart' ) . '"' . wp_easycart_escape_html( apply_filters( 'wp_easycart_admin_lock_icon', ' onclick="return show_pro_required();"' ) ) . ' />' . wp_easycart_escape_html( apply_filters( 'wp_easycart_admin_lock_icon', ' <span class="dashicons dashicons-lock" style="float:right; color:#FC0; margin-top:8px;"></span>' ) ) . '</form></h3>';
	if ( count( $optionitems1 ) ) {
		echo '<select name="add_new_optionitem_quantity_1" id="add_new_optionitem_quantity_1" class="select2-basic">';
		echo '<option value="0">' . esc_attr__( 'No Selection', 'wp-easycart' ) . '</option>';
		foreach ( $optionitems1 as $optionitem ) {
			echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
		}
		echo '</select>';
	}

	if ( count( $optionitems2 ) ) {
		echo '<select name="add_new_optionitem_quantity_2" id="add_new_optionitem_quantity_2" class="select2-basic">';
		echo '<option value="0">' . esc_attr__( 'No Selection', 'wp-easycart' ) . '</option>';
		foreach ( $optionitems2 as $optionitem ) {
			echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
		}
		echo '</select>';
	}

	if ( count( $optionitems3 ) ) {
		echo '<select name="add_new_optionitem_quantity_3" id="add_new_optionitem_quantity_3" class="select2-basic">';
		echo '<option value="0">' . esc_attr__( 'No Selection', 'wp-easycart' ) . '</option>';
		foreach ( $optionitems3 as $optionitem ) {
			echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
		}
		echo '</select>';
	}

	if ( count( $optionitems4 ) ) {
		echo '<select name="add_new_optionitem_quantity_4" id="add_new_optionitem_quantity_4" class="select2-basic">';
		echo '<option value="0">' . esc_attr__( 'No Selection', 'wp-easycart' ) . '</option>';
		foreach ( $optionitems4 as $optionitem ) {
			echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
		}
		echo '</select>';
	}

	if ( count( $optionitems5 ) ) {
		echo '<select name="add_new_optionitem_quantity_5" id="add_new_optionitem_quantity_5" class="select2-basic">';
		echo '<option value="0">' . esc_attr__( 'No Selection', 'wp-easycart' ) . '</option>';
		foreach ( $optionitems5 as $optionitem ) {
			echo '<option value="' . esc_attr( $optionitem->optionitem_id ) . '">' . esc_attr( $optionitem->optionitem_name ) . '</option>';
		}
		echo '</select>';
	}
	$add_new_click_action = apply_filters( 'wp_easycart_admin_optionitem_quantity_add_click', 'show_pro_required' );
	$update_click_action = apply_filters( 'wp_easycart_admin_optionitem_quantity_update_click', 'show_pro_required' );
	$delete_click_action = apply_filters( 'wp_easycart_admin_optionitem_quantity_delete_click', 'show_pro_required' );
	echo '<input type="number" value="" placeholder="' . esc_attr__( 'Quantity', 'wp-easycart' ) . '" name="add_new_optionitem_quantity" id="add_new_optionitem_quantity" />';
	echo '<input type="button" value="' . esc_attr__( 'Add New', 'wp-easycart' ) . '" onclick="return ' . esc_attr( $add_new_click_action ) . '();" />' . wp_easycart_escape_html(apply_filters('wp_easycart_admin_lock_icon', ' <span class="dashicons dashicons-lock" style="float:left; width:25px !important; color:#FC0; margin-top:15px;"></span>'));
	echo '</div>';
	echo '<div class="ec_admin_optionitem_quantity_header"><span>' . esc_attr__( 'Options', 'wp-easycart' ) . '</span><span>' . esc_attr__( 'Quantity', 'wp-easycart' ) . '</span><span></span></div>';
	echo '<div id="ec_admin_product_details_optionitem_quantities_holder">';
	if ( count( $option_item_quantities ) ) {
		for ( $i = 0; $i < count( $option_item_quantities ); $i++ ) {
			echo '<div id="ec_admin_product_details_optionitem_quantity_row_' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '" class="ec_admin_opionitem_quantity_row"><label>';
			echo esc_attr( $option_item_quantities[ $i ]->optionitem_name_1 );
			if ( $option_item_quantities[ $i ]->optionitem_id_2 )
				echo ', ' . esc_attr( $option_item_quantities[ $i ]->optionitem_name_2 );
			if ( $option_item_quantities[ $i ]->optionitem_id_3 )
				echo ', ' . esc_attr( $option_item_quantities[ $i ]->optionitem_name_3 );
			if ( $option_item_quantities[ $i ]->optionitem_id_4 )
				echo ', ' . esc_attr( $option_item_quantities[ $i ]->optionitem_name_4 );
			if ( $option_item_quantities[ $i ]->optionitem_id_5 )
				echo ', ' . esc_attr( $option_item_quantities[ $i ]->optionitem_name_5 );

			echo '</label><input type="number" name="optionitem_quantity_' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '" id="optionitem_quantity_' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '" value="' . esc_attr( $option_item_quantities[ $i ]->quantity ) . '" onchange="return ' . esc_attr( $update_click_action ) . '( \'' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '\' )" /><span><a href="#" onclick="return ' . esc_attr( $delete_click_action ). '( \'' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '\' )" title="' . esc_attr__( 'Delete', 'wp-easycart' ) . '"><div class="dashicons-before dashicons-trash"></div></a> <a href="#" onclick="return ' . esc_attr( $update_click_action ) . '( \'' . esc_attr( $option_item_quantities[ $i ]->optionitemquantity_id ) . '\' )"><div class="dashicons-before dashicons-yes" title="' . esc_attr__( 'Save', 'wp-easycart' ) . '"></div></a>';
			echo '</div>';
		}
	} else {
		echo '<div id="ec_admin_no_optionitem_quantities">' . esc_attr__( 'No Variations Set Up', 'wp-easycart' ) . '</div>';
	}
	echo '</div>';
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_product_details_insert_manufacturer', 'ec_admin_ajax_product_details_insert_manufacturer' );
function ec_admin_ajax_product_details_insert_manufacturer() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-manufacturer-details' ) ) {
		return false;
	}

	global $wpdb;
	$result = wp_easycart_admin_manufacturers()->insert_manufacturer();
	$manufacturer_id = $result['manufacturer_id'];
	$manufacturer_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_manufacturer WHERE manufacturer_id = %d', $manufacturer_id ) );
	echo json_encode( $manufacturer_row );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_validate_model_number', 'ec_admin_ajax_validate_model_number' );
function ec_admin_ajax_validate_model_number() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	/* '1' fine, '-1' another product uses it, '0' empty or characters a SKU can't hold ( 6.0.4: one rule with the save ). */
	$problem = wp_easycart_admin_products()->model_number_problem();
	if ( '' === $problem ) {
		echo '1';
	} else if ( 'duplicate' === $problem ) {
		echo '-1';
	} else {
		echo '0';
	}
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_import_products', 'ec_admin_ajax_import_products' );
function ec_admin_ajax_import_products() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-start-import' ) ) {
		return false;
	}

	$import_results = wp_easycart_admin_products()->run_importer();
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_new_quick_product', 'ec_admin_ajax_save_new_quick_product' );
function ec_admin_ajax_save_new_quick_product() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-quick-edit' ) ) {
		return false;
	}

	$result = wp_easycart_admin_products()->save_new_quick_product();
	echo json_encode( $result );
	die();
}


add_action( 'wp_ajax_ec_admin_ajax_save_product_advanced_option_order', 'ec_admin_ajax_save_product_advanced_option_order' );
function ec_admin_ajax_save_product_advanced_option_order() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_product_advanced_option_order();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_logic', 'ec_admin_ajax_save_product_details_logic' );
function ec_admin_ajax_save_product_details_logic() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( '' );
	wp_easycart_admin_products()->save_logic();
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_get_product_quick_edit', 'ec_admin_ajax_get_product_quick_edit' );
function ec_admin_ajax_get_product_quick_edit() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) && ! current_user_can( 'wpec_manager' ) ) {
		echo json_encode( array( 'error' => 'permission' ) );
		die();
	}
	$product = wp_easycart_admin_products()->get_quick_product( (int) $_POST['product_id'] );
	if ( ! $product ) {
		echo json_encode( array( 'error' => 'not-found' ) );
		die();
	}
	$product->title = htmlspecialchars_decode( $product->title );
	$product->image1 = htmlspecialchars_decode( $product->image1 );
	$product->ecv2 = ec_admin_ecv2_quick_edit_summary( $product );
	echo json_encode( $product );
	die();
}

/**
 * Resolve a manufacturer for the product slideout. An id wins; otherwise a
 * non-empty name is matched case-insensitively or inserted as a new brand.
 *
 * @return int manufacturer_id ( 0 = none ).
 */
function ec_admin_ecv2_resolve_manufacturer( $manufacturer_id, $name ) {
	global $wpdb;
	$manufacturer_id = (int) $manufacturer_id;
	$name = trim( (string) $name );
	if ( $manufacturer_id > 0 || '' === $name ) {
		return $manufacturer_id;
	}
	$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( name ) = LOWER( %s ) LIMIT 1', $name ) );
	if ( $existing ) {
		return $existing;
	}
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_manufacturer( `name` ) VALUES( %s )', $name ) );
	return (int) $wpdb->insert_id;
}

/**
 * Read-only summary used by the quick-edit slideout: derived product type,
 * option-set names, PRO manager nonces and the advanced-pricing snapshot.
 * Everything here is computed from the row, so the panel never shows stale copy.
 */
function ec_admin_ecv2_quick_edit_summary( $product ) {
	global $wpdb;
	$pid = (int) $product->product_id;

	// Derived type label ( mirrors the type ids used on create ).
	if ( (int) $product->is_download ) {
		$type = __( 'Downloadable', 'wp-easycart' );
	} else if ( (int) $product->is_donation ) {
		$type = __( 'Donation / invoice', 'wp-easycart' );
	} else if ( (int) $product->is_subscription_item ) {
		$type = __( 'Subscription', 'wp-easycart' );
	} else if ( (int) $product->is_giftcard ) {
		$type = __( 'Gift card', 'wp-easycart' );
	} else if ( (int) $product->is_deconetwork ) {
		$type = __( 'Deconetwork', 'wp-easycart' );
	} else if ( (int) $product->inquiry_mode ) {
		$type = __( 'Inquiry / request a quote', 'wp-easycart' );
	} else if ( (int) $product->catalog_mode ) {
		$type = __( 'Seasonal / coming soon', 'wp-easycart' );
	} else if ( isset( $product->is_restaurant_type ) && (int) $product->is_restaurant_type ) {
		$type = __( 'Restaurant item', 'wp-easycart' );
	} else if ( isset( $product->is_preorder_type ) && (int) $product->is_preorder_type ) {
		$type = __( 'Preorder for pickup', 'wp-easycart' );
	} else {
		$type = __( 'Classic retail product', 'wp-easycart' );
	}

	// Option set names in slot order.
	$option_ids = array_filter( array_map( 'intval', array( $product->option_id_1, $product->option_id_2, $product->option_id_3, $product->option_id_4, $product->option_id_5 ) ) );
	$option_sets = array();
	if ( $option_ids ) {
		$rows = $wpdb->get_results( 'SELECT option_id, option_name FROM ec_option WHERE option_id IN ( ' . implode( ',', $option_ids ) . ' )' );
		$by_id = array();
		foreach ( $rows as $r ) {
			$by_id[ (int) $r->option_id ] = $r->option_name;
		}
		foreach ( $option_ids as $oid ) {
			if ( isset( $by_id[ $oid ] ) ) {
				$option_sets[] = $by_id[ $oid ];
			}
		}
	}
	$modifier_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_option_to_product WHERE product_id = %d', $pid ) );

	$image_count = 0;
	foreach ( array( 'image1', 'image2', 'image3', 'image4', 'image5' ) as $col ) {
		if ( isset( $product->{ $col } ) && '' !== (string) $product->{ $col } ) {
			$image_count++;
		}
	}

	/*
	 * 6.0.3: the picture the store shows first, and what decides it when that is not image1 ( '' = image1, gallery, options ):
	 * the slideout then shows this picture instead of offering an image1 the store would not show.
	 */
	$picture      = '';
	$picture_from = '';
	if ( class_exists( 'wp_easycart_product_image' ) ) {
		$option_rows = ! empty( $product->use_optionitem_images ) ? wp_easycart_product_image::option_rows( $pid ) : array();
		$gallery     = wp_easycart_product_image::tokens( $product );
		$picture     = wp_easycart_product_image::main_url( $product, 'medium', $option_rows );
		if ( $option_rows ) {
			$picture_from = 'options';
		} elseif ( $gallery && 'image1' !== $gallery[0] ) {
			$picture_from = 'gallery';
		}
		if ( $gallery ) {
			$image_count = count( $gallery ); /* the gallery's entries, not the columns behind it */
		}
	}

	$manufacturer_name = ( (int) $product->manufacturer_id > 0 ) ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $product->manufacturer_id ) ) : '';

	return array(
		'type_label'        => $type,
		'manufacturer_name' => $manufacturer_name,
		'option_sets'    => $option_sets,
		'modifier_count' => $modifier_count,
		'image_count'    => $image_count,
		'picture'        => $picture,
		'picture_from'   => $picture_from,
		'nonces'         => array(
			'price'  => wp_create_nonce( 'wp-easycart-ecv2-price-edit-' . $pid ),
			'volume' => wp_create_nonce( 'wp-easycart-ecv2-volume-pricing-' . $pid ),
			'b2b'    => wp_create_nonce( 'wp-easycart-ecv2-b2b-pricing-' . $pid ),
			'image'  => wp_create_nonce( 'wp-easycart-ecv2-image-manager-' . $pid ),
		),
		'advanced'       => array(
			'product_name'                 => wp_unslash( (string) $product->title ),
			'show_custom_price_range'      => ( ! empty( $product->show_custom_price_range ) ) ? 1 : 0,
			'price_range_low'              => ( isset( $product->price_range_low ) && (float) $product->price_range_low > 0 ) ? number_format( (float) $product->price_range_low, 2, '.', '' ) : '',
			'price_range_high'             => ( isset( $product->price_range_high ) && (float) $product->price_range_high > 0 ) ? number_format( (float) $product->price_range_high, 2, '.', '' ) : '',
			'enable_price_label'           => isset( $product->enable_price_label ) ? (int) $product->enable_price_label : 0,
			'replace_price_label'          => ( ! empty( $product->replace_price_label ) ) ? 1 : 0,
			'custom_price_label'           => isset( $product->custom_price_label ) ? (string) $product->custom_price_label : '',
			'login_for_pricing'            => ( ! empty( $product->login_for_pricing ) ) ? 1 : 0,
			'login_for_pricing_label'      => isset( $product->login_for_pricing_label ) ? (string) $product->login_for_pricing_label : '',
			'login_for_pricing_user_level' => isset( $product->login_for_pricing_user_level ) ? (string) $product->login_for_pricing_user_level : '',
			'tier_count'                   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_pricetier WHERE product_id = %d', $pid ) ),
			'roleprice_count'              => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_roleprice WHERE product_id = %d', $pid ) ),
			'use_optionitem_quantity_tracking' => (int) $product->use_optionitem_quantity_tracking,
		),
	);
}

add_action( 'wp_ajax_ec_admin_ajax_ecv2_save_option_set', 'ec_admin_ajax_ecv2_save_option_set' );
/**
 * Create an option set and all of its choices in one request ( V2 Create Option Set panel ).
 *
 * POST: option_type, option_name, option_label, items ( JSON: name, sku, price, weight, icon ),
 *       preselect_first, input_price, option_required, option_error_text, meta_* .
 * Free installs may only create basic-combo / basic-swatch; modifier types need PRO ( 6.0.5: combo and swatch too, the panel's
 * Dropdown and Swatches made as add-ons ).
 */
function ec_admin_ajax_ecv2_save_option_set() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-optionset-quick-edit' ) ) {
		echo json_encode( array( 'error' => __( 'You do not have permission to do that.', 'wp-easycart' ) ) );
		die();
	}
	global $wpdb;

	$is_pro     = ( '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
	$basic      = array( 'basic-combo', 'basic-swatch' );
	$listed     = array( 'radio', 'checkbox', 'grid', 'combo', 'swatch' );
	$inputs     = array( 'text', 'textarea', 'number', 'file', 'date', 'dimensions1', 'dimensions2' );
	$type       = isset( $_POST['option_type'] ) ? sanitize_text_field( wp_unslash( $_POST['option_type'] ) ) : '';
	$name       = isset( $_POST['option_name'] ) ? sanitize_text_field( wp_unslash( $_POST['option_name'] ) ) : '';
	$label      = isset( $_POST['option_label'] ) ? wp_easycart_escape_html( wp_unslash( $_POST['option_label'] ) ) : '';
	$error_text = isset( $_POST['option_error_text'] ) ? wp_easycart_escape_html( wp_unslash( $_POST['option_error_text'] ) ) : '';

	if ( '' === $name ) {
		echo json_encode( array( 'error' => __( 'A name is required.', 'wp-easycart' ) ) );
		die();
	}
	if ( ! in_array( $type, array_merge( $basic, $listed, $inputs ), true ) ) {
		echo json_encode( array( 'error' => __( 'Unknown option type.', 'wp-easycart' ) ) );
		die();
	}
	if ( ! $is_pro && ! in_array( $type, $basic, true ) ) {
		echo json_encode( array( 'error' => wp_easycart_admin_edition::requires_text( __( 'Modifier support', 'wp-easycart' ), 'pro' ) ) );
		die();
	}
	if ( '' === $label ) {
		$label = $name;
	}

	$items = array();
	/* Only swatch types store a swatch. Same rules as the full option editor: a color ( "#rrggbb" or
	 * "#rrggbb,#rrggbb" ) on every store, an image URL with PRO. */
	$is_swatch = in_array( $type, array( 'basic-swatch', 'swatch' ), true );
	if ( isset( $_POST['items'] ) ) {
		$decoded = json_decode( wp_unslash( $_POST['items'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() above; JSON payload, every field is sanitized individually below.
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $it ) {
				if ( ! is_array( $it ) ) {
					continue;
				}
				$it_name = isset( $it['name'] ) ? sanitize_text_field( $it['name'] ) : '';
				if ( '' === $it_name ) {
					continue;
				}
				$it_icon = '';
				if ( $is_swatch && isset( $it['icon'] ) && is_string( $it['icon'] ) ) {
					if ( class_exists( 'wp_easycart_admin_option_editor_v2' ) ) {
						$it_icon = wp_easycart_admin_option_editor_v2::sanitize_icon( $it['icon'], $is_pro, 0 );
					} else if ( $is_pro ) {
						$it_icon = esc_url_raw( $it['icon'] );
					}
				}
				$items[] = array(
					'name'   => $it_name,
					'sku'    => isset( $it['sku'] ) ? sanitize_text_field( $it['sku'] ) : '',
					'price'  => wp_easycart_admin_verification()->filter_float( isset( $it['price'] ) ? sanitize_text_field( $it['price'] ) : '0' ),
					'weight' => wp_easycart_admin_verification()->filter_float( isset( $it['weight'] ) ? sanitize_text_field( $it['weight'] ) : '0' ),
					'icon'   => $it_icon,
				);
			}
		}
	}
	$takes_list = in_array( $type, array_merge( $basic, $listed ), true );
	if ( $takes_list && count( $items ) < 2 ) {
		echo json_encode( array( 'error' => __( 'Add at least two choices.', 'wp-easycart' ) ) );
		die();
	}

	// Basic option sets are always required ( a variation must be chosen ); modifiers as the merchant set.
	$required = ( in_array( $type, $basic, true ) || ! empty( $_POST['option_required'] ) ) ? 1 : 0;
	$meta = array(
		'min'         => isset( $_POST['meta_min'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_min'] ) ) : '',
		'max'         => isset( $_POST['meta_max'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_max'] ) ) : '',
		'min_length'  => isset( $_POST['meta_min_length'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_min_length'] ) ) : '',
		'max_length'  => isset( $_POST['meta_max_length'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_max_length'] ) ) : '',
		'step'        => isset( $_POST['meta_step'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_step'] ) ) : '',
		'url_var'     => '',
		'swatch_size' => 30,
	);

	$wpdb->query( $wpdb->prepare(
		'INSERT INTO ec_option( option_name, option_label, option_type, option_required, option_error_text, option_meta ) VALUES( %s, %s, %s, %d, %s, %s )',
		$name, $label, $type, $required, $error_text, maybe_serialize( $meta )
	) );
	$option_id = (int) $wpdb->insert_id;
	if ( ! $option_id ) {
		echo json_encode( array( 'error' => __( 'The option set could not be saved.', 'wp-easycart' ) ) );
		die();
	}

	/* 6.0.7: made from a product in the option builder window for that product only ( scope own ): the product owns it, so other
	   products' pickers leave it out and a change to it never reaches another product. */
	$owner = 0;
	if ( isset( $_POST['scope'], $_POST['product_id'] ) && 'own' === $_POST['scope'] && (int) $_POST['product_id'] > 0 && class_exists( 'wp_easycart_product_writer' ) && wp_easycart_product_writer::ready() ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', (int) $_POST['product_id'] ) ) ) {
			$owner = (int) $_POST['product_id'];
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_option SET owner_product_id = %d WHERE option_id = %d', $owner, $option_id ) );
		}
	}
	/* 6.0.7: the window's "Name in the cart and on orders" ( empty: worked out from the label, as the option set page saves it ). */
	if ( isset( $_POST['cart_label'] ) && class_exists( 'wp_easycart_option_names' ) && wp_easycart_option_names::ready() ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE ec_option SET option_cart_label = %s WHERE option_id = %d', trim( wp_easycart_escape_html( wp_unslash( $_POST['cart_label'] ) ) ), $option_id ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_easycart_escape_html(), as ecv2_option_save_set() saves it.
	}

	if ( $takes_list ) {
		$preselect = ( $is_pro && ! empty( $_POST['preselect_first'] ) );
		foreach ( $items as $i => $it ) {
			$wpdb->query( $wpdb->prepare(
				'INSERT INTO ec_optionitem( option_id, optionitem_order, optionitem_name, optionitem_model_number, optionitem_price, optionitem_weight, optionitem_icon, optionitem_initially_selected ) VALUES( %d, %d, %s, %s, %s, %s, %s, %d )',
				$option_id, $i + 1, $it['name'], $it['sku'], $it['price'], $it['weight'], $it['icon'], ( $preselect && 0 === $i ) ? 1 : 0
			) );
			do_action( 'wp_easycart_optionitem_created', (int) $wpdb->insert_id, $option_id );
		}
	} else {
		// Input types carry exactly one hidden item that holds the ( optional ) price.
		$hidden_names = array( 'file' => 'File Field', 'text' => 'Text Box Input', 'number' => 'Number Box Input', 'textarea' => 'Text Area Input', 'date' => 'Date Field', 'dimensions1' => 'DimensionType1', 'dimensions2' => 'DimensionType2' );
		$price_typed = isset( $_POST['input_price'] ) ? sanitize_text_field( wp_unslash( $_POST['input_price'] ) ) : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() above.
		/* 6.0.5: a size has no price of its own ( its area scales the product price ), and a negative price keeps its minus sign, as the editor saves it. */
		$price = ( 'dimensions1' === $type || 'dimensions2' === $type ) ? '0' : ( class_exists( 'wp_easycart_admin_option_editor_v2' ) ? wp_easycart_admin_option_editor_v2::adjustment( $price_typed, true ) : wp_easycart_admin_verification()->filter_float( $price_typed ) );
		if ( '' === (string) $price ) {
			$price = '0';
		}
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO ec_optionitem( option_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_price_override, optionitem_weight, optionitem_weight_onetime, optionitem_weight_override, optionitem_order, optionitem_icon, optionitem_initial_value ) VALUES( %d, %s, %s, '0.00', '-1', '0.00', '0.00', '-1.00', 1, '', '' )",
			$option_id, isset( $hidden_names[ $type ] ) ? $hidden_names[ $type ] : $name, $price
		) );
	}

	do_action( 'wp_easycart_optionset_created', $option_id );
	wp_cache_flush();

	echo json_encode( array(
		'option_id'   => $option_id,
		'option_name' => $name,
		'option_type' => $type,
		'item_count'  => $takes_list ? count( $items ) : 0,
		'owner'       => $owner, /* 6.0.7: the product it belongs to ( 0: the store's, for every product ) */
		/* The panel sends the merchant here after "Create option set" on the Option Sets screens. */
		'edit_url'    => class_exists( 'wp_easycart_admin_option_table' ) ? wp_easycart_admin_option_table::editor_url( $option_id ) : admin_url( 'admin.php?page=wp-easycart-products&subpage=option&ec_admin_form_action=edit&option_id=' . $option_id ),
	) );
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_ecv2_product_search', 'ec_admin_ajax_ecv2_product_search' );
/**
 * Paged product search for pickers ( order line items, etc. ). Read-only.
 * POST: q ( term ), page ( 1-based ). Returns { results:[{id,text,title,sku,price}], more }.
 */
function ec_admin_ajax_ecv2_product_search() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) && ! current_user_can( 'wpec_products' ) && ! current_user_can( 'wpec_manager' ) ) {
		echo json_encode( array( 'results' => array(), 'more' => false ) );
		die();
	}
	global $wpdb;
	$q        = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
	$page     = isset( $_POST['page'] ) ? max( 1, (int) $_POST['page'] ) : 1;
	$per_page = 25;
	$offset   = ( $page - 1 ) * $per_page;
	$exclude  = isset( $_POST['exclude'] ) ? (int) $_POST['exclude'] : 0;
	$where    = ' WHERE 1=1' . wp_easycart_product_draft_sql( 'ec_product' ); /* 6.0.4: never an unsaved new-product draft */
	$args     = array();
	if ( '' !== $q ) {
		$like   = '%' . $wpdb->esc_like( $q ) . '%';
		$where .= ' AND ( title LIKE %s OR model_number LIKE %s )';
		$args   = array( $like, $like );
	}
	if ( $exclude > 0 ) {
		$where .= ' AND product_id != %d';
		$args[] = $exclude;
	}
	$sql  = 'SELECT product_id, title, model_number, price, activate_in_store FROM ec_product' . $where . ' ORDER BY title ASC LIMIT %d OFFSET %d';
	$args[] = $per_page + 1;
	$args[] = $offset;
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
	$more = ( count( $rows ) > $per_page );
	if ( $more ) {
		array_pop( $rows );
	}
	$results = array();
	foreach ( $rows as $r ) {
		$results[] = array(
			'id'    => (int) $r->product_id,
			'text'  => wp_unslash( $r->title ) . ( '' !== $r->model_number ? ' (' . $r->model_number . ')' : '' ),
			'title' => wp_unslash( $r->title ),
			'sku'   => (string) $r->model_number,
			'price' => $GLOBALS['currency']->get_currency_display( (float) $r->price ),
			'inactive' => ( '0' === (string) $r->activate_in_store ) ? 1 : 0,
		);
	}
	echo json_encode( array( 'results' => $results, 'more' => $more ) );
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_ecv2_option_items', 'ec_admin_ajax_ecv2_option_items' );
/** Choices of one option set, for the free Options tab preview. Read-only. */
function ec_admin_ajax_ecv2_option_items() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) && ! current_user_can( 'wpec_manager' ) ) {
		echo json_encode( array( 'error' => 'permission' ) );
		die();
	}
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_name, optionitem_price FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $_POST['option_id'] ) );
	$items = array();
	foreach ( $rows as $r ) {
		$items[] = array( 'name' => $r->optionitem_name, 'price_display' => ( (float) $r->optionitem_price > 0 ) ? $GLOBALS['currency']->get_currency_display( (float) $r->optionitem_price ) : '' );
	}
	echo json_encode( array( 'items' => $items ) );
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_ecv2_product_row', 'ec_admin_ajax_ecv2_product_row' );
/**
 * Re-render one product list row after a quick edit so the list reflects the save exactly.
 */
function ec_admin_ajax_ecv2_product_row() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-quick-edit' ) ) {
		die();
	}
	if ( ! class_exists( 'wp_easycart_admin_product_table' ) ) {
		die();
	}
	$table = new wp_easycart_admin_product_table();
	$table->setup();
	echo $table->get_row_html( (int) $_POST['product_id'] ); // Rendered admin markup, escaped by the table renderers.
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_product_quick_update', 'ec_admin_ajax_product_quick_update' );
function ec_admin_ajax_product_quick_update() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-quick-edit' ) ) {
		return false;
	}

	$wpec_hold = ecv2_product_save_hold( 'quick' ); /* 6.0.2: locked fields keep their stored value */
	$update = wp_easycart_admin_products()->product_quick_update();
	ecv2_product_save_done( $wpec_hold );
	if ( 'model-number-error' === $update ) {
		echo json_encode( array( 'product_id' => (int) $_POST['product_id'], 'error' => 'model-number-error' ) );
		die();
	}
	$product = wp_easycart_admin_products()->get_quick_product( (int) $_POST['product_id'] );
	$product->title = htmlspecialchars_decode( $product->title );
	$product->image1 = htmlspecialchars_decode( $product->image1 );
	$product->unit_price_formatted = $GLOBALS['currency']->get_currency_display( $product->price );
	echo json_encode( $product );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_is_optionitem_images', 'ec_admin_ajax_save_product_details_is_optionitem_images' );
function ec_admin_ajax_save_product_details_is_optionitem_images() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	global $wpdb;
	$wpec_hold = ecv2_product_save_hold( 'images' );
	$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_images = 0 WHERE product_id = %d', $_POST['product_id'] ) );
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', (int) $_POST['product_id'] ) );
	if ( $product ) {
		ec_db::product_cache_changed();
	}
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_details_is_advanced_options', 'ec_admin_ajax_save_product_details_is_advanced_options' );
function ec_admin_ajax_save_product_details_is_advanced_options() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-product-details' ) ) {
		return false;
	}

	global $wpdb;
	$wpec_hold = ecv2_product_save_hold( '' );
	$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_advanced_optionset = 0 WHERE product_id = %d', (int) $_POST['product_id'] ) );
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', (int) $_POST['product_id'] ) );
	if ( $product ) {
		ec_db::product_cache_changed();
	}
	ecv2_product_save_done( $wpec_hold );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_save_product_settings_v2', 'ec_admin_ajax_save_product_settings_v2' );
function ec_admin_ajax_save_product_settings_v2() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-settings-products' ) ) {
		return false;
	}

	wp_easycart_admin_products()->save_product_settings_v2();
	die();
}

/* 6.0.1: 15-minute undo for a deleted product ( wp_easycart_admin_undo ). */
add_filter( 'wp_easycart_admin_undo_restore_product', array( 'wp_easycart_admin_products', 'restore_products' ), 10, 2 );

/*
 * 6.0.4: the product editor's choices for each person ( user meta wp_easycart_product_editor ): the view ( page = every
 * section on one page, focus = one section at a time ), the sections folded in the page view, whether the EasyCart menu
 * is folded to icons on the editor screen, and whether the view switch's tip was dismissed.
 */
if ( ! function_exists( 'wp_easycart_admin_product_editor_prefs' ) ) {
	/**
	 * The product editor's choices for one person, with the defaults filled in.
	 *
	 * @since 6.0.4
	 * @param int $user_id User id ( 0 = the current user ).
	 * @return array view ( page | focus ), collapsed ( section key => bool, only keys the person changed ), menu ( mini | full ), tip ( bool ).
	 */
	function wp_easycart_admin_product_editor_prefs( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$saved   = $user_id ? get_user_meta( $user_id, 'wp_easycart_product_editor', true ) : array();
		$saved   = is_array( $saved ) ? $saved : array();
		$prefs   = array(
			'view'      => ( isset( $saved['view'] ) && 'focus' === $saved['view'] ) ? 'focus' : 'page',
			'collapsed' => array(),
			'menu'      => ( isset( $saved['menu'] ) && 'full' === $saved['menu'] ) ? 'full' : 'mini',
			'tip'       => ! empty( $saved['tip'] ),
		);
		if ( isset( $saved['collapsed'] ) && is_array( $saved['collapsed'] ) ) {
			foreach ( $saved['collapsed'] as $key => $on ) {
				$key = sanitize_key( $key );
				if ( '' !== $key ) {
					$prefs['collapsed'][ $key ] = (bool) $on;
				}
			}
		}
		/**
		 * The product editor's choices for one person ( 6.0.4 ).
		 *
		 * @since 6.0.4
		 * @param array $prefs   view, collapsed, menu, tip.
		 * @param int   $user_id The person.
		 */
		return apply_filters( 'wp_easycart_admin_product_editor_prefs', $prefs, $user_id );
	}
}

if ( ! function_exists( 'wp_easycart_admin_is_product_editor_screen' ) ) {
	/**
	 * Whether this request draws the product editor ( an existing product, the edit screen ).
	 *
	 * @since 6.0.4
	 * @return bool
	 */
	function wp_easycart_admin_is_product_editor_screen() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads which screen is drawn, changes nothing.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : 'products';
		$action  = isset( $_GET['ec_admin_form_action'] ) ? sanitize_key( wp_unslash( $_GET['ec_admin_form_action'] ) ) : '';
		$id      = isset( $_GET['product_id'] ) ? (int) $_GET['product_id'] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return is_admin() && 'wp-easycart-products' === $page && 'products' === $subpage && 'edit' === $action && $id > 0;
	}
}

/* The EasyCart menu folds to icons on the product editor screen unless the person opened it there ( D2 of the 6.0.4 editor plan ). */
add_filter( 'wp_easycart_admin_frame_fold', 'wp_easycart_admin_product_editor_frame_fold' );
if ( ! function_exists( 'wp_easycart_admin_product_editor_frame_fold' ) ) {
	/**
	 * The admin frame's foldable menu on the product editor screen.
	 *
	 * @since 6.0.4
	 * @param array|false $fold From other screens ( false = this screen does not fold the menu ).
	 * @return array|false folded ( bool ), action ( AJAX action the fold button posts menu = mini | full to ), nonce.
	 */
	function wp_easycart_admin_product_editor_frame_fold( $fold ) {
		if ( ! wp_easycart_admin_is_product_editor_screen() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) ) {
			return $fold;
		}
		$prefs = wp_easycart_admin_product_editor_prefs();
		return array(
			'folded' => 'mini' === $prefs['menu'],
			'action' => 'ecv2_product_editor_prefs',
			'nonce'  => wp_create_nonce( 'wp-easycart-ecv2-product-editor' ),
		);
	}
}

if ( ! function_exists( 'ecv2_product_editor_guard' ) ) {
	/**
	 * Guard for the product editor's own AJAX ( 6.0.4 ): someone who edits products, and the editor's nonce.
	 *
	 * @since 6.0.4
	 */
	function ecv2_product_editor_guard() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wp-easycart-ecv2-product-editor' ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'wp-easycart' ) ) );
		}
	}
}

add_action( 'wp_ajax_ecv2_product_editor_prefs', 'ecv2_product_editor_prefs' );
if ( ! function_exists( 'ecv2_product_editor_prefs' ) ) {
	/**
	 * Remember one of the product editor's choices for the current person: view ( page | focus ), menu ( mini | full ),
	 * tip ( seen ), or a section folded or opened in the page view ( section + collapsed 1 | 0 ).
	 *
	 * @since 6.0.4
	 */
	function ecv2_product_editor_prefs() {
		ecv2_product_editor_guard();
		$user_id = get_current_user_id();
		$saved   = get_user_meta( $user_id, 'wp_easycart_product_editor', true );
		$saved   = is_array( $saved ) ? $saved : array();
		if ( isset( $_POST['view'] ) ) {
			$view = sanitize_key( wp_unslash( $_POST['view'] ) );
			if ( in_array( $view, array( 'page', 'focus' ), true ) ) {
				$saved['view'] = $view;
			}
		}
		if ( isset( $_POST['menu'] ) ) {
			$menu = sanitize_key( wp_unslash( $_POST['menu'] ) );
			if ( in_array( $menu, array( 'mini', 'full' ), true ) ) {
				$saved['menu'] = $menu;
			}
		}
		if ( isset( $_POST['tip'] ) ) {
			$saved['tip'] = 1;
		}
		if ( isset( $_POST['collapsed'] ) && ( isset( $_POST['section'] ) || isset( $_POST['sections'] ) ) ) {
			/* One section, or several at once ( Fold all / Open all ). */
			$sections = isset( $_POST['sections'] ) ? (array) wp_unslash( $_POST['sections'] ) : array( wp_unslash( $_POST['section'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each key goes through sanitize_key() below.
			$folded   = '1' === sanitize_text_field( wp_unslash( $_POST['collapsed'] ) ) ? 1 : 0;
			$collapsed = ( isset( $saved['collapsed'] ) && is_array( $saved['collapsed'] ) ) ? $saved['collapsed'] : array();
			foreach ( array_slice( $sections, 0, 40 ) as $section ) {
				$section = sanitize_key( is_scalar( $section ) ? (string) $section : '' );
				if ( '' !== $section && strlen( $section ) <= 40 ) {
					unset( $collapsed[ $section ] ); /* the newest choice goes last, so the 40 kept are the latest */
					$collapsed[ $section ] = $folded;
				}
			}
			$saved['collapsed'] = array_slice( $collapsed, -40, 40, true );
		}
		update_user_meta( $user_id, 'wp_easycart_product_editor', $saved );
		wp_send_json_success( wp_easycart_admin_product_editor_prefs( $user_id ) );
	}
}
