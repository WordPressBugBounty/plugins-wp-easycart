<?php
/**
 * WP EasyCart — create and update products from code ( importers and catalog extensions ) ( 6.0.2 ).
 *
 * The static class wp_easycart_product_writer writes products the way the admin and the importers do: the ec_product row, its
 * WordPress page ( through wp_easycart_post_sync ), option sets that belong to the product, its variant rows, images
 * copied into the media library and categories. Built for the catalog sync of fulfillment partners ( WP EasyCart Premium's
 * wp_easycart_premium_catalog_writer ) and usable by any importer.
 *
 * Product-owned option sets: ec_option.owner_product_id is the product a set belongs to ( 0 = a shared set from the option
 * set library ). Owned sets are left out of every shared option set list and picker ( shared_sets_sql() ), are deleted
 * with their product and cloned when the product is duplicated.
 *
 * Option item keys: save_options() matches an incoming item to a stored one by its key, then by name. The key is kept
 * in the item's own row, ec_optionitem.optionitem_initial_value. That column only means something for modifier ( advanced )
 * types ( a grid's starting quantity, a text input's default, conditional logic ); for the Dropdown and Swatch variation
 * types save_options() writes, the storefront never reads it, and the option set editor keeps it as it is. Keys longer
 * than 255 characters are stored as 'md5:' + their md5.
 *
 * @package WP_EasyCart
 * @since   6.0.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_writer' ) ) :

	/**
	 * Products from code.
	 */
	class wp_easycart_product_writer {

		/**
		 * Products wpeasycart_product_updated already went out for in this request.
		 *
		 * @var array
		 */
		private static $updated = array();

		/**
		 * The columns of ec_product.
		 *
		 * @var array|null
		 */
		private static $columns = null;

		/**
		 * A full cache flush is owed at the end of the request ( an external object cache holds product lists ).
		 *
		 * @var bool
		 */
		private static $flush_owed = false;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wpeasycart_product_updated', array( __CLASS__, 'note_updated' ), 1, 1 );
			add_action( 'wpeasycart_product_deleted', array( __CLASS__, 'delete_owned_sets' ), 10, 1 );
			add_action( 'wpeasycart_product_duplicated', array( __CLASS__, 'clone_owned_sets' ), 5, 2 );
		}

		/**
		 * The 6.0.2 product columns exist ( fulfillment_provider, ec_option.owner_product_id; EC_UPGRADE_DB 117 ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= 117;
		}

		/**
		 * SQL to add to a WHERE that lists shared option sets: leaves out the sets that belong to one product. With a
		 * product id, that product's own sets are listed too ( its own editor ).
		 *
		 * @param string $alias      Table alias ( '' = ec_option ).
		 * @param int    $product_id Product whose own sets stay in.
		 * @return string ' AND ( ... )', or '' before the database update.
		 */
		public static function shared_sets_sql( $alias = '', $product_id = 0 ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return '';
			}
			$column = ( '' !== $alias ? preg_replace( '/[^A-Za-z0-9_]/', '', $alias ) : 'ec_option' ) . '.owner_product_id';
			if ( (int) $product_id > 0 ) {
				return $wpdb->prepare( ' AND ( ' . $column . ' = 0 OR ' . $column . ' = %d )', (int) $product_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $column is a sanitized alias plus a literal column name.
			}
			return ' AND ' . $column . ' = 0';
		}

		// ---- Events and caches ----.

		/**
		 * Tell listeners a product changed ( wpeasycart_product_updated ), once per product per request.
		 *
		 * @param int         $product_id   Product.
		 * @param string|null $model_number Its SKU ( read when not given ).
		 * @return bool Fired now.
		 */
		public static function updated( $product_id, $model_number = null ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || isset( self::$updated[ $product_id ] ) ) {
				return false;
			}
			if ( null === $model_number ) {
				$model_number = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
			}
			/* 6.0.4: a new product's draft is not a product yet; its first Save announces it as added ( wp_easycart_product_drafts ). */
			if ( class_exists( 'wp_easycart_product_drafts' ) && wp_easycart_product_drafts::is_mark( $model_number ) ) {
				return false;
			}
			do_action( 'wpeasycart_product_updated', $product_id, $model_number );
			return true;
		}

		/**
		 * 6.0.4: no wpeasycart_product_updated for this product in this request ( a draft's first Save, which announces it
		 * as added instead ).
		 *
		 * @param int $product_id Product.
		 */
		public static function hold_updated( $product_id ) {
			self::$updated[ (int) $product_id ] = true;
		}

		/**
		 * Action wpeasycart_product_updated ( priority 1 ): remember it went out, however it was fired.
		 *
		 * @param int $product_id Product.
		 */
		public static function note_updated( $product_id ) {
			self::$updated[ (int) $product_id ] = true;
		}

		/**
		 * Drop what the store cached about a product. With an external object cache the product lists are cached too,
		 * so one full flush runs at the end of the request.
		 *
		 * @param int    $product_id   Product.
		 * @param string $model_number SKU it had before ( when it changed ).
		 */
		public static function flush_cache( $product_id, $model_number = '' ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$row        = $wpdb->get_row( $wpdb->prepare( 'SELECT model_number, post_id, option_id_1, option_id_2, option_id_3, option_id_4, option_id_5 FROM ec_product WHERE product_id = %d', $product_id ) );
			$models     = array_filter( array_unique( array( (string) $model_number, $row ? (string) $row->model_number : '' ) ) );
			foreach ( $models as $model ) {
				wp_cache_delete( 'wpeasycart-product-seo-' . $model, 'wpeasycart-product-seo' );
			}
			/* Product rows are cached per viewer inside ec_db::get_product_list(): a new generation replaces them all. */
			if ( method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			if ( $row && (int) $row->post_id ) {
				if ( function_exists( 'clean_post_cache' ) ) {
					clean_post_cache( (int) $row->post_id );
				}
			}
			/* 6.0.4: the product's categories are kept under the category cache generation ( the category tree holds nothing of a
			 * product: a category's own changes forget it, wp_easycart_cache::categories_changed() ). */
			if ( method_exists( 'ec_db', 'category_cache_key' ) ) {
				wp_cache_delete( ec_db::category_cache_key( 'wpeasycart-product-categories-' . $product_id ), 'wpeasycart-categories' );
			}
			wp_cache_delete( 'wpeascyart-optionitem-images-' . $product_id, 'wpeasycart-optionitems' );
			wp_cache_delete( 'wpeasycart-get-advanced-option-sets-' . $product_id, 'wpeasycart-advanced-options-list' );
			wp_cache_delete( 'wpeasycart-menu-by-product-' . $product_id, 'wpeasycart-menu' );
			wp_cache_delete( 'wpeasycart-optionset-optionitems-all', 'wpeasycart-options' );
			if ( $row ) {
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$option_id = (int) $row->{ 'option_id_' . $slot };
					if ( $option_id ) {
						wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
						wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
						wp_cache_delete( 'wpeasycart-optionset-' . $option_id, 'wpeasycart-options' );
						wp_cache_delete( 'wpeasycart-optionitems-' . $option_id, 'wpeasycart-options' );
					}
				}
			}
			if ( class_exists( 'wp_easycart_variants' ) ) {
				wp_easycart_variants::forget( $product_id );
			}
			if ( class_exists( 'wp_easycart_product_lock' ) ) {
				wp_easycart_product_lock::forget( $product_id );
			}
			if ( ! self::$flush_owed && function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
				self::$flush_owed = true;
				add_action( 'shutdown', 'wp_cache_flush' );
			}
		}

		// ---- Products ----.

		/**
		 * The columns of ec_product.
		 *
		 * @return string[]
		 */
		public static function columns() {
			global $wpdb;
			if ( null === self::$columns ) {
				self::$columns = array();
				foreach ( (array) $wpdb->get_results( 'SHOW COLUMNS FROM ec_product' ) as $column ) {
					self::$columns[] = (string) $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MySQL's column name.
				}
			}
			return self::$columns;
		}

		/**
		 * A model number no other product uses, built from a title.
		 *
		 * @param string $title      Title.
		 * @param int    $product_id Product that may keep it.
		 * @return string
		 */
		public static function unique_model_number( $title, $product_id = 0 ) {
			global $wpdb;
			$title = function_exists( 'remove_accents' ) ? remove_accents( (string) $title ) : (string) $title;
			$base  = strtoupper( trim( preg_replace( '/[^A-Za-z0-9]+/', '-', $title ), '-' ) );
			$base  = substr( '' !== $base ? $base : 'PRODUCT', 0, 40 );
			$try   = $base;
			for ( $i = 2; $i < 1000; $i++ ) {
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d', $try, (int) $product_id ) ) ) {
					return $try;
				}
				$try = $base . '-' . $i;
			}
			return $base . '-' . wp_rand( 100000, 999999 );
		}

		/**
		 * Create or update a product.
		 *
		 * Keys ( only the keys given are written on an update ): product_id ( 0 = new ), title, model_number ( unique; made
		 * from the title when empty on a new product ), price, list_price, product_cost, description, short_description,
		 * weight, length, width, height, is_shippable, is_taxable, activate_in_store, stock_quantity, show_stock_quantity,
		 * use_optionitem_quantity_tracking, manufacturer_id, fulfillment_provider, post_slug, seo_description, and extra
		 * ( column => value, real ec_product columns only ).
		 *
		 * A new product gets its store page the way the importers make it ( wp_easycart_post_sync ) and fires
		 * wpeasycart_product_added and wpeasycart_admin_product_inserted; an update fires wpeasycart_product_updated.
		 *
		 * @param array $data Product data.
		 * @return int|WP_Error Product id.
		 */
		public static function save( $data ) {
			global $wpdb;
			$data       = (array) $data;
			$product_id = isset( $data['product_id'] ) ? (int) $data['product_id'] : 0;
			$is_new     = ( $product_id <= 0 );
			$existing   = null;
			if ( ! $is_new ) {
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( ! $existing ) {
					return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
				}
			}
			$columns = self::columns();
			$row     = array();

			$html  = function ( $value ) {
				$value = (string) $value;
				return function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( $value ) : wp_kses_post( $value );
			};
			$float = function ( $value ) {
				if ( is_int( $value ) || is_float( $value ) || is_numeric( $value ) ) {
					return (float) $value; /* 6.0.7: 0.00005 is "5.0E-5" as text, and taking out the letters made it 5 */
				}
				return (float) preg_replace( '/[^0-9.\-]/', '', (string) $value );
			};
			$flag  = function ( $value ) {
				return empty( $value ) ? 0 : 1;
			};

			if ( array_key_exists( 'title', $data ) ) {
				$row['title'] = $html( wp_strip_all_tags( (string) $data['title'] ) );
				if ( '' === trim( $row['title'] ) ) {
					return new WP_Error( 'wp_easycart_product_title', __( 'A product needs a title.', 'wp-easycart' ) );
				}
			} elseif ( $is_new ) {
				return new WP_Error( 'wp_easycart_product_title', __( 'A product needs a title.', 'wp-easycart' ) );
			}
			foreach ( array( 'description', 'short_description', 'specifications' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $key ] = $html( $data[ $key ] );
				}
			}
			foreach ( array( 'price', 'list_price', 'product_cost', 'weight', 'length', 'width', 'height' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $key ] = max( 0, $float( $data[ $key ] ) );
				}
			}
			foreach ( array( 'is_shippable', 'is_taxable', 'activate_in_store', 'show_stock_quantity', 'use_optionitem_quantity_tracking' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $key ] = $flag( $data[ $key ] );
				}
			}
			foreach ( array( 'stock_quantity', 'manufacturer_id' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $key ] = (int) $data[ $key ];
				}
			}
			if ( array_key_exists( 'seo_description', $data ) ) {
				$row['seo_description'] = sanitize_textarea_field( (string) $data['seo_description'] );
			}
			if ( array_key_exists( 'fulfillment_provider', $data ) && in_array( 'fulfillment_provider', $columns, true ) ) {
				$row['fulfillment_provider'] = substr( sanitize_key( (string) $data['fulfillment_provider'] ), 0, 40 );
			}

			/* SKU: unique; made from the title for a new product without one. */
			$old_model = $existing ? (string) $existing->model_number : '';
			if ( array_key_exists( 'model_number', $data ) && '' !== trim( (string) $data['model_number'] ) ) {
				$model = substr( preg_replace( '/[^A-Za-z0-9\-_\/.]/', '', str_replace( ' ', '-', sanitize_text_field( (string) $data['model_number'] ) ) ), 0, 255 );
				if ( '' === $model ) {
					return new WP_Error( 'wp_easycart_model_number', __( 'The SKU can only use letters, numbers, dashes, underscores, dots and slashes.', 'wp-easycart' ) );
				}
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d', $model, $product_id ) ) ) {
					/* translators: %s: SKU. */
					return new WP_Error( 'wp_easycart_model_number_taken', sprintf( __( 'Another product already uses the SKU %s.', 'wp-easycart' ), $model ) );
				}
				$row['model_number'] = $model;
			} elseif ( $is_new ) {
				$row['model_number'] = self::unique_model_number( wp_strip_all_tags( (string) $data['title'] ) );
			}

			/* Anything else, as long as it is a real column. */
			if ( ! empty( $data['extra'] ) && is_array( $data['extra'] ) ) {
				foreach ( $data['extra'] as $column => $value ) {
					$column = (string) $column;
					if ( in_array( $column, array( 'product_id', 'post_id' ), true ) || isset( $row[ $column ] ) || ! in_array( $column, $columns, true ) ) {
						continue;
					}
					$row[ $column ] = is_scalar( $value ) || null === $value ? $value : wp_json_encode( $value );
				}
			}

			$slug = array_key_exists( 'post_slug', $data ) ? sanitize_title( (string) $data['post_slug'] ) : '';

			if ( $is_new ) {
				// added_to_db_date is left to the column's default ( the database clock, as every other product insert and the
				// NOW() comparisons that read it ): current_time() is the site's clock, hours off where the two differ.
				// The picture columns start empty, never NULL ( 6.0.8: code that copies image1 into a NOT NULL column, the order
				// line, was refused for a product made without a picture ).
				$row = array_merge(
					array(
						'activate_in_store'     => 1,
						'show_on_startup'       => 1,
						'is_shippable'          => 1,
						'is_taxable'            => 1,
						'use_both_option_types' => 1,
						'image1'                => '',
						'image2'                => '',
						'image3'                => '',
						'image4'                => '',
						'image5'                => '',
					),
					$row
				);
				/* 6.0.9: the store's hover effect and frame ( Settings › Design ), unless the caller set them. */
				if ( class_exists( 'wp_easycart_product_badge' ) ) {
					$look = wp_easycart_product_badge::new_product_look();
					$row  = array_merge(
						array(
							'image_hover_type'  => $look['hover'],
							'image_effect_type' => $look['frame'],
						),
						$row
					);
				}
				$row = array_intersect_key( $row, array_flip( $columns ) );
				if ( false === $wpdb->insert( 'ec_product', $row ) || ! $wpdb->insert_id ) {
					return new WP_Error( 'wp_easycart_product_insert', __( 'The product could not be saved.', 'wp-easycart' ) );
				}
				$product_id = (int) $wpdb->insert_id;
				if ( class_exists( 'wp_easycart_product_badge' ) ) {
					wp_easycart_product_badge::look_set( $product_id );
				}
				self::make_page( $product_id, $row, $slug );
				self::flush_cache( $product_id );
				do_action( 'wpeasycart_product_added', $product_id, $row['model_number'] );
				do_action( 'wpeasycart_admin_product_inserted', $product_id, $row['model_number'] );
				return $product_id;
			}

			if ( $row ) {
				$wpdb->update( 'ec_product', $row, array( 'product_id' => $product_id ) );
			}
			if ( isset( $row['title'] ) || isset( $row['model_number'] ) || isset( $row['activate_in_store'] ) || '' !== $slug ) {
				self::update_page( $product_id, $slug );
			}
			self::flush_cache( $product_id, $old_model );
			do_action( 'wpeasycart_product_updated', $product_id, isset( $row['model_number'] ) ? $row['model_number'] : $old_model );
			return $product_id;
		}

		/**
		 * The product's store page, as the importers make it.
		 *
		 * @param int    $product_id Product.
		 * @param array  $row        Its columns.
		 * @param string $slug       Page slug ( '' = from the title ).
		 * @return int Post id.
		 */
		private static function make_page( $product_id, $row, $slug ) {
			if ( ! function_exists( 'wp_easycart_post_sync' ) ) {
				return 0;
			}
			$post = array(
				'post_content'   => '[ec_store modelnumber="' . $row['model_number'] . '"]',
				'post_status'    => ! empty( $row['activate_in_store'] ) ? 'publish' : 'private',
				'post_title'     => function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $row['title'] ) : $row['title'],
				'post_type'      => 'ec_store',
				'comment_status' => 'closed',
			);
			if ( '' !== $slug ) {
				$post['post_name'] = $slug;
			}
			$post_id = (int) wp_easycart_post_sync()->insert( 'product', $product_id, $post );
			if ( $post_id && function_exists( 'wp_set_post_tags' ) ) {
				wp_set_post_tags( $post_id, array( 'product' ), true );
			}
			return $post_id;
		}

		/**
		 * Keep the store page in step with the product's title, SKU, status and slug.
		 *
		 * @param int    $product_id Product.
		 * @param string $slug       New slug ( '' = keep ).
		 */
		private static function update_page( $product_id, $slug ) {
			global $wpdb;
			if ( ! function_exists( 'wp_easycart_post_sync' ) ) {
				return;
			}
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, post_id, title, model_number, activate_in_store FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return;
			}
			$post = array(
				'post_content' => '[ec_store modelnumber="' . $product->model_number . '"]',
				'post_status'  => (int) $product->activate_in_store ? 'publish' : 'private',
				'post_title'   => function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $product->title ) : $product->title,
			);
			if ( '' !== $slug ) {
				$post['post_name'] = $slug;
			}
			if ( (int) $product->post_id ) {
				wp_easycart_post_sync()->update( 'product', $product_id, (int) $product->post_id, $post );
			} else {
				self::make_page( $product_id, (array) $product, $slug );
			}
		}

		/**
		 * Delete a product the way the product list does: its own store page, its rows ( variations, per-option pictures,
		 * volume and role prices, option links, reviews, categories, AffiliateWP rules ) and, through wpeasycart_product_deleted,
		 * its own option sets ( 6.0.7: moved from wp_easycart_import, which calls it; the WP EasyCart API uses it too ).
		 *
		 * @param int $product_id Product.
		 * @return bool False when there is no such product.
		 */
		public static function delete( $product_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, post_id, model_number FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return false;
			}
			do_action( 'wpeasycart_product_deleting', $product_id );
			if ( (int) $product->post_id && function_exists( 'wp_easycart_post_sync' ) ) {
				wp_easycart_post_sync()->delete( 'product', $product_id, (int) $product->post_id, true ); /* 6.0.4: only the product's own page */
			}
			foreach ( array( 'ec_product', 'ec_optionitemimage', 'ec_pricetier', 'ec_roleprice', 'ec_optionitemquantity', 'ec_option_to_product', 'ec_review', 'ec_affiliate_rule_to_product', 'ec_categoryitem' ) as $table ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $table . ' WHERE product_id = %d', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table names.
			}
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups */
			}
			do_action( 'wpeasycart_product_deleted', $product_id );
			self::flush_cache( $product_id, (string) $product->model_number );
			return true;
		}

		// ---- Option sets and variants ----.

		/**
		 * How an item key is stored ( optionitem_initial_value ).
		 *
		 * @param string $key Key.
		 * @return string
		 */
		public static function stored_key( $key ) {
			$key = trim( (string) $key );
			return ( strlen( $key ) > 255 ) ? 'md5:' . md5( $key ) : $key;
		}

		/**
		 * Save the product's own option sets ( variation sets, up to five ), then rebuild its variants.
		 *
		 * Each set: name, label, type ( basic-combo | basic-swatch ), items => list of array( key, name, swatch ( URL, colour
		 * '#rrggbb' or attachment id ), price ( added to the product price ), weight ( added ), model_number ( SKU suffix ) ).
		 * A set already owned by the product is reused ( the one in the same slot, else the one with the same name ); items
		 * are matched by key, then by name, so their ids ( and the variant rows built on them ) are kept. Sets and items no
		 * longer given are deleted. The product's option_id_1..5 point at the sets, its modifiers are left as they are and
		 * use_advanced_optionset is switched off.
		 *
		 * 6.0.7: a set given as array( 'option_id' => id ) is one of the store's shared variation sets ( the product builder's "reuse one
		 * of your option sets" ): it goes in its slot as it is, its items untouched.
		 *
		 * @param int   $product_id Product.
		 * @param array $sets       Option sets, slot 1 first.
		 * @return array|WP_Error array( 'option_ids' => slot => option_id, 'items' => slot => array( key => optionitem_id ) ).
		 */
		public static function save_options( $product_id, $sets ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}

			/* Clean the sets and check the variant count before anything is written. */
			$clean  = array();
			$combos = 1;
			foreach ( array_slice( array_values( (array) $sets ), 0, 5 ) as $set ) {
				$set = (array) $set;
				if ( ! empty( $set['option_id'] ) ) {
					$shared = self::shared_variation_set( (int) $set['option_id'] );
					if ( ! $shared ) {
						return new WP_Error( 'wp_easycart_option_shared', __( 'That option set is not one of your saved variation sets.', 'wp-easycart' ) );
					}
					$clean[] = $shared;
					$combos *= max( 1, count( $shared['items'] ) );
					continue;
				}
				$name = isset( $set['name'] ) ? sanitize_text_field( (string) $set['name'] ) : '';
				if ( '' === $name ) {
					return new WP_Error( 'wp_easycart_option_name', __( 'Every option set needs a name.', 'wp-easycart' ) );
				}
				$items = array();
				$seen  = array();
				foreach ( isset( $set['items'] ) ? (array) $set['items'] : array() as $item ) {
					$item      = (array) $item;
					$item_name = isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '';
					if ( '' === $item_name ) {
						continue;
					}
					$key = ( isset( $item['key'] ) && '' !== trim( (string) $item['key'] ) ) ? (string) $item['key'] : $item_name;
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = true;
					$items[]      = array(
						'key'          => $key,
						'stored_key'   => self::stored_key( $key ),
						'name'         => $item_name,
						'swatch'       => array_key_exists( 'swatch', $item ) ? (string) $item['swatch'] : null, /* null: keep the stored one */
						'price'        => isset( $item['price'] ) ? (float) $item['price'] : 0,
						'weight'       => isset( $item['weight'] ) ? (float) $item['weight'] : 0,
						'model_number' => isset( $item['model_number'] ) ? preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $item['model_number'] ) : '',
					);
				}
				if ( empty( $items ) ) {
					/* translators: %s: option set name. */
					return new WP_Error( 'wp_easycart_option_items', sprintf( __( 'The option set %s has no choices.', 'wp-easycart' ), $name ) );
				}
				$type    = ( isset( $set['type'] ) && 'basic-swatch' === $set['type'] ) ? 'basic-swatch' : 'basic-combo';
				$clean[] = array(
					'name'  => $name,
					'label' => ( isset( $set['label'] ) && '' !== trim( (string) $set['label'] ) ) ? sanitize_text_field( (string) $set['label'] ) : $name,
					'type'  => $type,
					'items' => $items,
				);
				$combos *= count( $items );
			}
			if ( class_exists( 'wp_easycart_variants' ) && $clean && $combos > wp_easycart_variants::limit() ) {
				return new WP_Error(
					'wp_easycart_variant_limit',
					/* translators: 1: variations the option sets would create, 2: the limit. */
					sprintf( __( 'These option sets would create %1$s variations, more than the %2$s this store allows. Remove an option set or reduce the items in one of them.', 'wp-easycart' ), $combos, wp_easycart_variants::limit() )
				);
			}

			// The product's own variation sets, and the ones in its slots now. Its own modifiers ( what customers type in, add-ons:
			// 6.0.7 ) are no slot's and stay.
			$owned = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name FROM ec_option WHERE owner_product_id = %d AND option_type IN ( 'basic-combo', 'basic-swatch' ) ORDER BY option_id ASC", $product_id ) ) as $option ) {
				$owned[ (int) $option->option_id ] = (string) $option->option_name;
			}
			$used       = array();
			$option_ids = array(
				1 => 0,
				2 => 0,
				3 => 0,
				4 => 0,
				5 => 0,
			);
			$item_map   = array();
			foreach ( $clean as $index => $set ) {
				$slot = $index + 1;
				if ( ! empty( $set['shared'] ) ) {
					$option_ids[ $slot ] = (int) $set['shared'];
					$item_map[ $slot ]   = $set['items'];
					continue;
				}
				$option_id = 0;
				// The owned set with this name ( so reordered sets keep their items ), else the owned set in this slot ( a
				// renamed set ), else a new one.
				foreach ( $owned as $owned_id => $owned_name ) {
					if ( ! isset( $used[ $owned_id ] ) && 0 === strcasecmp( $owned_name, $set['name'] ) ) {
						$option_id = $owned_id;
						break;
					}
				}
				$in_slot = (int) $product->{ 'option_id_' . $slot };
				if ( ! $option_id && $in_slot && isset( $owned[ $in_slot ] ) && ! isset( $used[ $in_slot ] ) ) {
					$named_later = false;
					foreach ( $clean as $later ) {
						if ( 0 === strcasecmp( $owned[ $in_slot ], $later['name'] ) ) {
							$named_later = true; /* another incoming set is that one, by name */
							break;
						}
					}
					if ( ! $named_later ) {
						$option_id = $in_slot;
					}
				}
				$columns = array(
					'option_name'      => substr( $set['name'], 0, 128 ),
					'option_label'     => $set['label'],
					'option_type'      => $set['type'],
					'option_required'  => 1,
					'owner_product_id' => $product_id,
				);
				if ( $option_id ) {
					$wpdb->update( 'ec_option', $columns, array( 'option_id' => $option_id ) );
				} else {
					$wpdb->insert( 'ec_option', $columns );
					$option_id = (int) $wpdb->insert_id;
					if ( ! $option_id ) {
						return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
					}
				}
				$used[ $option_id ]  = true;
				$option_ids[ $slot ] = $option_id;
				$item_map[ $slot ]   = self::save_items( $product_id, $option_id, $set['items'] );
			}

			/* Owned sets no longer in a slot go, with their items. */
			$gone = array_diff( array_keys( $owned ), array_keys( $used ) );
			if ( $gone ) {
				self::delete_sets( $gone );
			}

			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET option_id_1 = %d, option_id_2 = %d, option_id_3 = %d, option_id_4 = %d, option_id_5 = %d, use_advanced_optionset = 0 WHERE product_id = %d', $option_ids[1], $option_ids[2], $option_ids[3], $option_ids[4], $option_ids[5], $product_id ) );
			if ( class_exists( 'wp_easycart_variants' ) ) {
				/* New combinations start with no stock ( save_variants() writes what the partner reports ). */
				$rebuilt = wp_easycart_variants::rebuild( $product_id, $option_ids, array( 'inherit_stock' => false ) );
				if ( is_wp_error( $rebuilt ) ) {
					return $rebuilt;
				}
			}
			foreach ( $option_ids as $option_id ) {
				if ( $option_id && isset( $used[ $option_id ] ) ) { /* a shared set was not changed */
					do_action( 'wp_easycart_optionset_updated', $option_id );
				}
			}
			self::flush_cache( $product_id );
			return array(
				'option_ids' => $option_ids,
				'items'      => $item_map,
			);
		}

		/**
		 * One of the store's shared variation sets ( owner_product_id 0, basic-combo or basic-swatch ) with its items.
		 *
		 * @since 6.0.7
		 * @param int $option_id Option set.
		 * @return array|null array( 'shared' => id, 'name', 'items' => array( item key => optionitem_id ) ), null when it is not one.
		 */
		public static function shared_variation_set( $option_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_id, option_name FROM ec_option WHERE option_id = %d AND owner_product_id = 0 AND option_type IN ( 'basic-combo', 'basic-swatch' )", (int) $option_id ) );
			if ( ! $row ) {
				return null;
			}
			$items = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_initial_value FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $option_id ) ) as $item ) {
				$key           = '' !== (string) $item->optionitem_initial_value ? (string) $item->optionitem_initial_value : (string) $item->optionitem_name;
				$items[ $key ] = (int) $item->optionitem_id;
			}
			if ( ! $items ) {
				return null;
			}
			return array(
				'shared' => (int) $row->option_id,
				'name'   => (string) $row->option_name,
				'items'  => $items,
			);
		}

		/**
		 * Link one of the store's shared modifiers ( choices that change the price, such as gift wrap ) to a product, after its other
		 * modifiers ( 6.0.7, the product builder; Pro ). A modifier already linked is left as it is, unless `$again` asks for another
		 * copy ( 6.0.8: the builder adds a modifier twice when the seller picks it twice; the storefront and the cart keep each copy
		 * apart by its option_to_product_id ).
		 *
		 * @since 6.0.7
		 * @param int  $product_id Product.
		 * @param int  $option_id  Modifier option set.
		 * @param bool $again      Link it again when the product already has it ( 6.0.8 ).
		 * @return true|WP_Error
		 */
		public static function attach_modifier( $product_id, $option_id, $again = false ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$option_id  = (int) $option_id;
			$row        = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) );
			if ( ! $row || in_array( (string) $row->option_type, array( 'basic-combo', 'basic-swatch' ), true ) || ( (int) $row->owner_product_id && (int) $row->owner_product_id !== $product_id ) ) {
				return new WP_Error( 'wp_easycart_option_modifier', __( 'That option set is not one of your saved modifiers.', 'wp-easycart' ) );
			}
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			if ( ! $again && $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $option_id ) ) ) {
				return true;
			}
			$order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( option_order ) FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( product_id, option_id, option_order ) VALUES( %d, %d, %d )', $product_id, $option_id, $order + 1 ) );
			do_action( 'wp_easycart_option_to_product_created', $option_id, $product_id );
			self::show_modifiers( $product_id );
			self::flush_cache( $product_id );
			return true;
		}

		/**
		 * Make one option set that belongs to the product ( 6.0.4: the product editor's "Size: S, M, L" ), without touching
		 * the product's slots, its other sets or its variants: the caller puts it in a slot ( WP EasyCart PRO's option sets
		 * card does, after its usual confirm, through its own save ). Choices are kept in the order given; repeats ( ignoring
		 * case ) are left out.
		 *
		 * @since 6.0.4
		 * @param int   $product_id Product.
		 * @param array $set        name, label ( default the name ), type ( basic-combo | basic-swatch, default basic-combo ),
		 *                          items => list of names, or of array( name, price, weight, model_number ).
		 * @return array|WP_Error array( 'option_id' => int, 'name' => string, 'items' => list of array( id, name ) ).
		 */
		public static function add_owned_set( $product_id, $set ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			$set  = (array) $set;
			$name = isset( $set['name'] ) ? trim( sanitize_text_field( (string) $set['name'] ) ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_option_name', __( 'Every option set needs a name.', 'wp-easycart' ) );
			}
			$items = array();
			$seen  = array();
			foreach ( isset( $set['items'] ) ? (array) $set['items'] : array() as $item ) {
				$item      = is_array( $item ) ? $item : array( 'name' => $item );
				$item_name = isset( $item['name'] ) ? trim( sanitize_text_field( (string) $item['name'] ) ) : '';
				$lower     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item_name ) : strtolower( $item_name );
				if ( '' === $item_name || isset( $seen[ $lower ] ) ) {
					continue;
				}
				$seen[ $lower ] = true;
				$items[]        = array(
					'key'          => $item_name,
					'stored_key'   => self::stored_key( $item_name ),
					'name'         => $item_name,
					'swatch'       => null,
					'price'        => isset( $item['price'] ) ? (float) $item['price'] : 0,
					'weight'       => isset( $item['weight'] ) ? (float) $item['weight'] : 0,
					'model_number' => isset( $item['model_number'] ) ? preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $item['model_number'] ) : '',
				);
			}
			if ( empty( $items ) ) {
				/* translators: %s: option set name. */
				return new WP_Error( 'wp_easycart_option_items', sprintf( __( 'The option set %s has no choices.', 'wp-easycart' ), $name ) );
			}
			$wpdb->insert(
				'ec_option',
				array(
					'option_name'      => substr( $name, 0, 128 ),
					'option_label'     => ( isset( $set['label'] ) && '' !== trim( (string) $set['label'] ) ) ? sanitize_text_field( (string) $set['label'] ) : $name,
					'option_type'      => ( isset( $set['type'] ) && 'basic-swatch' === $set['type'] ) ? 'basic-swatch' : 'basic-combo',
					'option_required'  => 1,
					'option_meta'      => maybe_serialize(
						array(
							'min'         => '',
							'max'         => '',
							'min_length'  => '',
							'max_length'  => '',
							'step'        => '',
							'url_var'     => '',
							'swatch_size' => 30,
						)
					),
					'owner_product_id' => $product_id,
				)
			);
			$option_id = (int) $wpdb->insert_id;
			if ( ! $option_id ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
			}
			$map = self::save_items( $product_id, $option_id, $items );
			$out = array();
			foreach ( $items as $item ) {
				if ( isset( $map[ $item['key'] ] ) ) {
					$out[] = array(
						'id'   => (int) $map[ $item['key'] ],
						'name' => $item['name'],
					);
					do_action( 'wp_easycart_optionitem_created', (int) $map[ $item['key'] ], $option_id );
				}
			}
			do_action( 'wp_easycart_optionset_created', $option_id );
			return array(
				'option_id' => $option_id,
				'name'      => substr( $name, 0, 128 ),
				'items'     => $out,
			);
		}

		/**
		 * Ask customers for something on the product page ( 6.0.7, the product builder ): a text box, a text area, a date or a file
		 * upload, as a modifier ( Pro ) the product owns. Like the option set builder's typed inputs it has one hidden choice that holds
		 * the ( zero ) price; it is linked through ec_option_to_product after the product's other modifiers.
		 *
		 * @since 6.0.7
		 * @param int   $product_id Product.
		 * @param array $input      type ( text | textarea | date | file ), label, required ( default 0 ), max_length ( text, 0 = none ).
		 * @return int|WP_Error Option set id.
		 */
		public static function add_owned_input( $product_id, $input ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			$hidden = array(
				'text'     => 'Text Box Input',
				'textarea' => 'Text Area Input',
				'date'     => 'Date Field',
				'file'     => 'File Field',
			);
			$input = (array) $input;
			$type  = isset( $input['type'] ) ? (string) $input['type'] : '';
			$label = isset( $input['label'] ) ? trim( sanitize_text_field( (string) $input['label'] ) ) : '';
			if ( ! isset( $hidden[ $type ] ) || '' === $label ) {
				return new WP_Error( 'wp_easycart_option_name', __( 'Every option set needs a name.', 'wp-easycart' ) );
			}
			$max = ( 'text' === $type && ! empty( $input['max_length'] ) ) ? (string) (int) $input['max_length'] : '';
			$wpdb->insert(
				'ec_option',
				array(
					'option_name'      => substr( $label, 0, 128 ),
					'option_label'     => $label,
					'option_type'      => $type,
					'option_required'  => empty( $input['required'] ) ? 0 : 1,
					'option_meta'      => maybe_serialize(
						array(
							'min'         => '',
							'max'         => '',
							'min_length'  => '',
							'max_length'  => $max,
							'step'        => '',
							'url_var'     => '',
							'swatch_size' => 30,
						)
					),
					'owner_product_id' => $product_id,
				)
			);
			$option_id = (int) $wpdb->insert_id;
			if ( ! $option_id ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_optionitem( option_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_price_override, optionitem_weight, optionitem_weight_onetime, optionitem_weight_override, optionitem_order, optionitem_icon, optionitem_initial_value ) VALUES( %d, %s, '0.00', '0.00', '-1', '0.00', '0.00', '-1.00', 1, '', '' )", $option_id, $hidden[ $type ] ) );
			do_action( 'wp_easycart_optionset_created', $option_id );
			$order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( option_order ) FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( product_id, option_id, option_order ) VALUES( %d, %d, %d )', $product_id, $option_id, $order + 1 ) );
			do_action( 'wp_easycart_option_to_product_created', $option_id, $product_id );
			self::show_modifiers( $product_id );
			self::flush_cache( $product_id );
			return $option_id;
		}

		/**
		 * An add-on the product owns ( 6.0.7, AI assistants; Pro ): a modifier whose choices add to the price, such as gift wrap or
		 * a message card, as a dropdown, choices or tick boxes. Linked after the product's other modifiers.
		 *
		 * @since 6.0.7
		 * @param int   $product_id Product.
		 * @param array $set        name, label ( default the name ), type ( combo | radio | checkbox, default combo ), required,
		 *                          items => list of array( name, price ( added to each item ), onetime ( added once to the line ),
		 *                          weight ( added to each item ) ).
		 * @return int|WP_Error Option set id.
		 */
		public static function add_owned_modifier( $product_id, $set ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			$set  = (array) $set;
			$name = isset( $set['name'] ) ? trim( sanitize_text_field( (string) $set['name'] ) ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_option_name', __( 'Every option set needs a name.', 'wp-easycart' ) );
			}
			$type  = ( isset( $set['type'] ) && in_array( $set['type'], array( 'combo', 'radio', 'checkbox' ), true ) ) ? (string) $set['type'] : 'combo';
			$items = array();
			$seen  = array();
			foreach ( isset( $set['items'] ) ? array_slice( (array) $set['items'], 0, 100 ) : array() as $item ) {
				$item      = is_array( $item ) ? $item : array( 'name' => $item );
				$item_name = isset( $item['name'] ) ? trim( sanitize_text_field( (string) $item['name'] ) ) : '';
				$lower     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item_name ) : strtolower( $item_name );
				if ( '' === $item_name || isset( $seen[ $lower ] ) ) {
					continue;
				}
				$seen[ $lower ] = true;
				$items[]        = array(
					'name'    => $item_name,
					'price'   => isset( $item['price'] ) ? max( 0, round( (float) $item['price'], 2 ) ) : 0,
					'onetime' => isset( $item['onetime'] ) ? max( 0, round( (float) $item['onetime'], 2 ) ) : 0,
					'weight'  => isset( $item['weight'] ) ? max( 0, (float) $item['weight'] ) : 0,
				);
			}
			if ( ! $items ) {
				/* translators: %s: option set name. */
				return new WP_Error( 'wp_easycart_option_items', sprintf( __( 'The option set %s has no choices.', 'wp-easycart' ), $name ) );
			}
			$wpdb->insert(
				'ec_option',
				array(
					'option_name'      => substr( $name, 0, 128 ),
					'option_label'     => ( isset( $set['label'] ) && '' !== trim( (string) $set['label'] ) ) ? sanitize_text_field( (string) $set['label'] ) : $name,
					'option_type'      => $type,
					'option_required'  => empty( $set['required'] ) ? 0 : 1,
					'option_meta'      => maybe_serialize(
						array(
							'min'         => '',
							'max'         => '',
							'min_length'  => '',
							'max_length'  => '',
							'step'        => '',
							'url_var'     => '',
							'swatch_size' => 30,
						)
					),
					'owner_product_id' => $product_id,
				)
			);
			$option_id = (int) $wpdb->insert_id;
			if ( ! $option_id ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
			}
			$order = 1;
			foreach ( $items as $item ) {
				$wpdb->insert(
					'ec_optionitem',
					array(
						'option_id'                  => $option_id,
						'optionitem_name'            => $item['name'],
						'optionitem_price'           => $item['price'],
						'optionitem_price_onetime'   => $item['onetime'],
						'optionitem_price_override'  => -1,
						'optionitem_weight'          => $item['weight'],
						'optionitem_weight_onetime'  => 0,
						'optionitem_weight_override' => -1,
						'optionitem_order'           => $order++,
						'optionitem_icon'            => '',
						'optionitem_initial_value'   => self::stored_key( $item['name'] ),
						'optionitem_allow_download'  => 1,
					)
				);
				if ( $wpdb->insert_id ) {
					do_action( 'wp_easycart_optionitem_created', (int) $wpdb->insert_id, $option_id );
				}
			}
			do_action( 'wp_easycart_optionset_created', $option_id );
			$link = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( option_order ) FROM ec_option_to_product WHERE product_id = %d', $product_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( product_id, option_id, option_order ) VALUES( %d, %d, %d )', $product_id, $option_id, (int) $link + 1 ) );
			do_action( 'wp_easycart_option_to_product_created', $option_id, $product_id );
			self::show_modifiers( $product_id );
			self::flush_cache( $product_id );
			return $option_id;
		}

		/**
		 * Take a modifier off a product ( 6.0.7, AI assistants ): one of the store's saved modifiers is only unlinked, one the product
		 * owns ( an add-on or what customers type in, made for it ) is deleted with its choices.
		 *
		 * @since 6.0.7
		 * @param int $product_id Product.
		 * @param int $option_id  Modifier option set.
		 * @return true|WP_Error
		 */
		public static function detach_modifier( $product_id, $option_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$option_id  = (int) $option_id;
			$row        = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) );
			$linked     = $wpdb->get_var( $wpdb->prepare( 'SELECT option_to_product_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $option_id ) );
			if ( ! $row || ! $linked || in_array( (string) $row->option_type, array( 'basic-combo', 'basic-swatch' ), true ) ) {
				return new WP_Error( 'wp_easycart_option_modifier', __( 'That modifier is not on this product.', 'wp-easycart' ) );
			}
			if ( self::ready() && (int) $row->owner_product_id === $product_id ) {
				self::delete_sets( array( $option_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $option_id ) );
			}
			self::flush_cache( $product_id );
			return true;
		}

		/**
		 * Show a product's modifiers on its page beside its variation sets ( use_both_option_types ), unless it uses modifiers alone.
		 *
		 * @since 6.0.7
		 * @param int $product_id Product.
		 */
		public static function show_modifiers( $product_id ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_both_option_types = 1 WHERE product_id = %d AND use_advanced_optionset = 0 AND use_both_option_types = 0', (int) $product_id ) );
		}

		/**
		 * A brand ( manufacturer ) by name: found ( any case ), else made with its store page ( 6.0.7, AI assistants ).
		 *
		 * @since 6.0.7
		 * @param string $name Name.
		 * @return int|WP_Error Manufacturer id.
		 */
		public static function manufacturer( $name ) {
			global $wpdb;
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_manufacturer', __( 'A brand needs a name.', 'wp-easycart' ) );
			}
			$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', $lower ) );
			if ( $found ) {
				return $found;
			}
			if ( function_exists( 'ecv2_manufacturer_insert' ) ) {
				$id = (int) ecv2_manufacturer_insert( $name );
			} else {
				$wpdb->insert(
					'ec_manufacturer',
					array(
						'name'   => $name,
						'clicks' => 0,
					)
				);
				$id = (int) $wpdb->insert_id;
				if ( $id && function_exists( 'wp_easycart_post_sync' ) ) {
					$post_id = wp_easycart_post_sync()->insert(
						'manufacturer',
						$id,
						array(
							'post_content' => '[ec_store manufacturerid="' . $id . '"]',
							'post_status'  => 'publish',
							'post_title'   => $name,
							'post_type'    => 'ec_store',
							'post_excerpt' => '',
						)
					);
					if ( $post_id ) {
						$wpdb->update( 'ec_manufacturer', array( 'post_id' => (int) $post_id ), array( 'manufacturer_id' => $id ) );
					}
				}
				if ( $id ) {
					do_action( 'wpeasycart_manufacturer_added', $id );
				}
			}
			return $id ? $id : new WP_Error( 'wp_easycart_manufacturer', __( 'The brand could not be saved.', 'wp-easycart' ) );
		}

		/**
		 * Put a product's own option set into the shared option set library ( 6.0.4, "Save to library" ): every product can
		 * pick it from then on, and it is no longer deleted or copied with the product.
		 *
		 * @since 6.0.4
		 * @param int $option_id  Option set.
		 * @param int $product_id The product that owns it ( 0: whichever does ).
		 * @return true|WP_Error WP_Error when the set is not a product's own ( already shared, or another product's ).
		 */
		public static function share_set( $option_id, $product_id = 0 ) {
			global $wpdb;
			$option_id = (int) $option_id;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}
			$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) );
			if ( null === $owner || (int) $owner <= 0 || ( (int) $product_id > 0 && (int) $owner !== (int) $product_id ) ) {
				return new WP_Error( 'wp_easycart_option_owner', __( 'That option set is not this product’s own.', 'wp-easycart' ) );
			}
			$wpdb->update( 'ec_option', array( 'owner_product_id' => 0 ), array( 'option_id' => $option_id ) );
			wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-optionset-' . $option_id, 'wpeasycart-options' );
			do_action( 'wp_easycart_optionset_updated', $option_id );
			return true;
		}

		/**
		 * Put one of the store's saved modifiers in place of a product's own copy of it ( 6.0.7, AI assistants: same-named copies
		 * merged into one shared modifier ). The product's link keeps its place, who sees it and its rules; carts holding the copy's
		 * choices and the product's rules that name them get the saved modifier's choice of the same name; the copy is deleted with
		 * its choices.
		 *
		 * @since 6.0.7
		 * @param int $product_id     Product.
		 * @param int $from_option_id The product's own modifier.
		 * @param int $to_option_id   The saved modifier ( owner_product_id 0 ).
		 * @return true|WP_Error WP_Error when a choice of the copy has no choice of that name in the saved modifier.
		 */
		public static function replace_modifier( $product_id, $from_option_id, $to_option_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$from_id    = (int) $from_option_id;
			$to_id      = (int) $to_option_id;
			$basic      = array( 'basic-combo', 'basic-swatch' );
			$from       = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $from_id ) );
			$to         = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type, owner_product_id FROM ec_option WHERE option_id = %d', $to_id ) );
			if ( ! self::ready() || ! $from || ! $to || $from_id === $to_id || (int) $from->owner_product_id !== $product_id || 0 !== (int) $to->owner_product_id || in_array( (string) $from->option_type, $basic, true ) || in_array( (string) $to->option_type, $basic, true ) ) {
				return new WP_Error( 'wp_easycart_option_modifier', __( 'Only a product’s own modifier can be swapped for one of the store’s saved modifiers.', 'wp-easycart' ) );
			}
			$link = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_to_product_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d ORDER BY option_to_product_id ASC LIMIT 1', $product_id, $from_id ) );
			if ( ! $link ) {
				return new WP_Error( 'wp_easycart_option_modifier', __( 'That modifier is not on this product.', 'wp-easycart' ) );
			}
			$lower = function ( $text ) {
				$text = trim( wp_unslash( (string) $text ) );
				return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
			};
			$named = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name FROM ec_optionitem WHERE option_id = %d', $to_id ) ) as $item ) {
				$named[ $lower( $item->optionitem_name ) ] = (int) $item->optionitem_id;
			}
			$map = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name FROM ec_optionitem WHERE option_id = %d', $from_id ) ) as $item ) {
				$key = $lower( $item->optionitem_name );
				if ( ! isset( $named[ $key ] ) ) {
					/* translators: %s: choice */
					return new WP_Error( 'wp_easycart_option_choice', sprintf( __( 'The saved modifier has no choice called %s.', 'wp-easycart' ), wp_unslash( (string) $item->optionitem_name ) ) );
				}
				$map[ (int) $item->optionitem_id ] = $named[ $key ];
			}
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT option_to_product_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $to_id ) ) ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE option_to_product_id = %d', $link ) ); /* already on the product */
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET option_id = %d WHERE option_to_product_id = %d', $to_id, $link ) );
			}
			self::remap_logic_items( $product_id, $map );
			foreach ( $map as $old => $new ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_tempcart_optionitem SET option_id = %d, optionitem_id = %d WHERE option_id = %d AND optionitem_id = %d', $to_id, $new, $from_id, $old ) );
			}
			self::delete_sets( array( $from_id ) );
			do_action( 'wp_easycart_option_to_product_created', $to_id, $product_id );
			self::flush_cache( $product_id );
			return true;
		}

		/**
		 * Give a product its own copy of one of the store's option sets ( 6.0.7, the option builder window: a change to a shared set for
		 * this product only ). The copy has every column of the set and its choices, belongs to the product, and takes the set's place:
		 * its variation slot, variations, photos for each choice, modifier link and the rules that name its choices
		 * ( remap_product() ), and the carts holding it. The store's set and its other products are left as they are. A set the product
		 * already owns is its own copy.
		 *
		 * @since 6.0.7
		 * @param int $product_id Product.
		 * @param int $option_id  Option set the product uses.
		 * @return array|WP_Error option_id ( the copy ), items ( old choice id => new ), copied ( false when the product owned it ).
		 */
		public static function fork_set( $product_id, $option_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$option_id  = (int) $option_id;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_update_database', __( 'The WP EasyCart database update has not run yet.', 'wp-easycart' ) );
			}
			$set     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', $option_id ), ARRAY_A );
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, option_id_1, option_id_2, option_id_3, option_id_4, option_id_5 FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $set || ! $product ) {
				return new WP_Error( 'wp_easycart_option', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$slot = 0;
			for ( $n = 1; $n <= 5; $n++ ) {
				if ( (int) $product->{ 'option_id_' . $n } === $option_id ) {
					$slot = $n;
				}
			}
			$linked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $option_id ) );
			if ( ! $slot && ! $linked ) {
				return new WP_Error( 'wp_easycart_option', __( 'That option set is not on this product.', 'wp-easycart' ) );
			}
			if ( (int) $set['owner_product_id'] === $product_id ) {
				$items = array();
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d', $option_id ) ) as $item_id ) {
					$items[ (int) $item_id ] = (int) $item_id;
				}
				return array(
					'option_id' => $option_id,
					'items'     => $items,
					'copied'    => false,
				);
			}
			unset( $set['option_id'] );
			$set['owner_product_id'] = $product_id;
			$set['square_id']        = '';
			$wpdb->insert( 'ec_option', $set );
			$new_option = (int) $wpdb->insert_id;
			if ( ! $new_option ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
			}
			$item_map = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_id ASC', $option_id ), ARRAY_A ) as $item ) {
				$old_item = (int) $item['optionitem_id'];
				unset( $item['optionitem_id'] );
				$item['option_id']      = $new_option;
				$item['square_id']      = '';
				$item['stripe_plan_id'] = '';
				$wpdb->insert( 'ec_optionitem', $item );
				if ( $wpdb->insert_id ) {
					$item_map[ $old_item ] = (int) $wpdb->insert_id;
				}
			}
			self::remap_product( $product_id, array( $option_id => $new_option ), $item_map );
			/* Carts holding the set on this product keep their line: a variation's choice in its slot, a modifier's in its own rows. */
			foreach ( $item_map as $old_item => $new_item ) {
				if ( $slot ) {
					$column = 'optionitem_id_' . $slot;
					$wpdb->query( $wpdb->prepare( "UPDATE ec_tempcart SET $column = %d WHERE product_id = %d AND $column = %d", $new_item, $product_id, $old_item ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is optionitem_id_ and a slot number 1 to 5.
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_tempcart_optionitem t INNER JOIN ec_tempcart c ON c.tempcart_id = t.tempcart_id SET t.option_id = %d, t.optionitem_id = %d WHERE c.product_id = %d AND t.option_id = %d AND t.optionitem_id = %d', $new_option, $new_item, $product_id, $option_id, $old_item ) );
			}
			do_action( 'wp_easycart_optionset_created', $new_option );
			self::flush_cache( $product_id );
			return array(
				'option_id' => $new_option,
				'items'     => $item_map,
				'copied'    => true,
			);
		}

		/**
		 * Delete an option set a product owns while nothing uses it ( 6.0.7, the option builder window: a set made for the product whose
		 * adding was cancelled ).
		 *
		 * @since 6.0.7
		 * @param int $product_id Product.
		 * @param int $option_id  Option set.
		 * @return bool Whether it was deleted.
		 */
		public static function discard_owned_set( $product_id, $option_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$option_id  = (int) $option_id;
			if ( ! self::ready() || $product_id <= 0 || $option_id <= 0 ) {
				return false;
			}
			$owner = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT owner_product_id FROM ec_option WHERE option_id = %d', $option_id ) );
			$used  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_product WHERE option_id_1 = %d OR option_id_2 = %d OR option_id_3 = %d OR option_id_4 = %d OR option_id_5 = %d', $option_id, $option_id, $option_id, $option_id, $option_id ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_option_to_product WHERE option_id = %d', $option_id ) );
			if ( $owner !== $product_id || $used ) {
				return false;
			}
			self::delete_sets( array( $option_id ) );
			return true;
		}

		/**
		 * Save one owned set's items: matched by key ( optionitem_initial_value ), then by name; the rest deleted.
		 *
		 * @param int   $product_id Product ( for its per-option images ).
		 * @param int   $option_id  Option set.
		 * @param array $items      Clean items.
		 * @return array key => optionitem_id
		 */
		private static function save_items( $product_id, $option_id, $items ) {
			global $wpdb;
			$stored = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_initial_value FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', $option_id ) );
			$taken  = array();
			$map    = array();
			$order  = 1;
			// Every key match first, then names for the items still unmatched, so a name never takes a row another item's
			// key points at.
			$match = array();
			foreach ( $items as $index => $item ) {
				foreach ( $stored as $row ) {
					if ( ! isset( $taken[ (int) $row->optionitem_id ] ) && '' !== (string) $row->optionitem_initial_value && (string) $row->optionitem_initial_value === $item['stored_key'] ) {
						$match[ $index ]                    = (int) $row->optionitem_id;
						$taken[ (int) $row->optionitem_id ] = true;
						break;
					}
				}
			}
			foreach ( $items as $index => $item ) {
				if ( isset( $match[ $index ] ) ) {
					continue;
				}
				foreach ( $stored as $row ) {
					if ( ! isset( $taken[ (int) $row->optionitem_id ] ) && 0 === strcasecmp( trim( (string) $row->optionitem_name ), $item['name'] ) ) {
						$match[ $index ]                    = (int) $row->optionitem_id;
						$taken[ (int) $row->optionitem_id ] = true;
						break;
					}
				}
			}
			foreach ( $items as $index => $item ) {
				$item_id = isset( $match[ $index ] ) ? $match[ $index ] : 0;
				$columns = array(
					'option_id'                => $option_id,
					'optionitem_name'          => $item['name'],
					'optionitem_price'         => $item['price'],
					'optionitem_weight'        => $item['weight'],
					'optionitem_order'         => $order++,
					'optionitem_model_number'  => $item['model_number'],
					'optionitem_initial_value' => $item['stored_key'],
				);
				if ( null !== $item['swatch'] ) {
					$columns['optionitem_icon'] = self::swatch( $item['swatch'], $product_id );
				}
				if ( $item_id ) {
					$wpdb->update( 'ec_optionitem', $columns, array( 'optionitem_id' => $item_id ) );
				} else {
					$columns = array_merge(
						array(
							'optionitem_price_onetime'   => 0,
							'optionitem_price_override'  => -1,
							'optionitem_weight_onetime'  => 0,
							'optionitem_weight_override' => -1,
							'optionitem_allow_download'  => 1,
						),
						$columns
					);
					$wpdb->insert( 'ec_optionitem', $columns );
					$item_id = (int) $wpdb->insert_id;
				}
				$taken[ $item_id ]   = true;
				$map[ $item['key'] ] = $item_id;
				wp_cache_delete( 'wpeasycart-optionitem-' . $item_id, 'wpeasycart-optionitems' );
			}
			$gone = array();
			foreach ( $stored as $row ) {
				if ( ! isset( $taken[ (int) $row->optionitem_id ] ) ) {
					$gone[] = (int) $row->optionitem_id;
				}
			}
			if ( $gone ) {
				$in = implode( ',', $gone );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
				$wpdb->query( "DELETE FROM ec_optionitemimage WHERE optionitem_id IN ( $in )" );
				$wpdb->query( "DELETE FROM ec_optionitem WHERE optionitem_id IN ( $in )" );
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
			wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
			return $map;
		}

		/**
		 * A swatch for optionitem_icon: a colour ( '#rrggbb' ) as it is, an attachment id or a URL as a media library URL.
		 *
		 * @param mixed $swatch     Swatch.
		 * @param int   $product_id Product ( the attachment's parent ).
		 * @return string
		 */
		private static function swatch( $swatch, $product_id ) {
			$swatch = trim( (string) $swatch );
			if ( '' === $swatch ) {
				return '';
			}
			if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})(\s*,\s*#([0-9a-f]{3}|[0-9a-f]{6}))?$/i', $swatch ) ) {
				return strtolower( preg_replace( '/\s+/', '', $swatch ) );
			}
			$attachment_id = self::attachment( $swatch, $product_id );
			if ( ! is_wp_error( $attachment_id ) && $attachment_id ) {
				$url = wp_get_attachment_url( $attachment_id );
				if ( $url ) {
					return esc_url_raw( $url );
				}
			}
			return ( 0 === strpos( $swatch, 'http' ) ) ? esc_url_raw( $swatch ) : '';
		}

		/**
		 * Delete option sets with their items and the per-option images on them.
		 *
		 * @param int[] $option_ids Option sets.
		 */
		private static function delete_sets( $option_ids ) {
			global $wpdb;
			$option_ids = array_values( array_filter( array_map( 'intval', (array) $option_ids ) ) );
			if ( ! $option_ids ) {
				return;
			}
			$in    = implode( ',', $option_ids );
			$items = array_map( 'intval', (array) $wpdb->get_col( "SELECT optionitem_id FROM ec_optionitem WHERE option_id IN ( $in )" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
			if ( $items ) {
				$wpdb->query( 'DELETE FROM ec_optionitemimage WHERE optionitem_id IN ( ' . implode( ',', $items ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			}
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
			$wpdb->query( "DELETE FROM ec_optionitem WHERE option_id IN ( $in )" );
			$wpdb->query( "DELETE FROM ec_option_to_product WHERE option_id IN ( $in )" );
			$wpdb->query( "DELETE FROM ec_option WHERE option_id IN ( $in )" );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $option_ids as $option_id ) {
				wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
				wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
			}
		}

		/**
		 * Save variant settings. Each variant: items ( option item ids by slot ), sku, price ( -1 = the product's price ),
		 * enabled, quantity, tracking ( stock tracked for it ), weight, cost ( null = not set ), image ( attachment id, URL
		 * or 'image:<url>' ). Only the keys given are written. A variant whose row is missing ( its combination is valid for
		 * the product's sets ) is added.
		 *
		 * @param int   $product_id Product.
		 * @param array $variants   Variants.
		 * @param array $args       rollup ( default true: the product's stock follows its variants when it tracks stock per
		 *                          variant ).
		 * @return array key => optionitemquantity_id
		 */
		public static function save_variants( $product_id, $variants, $args = array() ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$args       = array_merge( array( 'rollup' => true ), (array) $args );
			$ready      = class_exists( 'wp_easycart_variants' ) && wp_easycart_variants::ready();
			$out        = array();
			if ( $product_id <= 0 || ! class_exists( 'wp_easycart_variants' ) ) {
				return $out;
			}
			foreach ( (array) $variants as $variant ) {
				$variant = (array) $variant;
				$slots   = wp_easycart_variants::slots( isset( $variant['items'] ) ? $variant['items'] : array() );
				if ( ! array_filter( $slots ) ) {
					continue;
				}
				$key = implode( '-', $slots );
				$row = wp_easycart_variants::find( $product_id, $slots );
				if ( ! $row ) {
					/* Only a combination the product's option sets make ( the rows rebuild() keeps ). */
					if ( ! wp_easycart_variants::allows( $product_id, $slots ) ) {
						continue;
					}
					$wpdb->insert(
						'ec_optionitemquantity',
						array(
							'product_id'      => $product_id,
							'optionitem_id_1' => $slots[1],
							'optionitem_id_2' => $slots[2],
							'optionitem_id_3' => $slots[3],
							'optionitem_id_4' => $slots[4],
							'optionitem_id_5' => $slots[5],
						)
					);
					$row_id = (int) $wpdb->insert_id;
					wp_easycart_variants::forget( $product_id ); /* the same items again in this call find this row */
				} else {
					$row_id = (int) $row->optionitemquantity_id;
				}
				if ( ! $row_id ) {
					continue;
				}
				$columns = array();
				if ( array_key_exists( 'sku', $variant ) ) {
					$columns['sku'] = substr( sanitize_text_field( (string) $variant['sku'] ), 0, 255 );
				}
				if ( array_key_exists( 'price', $variant ) ) {
					$price            = ( null === $variant['price'] || '' === $variant['price'] ) ? -1 : (float) $variant['price'];
					$columns['price'] = ( $price < 0 ) ? -1 : $price;
				}
				if ( array_key_exists( 'enabled', $variant ) ) {
					$columns['is_enabled'] = empty( $variant['enabled'] ) ? 0 : 1;
				}
				if ( array_key_exists( 'quantity', $variant ) ) {
					$columns['quantity'] = (int) $variant['quantity'];
				}
				if ( array_key_exists( 'tracking', $variant ) ) {
					$columns['is_stock_tracking_enabled'] = empty( $variant['tracking'] ) ? 0 : 1;
				}
				if ( $ready ) {
					foreach ( array( 'weight', 'cost' ) as $column ) {
						if ( array_key_exists( $column, $variant ) ) {
							$columns[ $column ] = ( null === $variant[ $column ] || '' === $variant[ $column ] ) ? null : (float) $variant[ $column ];
						}
					}
					if ( array_key_exists( 'image', $variant ) ) {
						$columns['image'] = self::variant_image( $variant['image'], $product_id );
					}
				}
				if ( $columns ) {
					$wpdb->update( 'ec_optionitemquantity', $columns, array( 'optionitemquantity_id' => $row_id ) );
				}
				$out[ $key ] = $row_id;
			}
			wp_easycart_variants::forget( $product_id );
			if ( $args['rollup'] ) {
				self::rollup_stock( $product_id );
			}
			self::flush_cache( $product_id );
			return $out;
		}

		/**
		 * A variant image for ec_optionitemquantity.image: an attachment id, or 'image:<url>' when it could not be copied.
		 *
		 * @param mixed $image      Attachment id, URL or 'image:<url>'.
		 * @param int   $product_id Product.
		 * @return string
		 */
		private static function variant_image( $image, $product_id ) {
			$image = trim( (string) $image );
			if ( '' === $image ) {
				return '';
			}
			if ( 0 === strpos( $image, 'image:' ) ) {
				$image = substr( $image, 6 );
			}
			$attachment_id = self::attachment( $image, $product_id );
			if ( ! is_wp_error( $attachment_id ) && $attachment_id ) {
				return (string) (int) $attachment_id;
			}
			return ( 0 === strpos( $image, 'http' ) ) ? substr( 'image:' . esc_url_raw( $image ), 0, 512 ) : '';
		}

		/**
		 * A product that tracks stock per variant: its stock is the sum of its enabled, tracked variants ( an untracked
		 * enabled variant counts as 1, as WP EasyCart PRO's variant manager counts ).
		 *
		 * @param int $product_id Product.
		 */
		public static function rollup_stock( $product_id ) {
			if ( class_exists( 'wp_easycart_variants' ) ) {
				wp_easycart_variants::rollup_stock( (int) $product_id ); /* one rule, shared with rebuild() */
			}
		}

		// ---- Images ----.

		/**
		 * The attachment for an image: an attachment id as it is; a URL copied into the media library once ( attachment
		 * meta _wp_easycart_source_url remembers where it came from ). Works outside wp-admin ( cron ).
		 *
		 * @param mixed  $image      Attachment id or URL.
		 * @param int    $product_id Product ( the new attachment's parent is its page ).
		 * @param string $title      6.0.7: what the photo is called, for its file name when the address names nothing useful.
		 * @return int|WP_Error
		 */
		public static function attachment( $image, $product_id = 0, $title = '' ) {
			global $wpdb;
			if ( is_numeric( $image ) ) {
				$attachment_id = (int) $image;
				return ( $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) ) ? $attachment_id : new WP_Error( 'wp_easycart_image', __( 'That image is not in the media library.', 'wp-easycart' ) );
			}
			$url = esc_url_raw( trim( (string) $image ) );
			if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
				return new WP_Error( 'wp_easycart_image', __( 'An image must be a media library id or a web address.', 'wp-easycart' ) );
			}
			$known = (int) $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_easycart_source_url' AND pm.meta_value = %s AND p.post_type = 'attachment' ORDER BY pm.post_id ASC LIMIT 1", $url ) );
			if ( $known ) {
				return $known;
			}
			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			if ( ! function_exists( 'media_handle_sideload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$fetch = self::download_address( $url );
			$tmp   = download_url( $fetch, 60 );
			if ( is_wp_error( $tmp ) ) {
				return self::download_error( $tmp, $url );
			}
			/* 6.0.7: only an image, and not a huge one ( AI assistants copy photos from web addresses ). */
			$size = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
			$most = (int) apply_filters( 'wp_easycart_image_download_limit', 20 * MB_IN_BYTES );
			if ( $size <= 0 || ( $most > 0 && $size > $most ) || ( function_exists( 'wp_get_image_mime' ) && ! wp_get_image_mime( $tmp ) ) ) {
				$why = ( $most > 0 && $size > $most ) ? /* translators: %s: a file size, such as 20 MB */ sprintf( __( 'That image is larger than %s.', 'wp-easycart' ), size_format( $most ) ) : self::not_an_image( $tmp, $url );
				/* 6.0.9: a web page's own picture ( og:image ), which the product editor's gallery offers in one click */
				$page = ( $most > 0 && $size > $most ) ? '' : self::page_image( $tmp, $url );
				wp_delete_file( $tmp );
				return new WP_Error( 'wp_easycart_image', $why, '' !== $page ? array( 'page_image' => $page ) : '' );
			}
			$mime          = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $tmp ) : '';
			$name          = self::download_name( $url, $title, $mime );
			$post_id       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			$attachment_id = media_handle_sideload(
				array(
					'name'     => $name,
					'tmp_name' => $tmp,
				),
				$post_id
			);
			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				return $attachment_id;
			}
			update_post_meta( (int) $attachment_id, '_wp_easycart_source_url', $url );
			return (int) $attachment_id;
		}

		/**
		 * The address to download: a Google Drive or Dropbox share link opens a page, so it becomes the file's own download link
		 * ( the share link is still what the photo is remembered by ).
		 *
		 * @param string $url Address.
		 * @return string
		 */
		public static function download_address( $url ) {
			/**
			 * The address a photo is downloaded from ( 6.0.7 ).
			 *
			 * @since 6.0.7
			 * @param string $fetch The address to download.
			 * @param string $url   The address given.
			 */
			return (string) apply_filters( 'wp_easycart_image_download_address', self::share_link( $url ), $url );
		}

		/**
		 * A Google Drive or Dropbox share link as the file's own download link; any other address as it is.
		 *
		 * @since 6.0.7
		 * @param string $url Address.
		 * @return string
		 */
		private static function share_link( $url ) {
			$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
			$fetch = $url;
			if ( in_array( $host, array( 'drive.google.com', 'docs.google.com' ), true ) && preg_match( '#/file/d/([A-Za-z0-9_-]+)#', $path, $m ) ) {
				$fetch = 'https://drive.google.com/uc?export=download&id=' . $m[1];
			} elseif ( preg_match( '/(^|\.)dropbox\.com$/', $host ) ) {
				$fetch = add_query_arg( 'raw', '1', remove_query_arg( 'dl', $url ) );
			}
			return $fetch;
		}

		// ---- Download files ----.

		/**
		 * The folder new download files are kept in ( wp-easycart-data/products/downloads, protected from direct requests ).
		 *
		 * @since 6.0.7
		 * @return string No trailing slash; '' when WP EasyCart's data folder is not known.
		 */
		public static function download_folder() {
			return defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ? EC_PLUGIN_DATA_DIRECTORY . '/products/downloads' : '';
		}

		/**
		 * A download file name as the store keeps it: the name alone, never a folder, and never a script or server file.
		 *
		 * @since 6.0.7
		 * @param string $name Name.
		 * @return string '' when it cannot be a download.
		 */
		public static function download_file_name( $name ) {
			$name = sanitize_file_name( wp_basename( str_replace( '\\', '/', trim( (string) $name ) ) ) );
			if ( '' === $name || '.' === substr( $name, 0, 1 ) ) {
				return '';
			}
			/* Never a script or server file: without WP EasyCart's deny list, no name is taken. */
			if ( ! class_exists( 'wp_easycart_customer_uploads' ) || wp_easycart_customer_uploads::has_denied_extension( $name ) ) {
				return '';
			}
			return $name;
		}

		/**
		 * A download file of this name is in one of the folders the store hands downloads out from.
		 *
		 * @since 6.0.7
		 * @param string $name File name.
		 * @return bool
		 */
		public static function download_file_exists( $name ) {
			$name = self::download_file_name( $name );
			if ( '' === $name ) {
				return false;
			}
			$dirs = class_exists( 'wp_easycart_customer_uploads' ) ? wp_easycart_customer_uploads::area_dirs( 'downloads' ) : array( self::download_folder() );
			foreach ( $dirs as $dir ) {
				if ( '' !== (string) $dir && is_file( $dir . '/' . $name ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Copy a download file from a web address into the downloads folder ( a product's file, sent through the WP EasyCart API ).
		 * Never more than wp_easycart_download_file_limit; a name the folder already has gets a number.
		 *
		 * @since 6.0.7
		 * @param string $url  Address.
		 * @param string $name The file's name ( '' = the address's ).
		 * @return string|WP_Error The name it is kept under.
		 */
		public static function store_download( $url, $name = '' ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
				return new WP_Error( 'wp_easycart_download_file', __( 'A download file must be a web address starting with http:// or https://.', 'wp-easycart' ) );
			}
			$folder = self::download_folder();
			if ( '' === $folder || ( ! is_dir( $folder ) && ! wp_mkdir_p( $folder ) ) ) {
				return new WP_Error( 'wp_easycart_download_file', __( 'The downloads folder could not be made.', 'wp-easycart' ) );
			}
			$given = '' !== trim( (string) $name ) ? (string) $name : rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
			$name  = self::download_file_name( $given );
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_download_file', __( 'That file type cannot be a download: name the file with a type such as .zip, .pdf or .mp3.', 'wp-easycart' ) );
			}
			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			/**
			 * The largest download file the store copies from a web address ( 6.0.7 ).
			 *
			 * @since 6.0.7
			 * @param int $bytes Default 512 MB; 0 = no limit.
			 */
			$most  = (int) apply_filters( 'wp_easycart_download_file_limit', 512 * MB_IN_BYTES );
			$limit = function ( $args ) use ( $most ) {
				if ( $most > 0 ) {
					$args['limit_response_size'] = $most + 1; /* one byte over, so a file too big is still seen as too big */
				}
				return $args;
			};
			/**
			 * The address a download file is copied from ( 6.0.7 ).
			 *
			 * @since 6.0.7
			 * @param string $fetch The address to download.
			 * @param string $url   The address given.
			 */
			$fetch = (string) apply_filters( 'wp_easycart_download_file_address', self::share_link( $url ), $url );
			add_filter( 'http_request_args', $limit, 20 );
			$tmp = download_url( $fetch, 300 );
			remove_filter( 'http_request_args', $limit, 20 );
			if ( is_wp_error( $tmp ) ) {
				$data   = $tmp->get_error_data();
				$status = ( is_array( $data ) && ! empty( $data['code'] ) ) ? (int) $data['code'] : 0;
				$host   = (string) wp_parse_url( $url, PHP_URL_HOST );
				/* translators: 1: web site, 2: HTTP status or why */
				$why = $status > 0 ? sprintf( __( '%1$s didn’t hand over the file ( %2$d ).', 'wp-easycart' ), $host, $status ) : sprintf( __( 'Couldn’t reach %1$s: %2$s', 'wp-easycart' ), $host, wp_strip_all_tags( $tmp->get_error_message() ) );
				return new WP_Error( 'wp_easycart_download_file', $why, array( 'status' => $status ) );
			}
			$size = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
			if ( $size <= 0 || ( $most > 0 && $size > $most ) ) {
				wp_delete_file( $tmp );
				/* translators: %s: a file size, such as 512 MB */
				return new WP_Error( 'wp_easycart_download_file', $size <= 0 ? __( 'That address answered with an empty file.', 'wp-easycart' ) : sprintf( __( 'That file is larger than %s.', 'wp-easycart' ), size_format( $most ) ) );
			}
			if ( class_exists( 'wp_easycart_customer_uploads' ) ) {
				wp_easycart_customer_uploads::ensure_protected( $folder, 'downloads' );
			}
			$name   = wp_unique_filename( $folder, $name );
			$target = $folder . '/' . $name;
			$moved  = @rename( $tmp, $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- a failed move falls back to a copy.
			if ( ! $moved ) {
				$moved = @copy( $tmp, $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- reported below.
				wp_delete_file( $tmp );
			}
			if ( ! $moved ) {
				return new WP_Error( 'wp_easycart_download_file', __( 'The file could not be saved in the downloads folder.', 'wp-easycart' ) );
			}
			return $name;
		}

		// ---- Price rules ----.

		/**
		 * Set a product's volume prices ( ec_pricetier ) and role prices ( ec_roleprice ): each list given replaces the product's
		 * rows; null leaves that kind alone. A role must exist ( any case ). The product editor's Save and the WP EasyCart API
		 * use it; adding or changing a row asks $allowed ( the editor's Pro gate ), removing rows never does.
		 *
		 * @since 6.0.7 ( moved from wp_easycart_admin_products::save_price_rules(), 6.0.4 )
		 * @param int           $product_id Product.
		 * @param array|null    $tiers      quantity, price.
		 * @param array|null    $roles      role, price.
		 * @param callable|null $allowed    function( 'tiers' | 'roles' ): true | WP_Error; null = allowed.
		 * @param bool          $dry_run    Check only: nothing is written, the answer is changed ( bool ).
		 * @return array|WP_Error tiers, roles ( how many rows each kind has now ), changed ( bool ).
		 */
		public static function set_price_rules( $product_id, $tiers, $roles, $allowed = null, $dry_run = false ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$plan       = array();
			$number     = function ( $value ) {
				if ( is_int( $value ) || is_float( $value ) ) {
					return (float) $value;
				}
				return (float) preg_replace( '/[^0-9\.\,]/', '', trim( sanitize_text_field( (string) $value ) ) ); /* as the editor read its fields */
			};
			if ( null !== $tiers ) {
				$rows = array();
				foreach ( (array) $tiers as $tier ) {
					$tier     = (array) $tier;
					$quantity = isset( $tier['quantity'] ) ? (int) $tier['quantity'] : 0;
					$price    = isset( $tier['price'] ) ? $number( $tier['price'] ) : -1;
					if ( $quantity < 1 || $price < 0 ) {
						return new WP_Error( 'tier_invalid', __( 'Each price break needs a quantity of 1 or more and a price.', 'wp-easycart' ) );
					}
					if ( isset( $rows[ $quantity ] ) ) {
						/* translators: %d: a quantity. */
						return new WP_Error( 'tier_duplicate', sprintf( __( 'Two price breaks start at %d. Keep one.', 'wp-easycart' ), $quantity ) );
					}
					$rows[ $quantity ] = round( $price, 3 );
				}
				ksort( $rows );
				$saved = array();
				foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT quantity, price FROM ec_pricetier WHERE product_id = %d', $product_id ) ) as $row ) {
					$saved[ (int) $row->quantity ] = round( (float) $row->price, 3 );
				}
				ksort( $saved );
				if ( $rows !== $saved ) {
					$plan['tiers'] = array(
						'rows' => $rows,
						'adds' => (bool) array_diff_assoc( $rows, $saved ),
					);
				}
			}
			if ( null !== $roles ) {
				$rows  = array();
				$known = array();
				foreach ( $wpdb->get_col( 'SELECT role_label FROM ec_role' ) as $label ) {
					$known[ strtolower( (string) $label ) ] = (string) $label;
				}
				foreach ( (array) $roles as $role ) {
					$role  = (array) $role;
					$label = isset( $role['role'] ) ? sanitize_text_field( (string) $role['role'] ) : '';
					$price = isset( $role['price'] ) ? $number( $role['price'] ) : -1;
					$key   = strtolower( $label );
					if ( '' === $label || $price < 0 ) {
						return new WP_Error( 'role_invalid', __( 'Each role price needs a role and a price.', 'wp-easycart' ) );
					}
					if ( isset( $rows[ $key ] ) ) {
						return new WP_Error( 'role_duplicate', __( 'That role already has a price — edit or remove it first.', 'wp-easycart' ) );
					}
					$rows[ $key ] = array( isset( $known[ $key ] ) ? $known[ $key ] : $label, round( $price, 3 ), isset( $known[ $key ] ) );
				}
				$saved = array();
				foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT role_label, role_price FROM ec_roleprice WHERE product_id = %d', $product_id ) ) as $row ) {
					$saved[ strtolower( (string) $row->role_label ) ] = round( (float) $row->role_price, 3 );
				}
				$adds = false;
				foreach ( $rows as $key => $row ) {
					if ( ! isset( $saved[ $key ] ) || $saved[ $key ] !== $row[1] ) {
						$adds = true;
						if ( ! $row[2] ) {
							return new WP_Error( 'role_unknown', __( 'That user role no longer exists.', 'wp-easycart' ) );
						}
					}
				}
				if ( $adds || count( $rows ) !== count( $saved ) ) {
					$plan['roles'] = array(
						'rows' => $rows,
						'adds' => $adds,
					);
				}
			}
			foreach ( $plan as $kind => $change ) {
				if ( $change['adds'] && is_callable( $allowed ) ) {
					$ok = call_user_func( $allowed, $kind );
					if ( is_wp_error( $ok ) ) {
						return $ok;
					}
				}
			}
			if ( $dry_run ) {
				return array( 'changed' => (bool) $plan );
			}
			if ( isset( $plan['tiers'] ) ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d', $product_id ) );
				foreach ( $plan['tiers']['rows'] as $quantity => $price ) {
					$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_pricetier( product_id, price, quantity ) VALUES( %d, %s, %d )', $product_id, $price, $quantity ) );
				}
				wp_cache_delete( 'wpeasycart-pricetiers' );
			}
			if ( isset( $plan['roles'] ) ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d', $product_id ) );
				foreach ( $plan['roles']['rows'] as $row ) {
					$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_roleprice( product_id, role_label, role_price ) VALUES( %d, %s, %s )', $product_id, $row[0], $row[1] ) );
				}
			}
			if ( $plan ) {
				self::flush_cache( $product_id );
				self::updated( $product_id );
			}
			return array(
				'tiers'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_pricetier WHERE product_id = %d', $product_id ) ),
				'roles'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_roleprice WHERE product_id = %d', $product_id ) ),
				'changed' => (bool) $plan,
			);
		}

		/**
		 * A failed download in words the store owner can act on.
		 *
		 * @param WP_Error $error download_url()'s answer.
		 * @param string   $url   The address given.
		 * @return WP_Error
		 */
		private static function download_error( $error, $url ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$code = (string) $error->get_error_code();
			$data = $error->get_error_data();
			/* download_url() names every answer that isn't 200 http_404; the real status is in its data. */
			$status = ( is_array( $data ) && ! empty( $data['code'] ) ) ? (int) $data['code'] : ( 0 === strpos( $code, 'http_' ) ? (int) substr( $code, 5 ) : 0 );
			if ( in_array( $status, array( 401, 403 ), true ) ) {
				/* translators: 1: web site, 2: HTTP status */
				$why = sprintf( __( '%1$s refused the download ( %2$d ). Some sites don’t let their images be copied: save the photo and upload it to the media library, or use another address for it.', 'wp-easycart' ), $host, $status );
			} elseif ( in_array( $status, array( 404, 410 ), true ) ) {
				/* translators: 1: web site, 2: HTTP status */
				$why = sprintf( __( '%1$s has no file at that address ( %2$d ). Check the link.', 'wp-easycart' ), $host, $status );
			} elseif ( 400 === $status && preg_match( '/(^|\.)google\.com$/i', $host ) ) {
				$why = __( 'Google Drive didn’t hand over the file ( 400 ). Share it as “Anyone with the link”, or download it and upload it to the media library.', 'wp-easycart' );
			} elseif ( $status >= 500 ) {
				/* translators: 1: web site, 2: HTTP status */
				$why = sprintf( __( '%1$s had a problem answering ( %2$d ). Try again later.', 'wp-easycart' ), $host, $status );
			} elseif ( $status > 0 ) {
				/* translators: 1: web site, 2: HTTP status, 3: the site's own words */
				$why = sprintf( __( '%1$s didn’t hand over the file ( %2$d %3$s ).', 'wp-easycart' ), $host, $status, wp_strip_all_tags( $error->get_error_message() ) );
			} else {
				/* translators: 1: web site, 2: why */
				$why = sprintf( __( 'Couldn’t reach %1$s: %2$s', 'wp-easycart' ), $host, wp_strip_all_tags( $error->get_error_message() ) );
			}
			return new WP_Error( 'wp_easycart_image_download', $why, array( 'status' => $status ) );
		}

		/**
		 * Why a downloaded file is not an image, from its first bytes.
		 *
		 * @param string $file Downloaded file.
		 * @param string $url  The address given.
		 * @return string
		 */
		private static function not_an_image( $file, $url ) {
			$head = '';
			if ( is_readable( $file ) ) {
				$head = strtolower( ltrim( (string) file_get_contents( $file, false, null, 0, 512 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local temporary file.
			}
			if ( 0 === strpos( $head, '%pdf' ) ) {
				return __( 'That address is a PDF, not a photo. Use a JPEG, PNG, WebP or AVIF image.', 'wp-easycart' );
			}
			if ( false !== strpos( $head, '<svg' ) ) {
				return __( 'That address is an SVG drawing, which can’t be a product photo. Use a JPEG, PNG, WebP or AVIF image.', 'wp-easycart' );
			}
			if ( false !== strpos( $head, '<html' ) || false !== strpos( $head, '<!doctype' ) || false !== strpos( $head, '<head' ) ) {
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( preg_match( '/(^|\.)dropbox\.com$/', $host ) ) {
					return __( 'Dropbox answered with a page, not the photo: check the link is shared with anyone who has it.', 'wp-easycart' );
				}
				if ( preg_match( '/(^|\.)google\.com$/', $host ) ) {
					return __( 'Google Drive answered with a page, not the photo: share it as “Anyone with the link”, or download it and upload it to the media library.', 'wp-easycart' );
				}
				return __( 'That link opens a web page, not a photo. On that page, right-click the photo and choose Copy image address, then use that link.', 'wp-easycart' );
			}
			return __( 'That address is not an image ( JPEG, PNG, GIF, WebP or AVIF ).', 'wp-easycart' );
		}

		/**
		 * The picture a downloaded web page shares ( og:image, twitter:image, image_src ), as an absolute address; '' when it shares none.
		 *
		 * @since 6.0.9
		 * @param string $file Downloaded file.
		 * @param string $url  The page's address.
		 * @return string
		 */
		public static function page_image( $file, $url ) {
			if ( ! is_readable( $file ) ) {
				return '';
			}
			$html = (string) file_get_contents( $file, false, null, 0, 400000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local temporary file.
			if ( false === stripos( $html, '<html' ) && false === stripos( $html, '<!doctype' ) && false === stripos( $html, '<head' ) ) {
				return '';
			}
			$order = array( 'og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src', 'image_src' );
			$found = array();
			if ( preg_match_all( '/<(?:meta|link)\b[^>]*>/i', $html, $tags ) ) {
				foreach ( $tags[0] as $tag ) {
					$attrs = array();
					if ( preg_match_all( '/([a-z:_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $pairs, PREG_SET_ORDER ) ) {
						foreach ( $pairs as $pair ) {
							$value = isset( $pair[4] ) && '' !== $pair[4] ? $pair[4] : ( isset( $pair[3] ) && '' !== $pair[3] ? $pair[3] : $pair[2] );
							$attrs[ strtolower( $pair[1] ) ] = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
						}
					}
					$name  = '';
					$value = '';
					foreach ( array( 'property', 'name', 'rel' ) as $key ) {
						if ( isset( $attrs[ $key ] ) ) {
							$name = strtolower( trim( $attrs[ $key ] ) );
							break;
						}
					}
					if ( isset( $attrs['content'] ) ) {
						$value = trim( $attrs['content'] );
					} elseif ( isset( $attrs['href'] ) ) {
						$value = trim( $attrs['href'] );
					}
					if ( '' !== $value && in_array( $name, $order, true ) && ! isset( $found[ $name ] ) ) {
						$found[ $name ] = $value;
					}
				}
			}
			foreach ( $order as $name ) {
				if ( empty( $found[ $name ] ) ) {
					continue;
				}
				$address = class_exists( 'WP_Http' ) ? WP_Http::make_absolute_url( $found[ $name ], $url ) : $found[ $name ];
				$address = esc_url_raw( $address, array( 'http', 'https' ) );
				if ( '' !== $address && $address !== $url ) {
					return $address;
				}
			}
			return '';
		}

		/**
		 * A plain file name for a downloaded photo: the address's own name when it says something ( percent codes decoded, accents
		 * kept as letters ), else the title, else a short code.
		 *
		 * @param string $url   The address given.
		 * @param string $title What the photo is called.
		 * @param string $mime  The image's type.
		 * @return string
		 */
		public static function download_name( $url, $title = '', $mime = '' ) {
			$base  = rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
			$ext   = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
			$stem  = '' !== $ext ? substr( $base, 0, - ( strlen( $ext ) + 1 ) ) : $base;
			$stem  = preg_replace( '/^\d{2,4}px-/', '', $stem ); /* Wikimedia's thumbnail prefix */
			$plain = function ( $text ) {
				$text = remove_accents( (string) $text );
				$text = preg_replace( '/[^A-Za-z0-9]+/', '-', $text );
				$text = strtolower( trim( (string) $text, '-' ) );
				return trim( substr( $text, 0, 80 ), '-' );
			};
			$says  = function ( $text ) {
				return strlen( $text ) >= 3 && ! preg_match( '/^(unnamed|untitled|image|images|img|photo|picture|pic|download|file|default|original|thumb|thumbnail|large|medium|small|full|uc|view|edit|open|raw|export|jpeg|jpg|png|gif|webp|avif|heic|svg)(-file|-\d+)?$|^[\d-]+$|^[a-f0-9-]{16,}$/', $text );
			};
			$name  = $plain( $stem );
			if ( ! $says( $name ) ) {
				$name = $plain( $title );
			}
			if ( ! $says( $name ) ) {
				$name = 'photo-' . substr( md5( $url ), 0, 8 );
			}
			$exts = array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/gif'  => 'gif',
				'image/webp' => 'webp',
				'image/avif' => 'avif',
				'image/heic' => 'heic',
				'image/heif' => 'heif',
			);
			if ( isset( $exts[ $mime ] ) ) {
				$ext = $exts[ $mime ];
			} elseif ( '' === $ext || ! preg_match( '/^[a-z0-9]{2,5}$/', $ext ) ) {
				$ext = 'jpg';
			}
			return sanitize_file_name( $name . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext ) );
		}

		/**
		 * Set the product's images ( the gallery in product_images ) and, optionally, images per option item of slot 1
		 * ( ec_optionitemimage; use_optionitem_images follows ).
		 *
		 * @param int        $product_id Product.
		 * @param array      $images     Attachment ids or URLs, the listing image first.
		 * @param array|null $by_item    optionitem_id => images: the product's per-option images are replaced with these and
		 *                               use_optionitem_images follows ( an empty array removes them ). null ( the default )
		 *                               leaves the per-option images and use_optionitem_images as they are.
		 * @return int[]|WP_Error Attachment ids of the gallery. WP_Error when no image could be used.
		 */
		public static function set_images( $product_id, $images, $by_item = null ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, post_id, option_id_1 FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			$ids    = array();
			$errors = array();
			foreach ( (array) $images as $image ) {
				$attachment_id = self::attachment( $image, $product_id );
				if ( is_wp_error( $attachment_id ) ) {
					$errors[] = $attachment_id;
					continue;
				}
				if ( ! in_array( $attachment_id, $ids, true ) ) {
					$ids[] = $attachment_id;
				}
			}
			if ( ! $ids && $errors ) {
				return $errors[0];
			}

			$per_item = array();
			$slot_one = (int) $product->option_id_1 ? array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d', (int) $product->option_id_1 ) ) ) : array();
			foreach ( (array) $by_item as $optionitem_id => $item_images ) {
				$optionitem_id = (int) $optionitem_id;
				if ( ! in_array( $optionitem_id, $slot_one, true ) ) {
					continue;
				}
				$item_ids = array();
				foreach ( (array) $item_images as $image ) {
					$attachment_id = self::attachment( $image, $product_id );
					if ( ! is_wp_error( $attachment_id ) && ! in_array( $attachment_id, $item_ids, true ) ) {
						$item_ids[] = $attachment_id;
					}
				}
				if ( $item_ids ) {
					$per_item[ $optionitem_id ] = $item_ids;
				}
			}

			if ( null === $by_item ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET product_images = %s WHERE product_id = %d', implode( ',', $ids ), $product_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET product_images = %s, use_optionitem_images = %d WHERE product_id = %d', implode( ',', $ids ), $per_item ? 1 : 0, $product_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
				foreach ( $per_item as $optionitem_id => $item_ids ) {
					$wpdb->insert(
						'ec_optionitemimage',
						array(
							'optionitem_id'  => $optionitem_id,
							'product_id'     => $product_id,
							'product_images' => implode( ',', $item_ids ),
							'image1'         => '',
							'image2'         => '',
							'image3'         => '',
							'image4'         => '',
							'image5'         => '',
						)
					);
					wp_cache_delete( 'wpeasycart-optionitem-image1-' . $product_id . '-' . $optionitem_id, 'wpeasycart-optionitems' );
				}
			}
			/* The page's featured image, when it has none ( SEO plugins and themes read it ). */
			if ( $ids && (int) $product->post_id && function_exists( 'has_post_thumbnail' ) && 'ec_store' === get_post_type( (int) $product->post_id ) && ! has_post_thumbnail( (int) $product->post_id ) ) { /* 6.0.4: the product's store page only */
				set_post_thumbnail( (int) $product->post_id, $ids[0] );
			}
			self::flush_cache( $product_id );
			return $ids;
		}

		// ---- Categories ----.

		/**
		 * Put the product in exactly these categories.
		 *
		 * @param int   $product_id   Product.
		 * @param int[] $category_ids Categories.
		 * @return int[] The categories it is in.
		 */
		public static function set_categories( $product_id, $category_ids ) {
			global $wpdb;
			$product_id   = (int) $product_id;
			$category_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $category_ids ) ) ) );
			if ( $category_ids ) {
				$category_ids = array_map( 'intval', (array) $wpdb->get_col( 'SELECT category_id FROM ec_category WHERE category_id IN ( ' . implode( ',', $category_ids ) . ' )' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			}
			$current = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) );
			$remove  = array_diff( $current, $category_ids );
			$add     = array_diff( $category_ids, $current );
			foreach ( $remove as $category_id ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d AND category_id = %d', $product_id, $category_id ) );
			}
			foreach ( $add as $category_id ) {
				$wpdb->insert(
					'ec_categoryitem',
					array(
						'product_id'  => $product_id,
						'category_id' => $category_id,
					)
				);
			}
			if ( ( $remove || $add ) && function_exists( 'wp_set_post_tags' ) ) {
				$post_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', $product_id ) );
				if ( $post_id ) {
					$names = $category_ids ? (array) $wpdb->get_col( 'SELECT category_name FROM ec_category WHERE category_id IN ( ' . implode( ',', $category_ids ) . ' )' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					$gone  = $remove ? (array) $wpdb->get_col( 'SELECT category_name FROM ec_category WHERE category_id IN ( ' . implode( ',', array_map( 'intval', $remove ) ) . ' )' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					$tags  = array( 'product' );
					foreach ( (array) wp_get_post_tags( $post_id ) as $tag ) {
						if ( ! in_array( $tag->name, $gone, true ) ) {
							$tags[] = $tag->name;
						}
					}
					wp_set_post_tags( $post_id, array_values( array_unique( array_merge( $tags, $names ) ) ), false );
				}
			}
			self::flush_cache( $product_id );
			return $category_ids;
		}

		/**
		 * A category by name under a parent: found ( case-insensitive ), else made with its store page.
		 *
		 * @param string $name      Name.
		 * @param int    $parent_id Parent category ( 0 = top level ).
		 * @return int|WP_Error Category id.
		 */
		public static function category( $name, $parent_id = 0 ) {
			global $wpdb;
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_category', __( 'A category needs a name.', 'wp-easycart' ) );
			}
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = %d ORDER BY category_id ASC LIMIT 1', strtolower( $name ), (int) $parent_id ) );
			if ( $found ) {
				return $found;
			}
			$wpdb->insert(
				'ec_category',
				array(
					'category_name' => $name,
					'parent_id'     => (int) $parent_id,
				)
			);
			$category_id = (int) $wpdb->insert_id;
			if ( ! $category_id ) {
				return new WP_Error( 'wp_easycart_category', __( 'The category could not be saved.', 'wp-easycart' ) );
			}
			if ( function_exists( 'wp_easycart_post_sync' ) ) {
				wp_easycart_post_sync()->insert(
					'category',
					$category_id,
					array(
						'post_title'     => $name,
						'post_name'      => sanitize_title( $name ),
						'post_content'   => '[ec_store groupid="' . $category_id . '"]',
						'post_status'    => 'publish',
						'post_type'      => 'ec_store',
						'comment_status' => 'closed',
					)
				);
			}
			/* 6.0.4: the store's cached category lists are forgotten on this hook ( wpeasycart_cache_management ). */
			do_action( 'wpeasycart_category_added', $category_id );
			return $category_id;
		}

		// ---- Owned option sets: delete, duplicate, undo ----.

		/**
		 * Action wpeasycart_product_deleted: the product's own option sets go with it.
		 *
		 * @param int $product_id Product.
		 */
		public static function delete_owned_sets( $product_id ) {
			global $wpdb;
			if ( ! self::ready() || (int) $product_id <= 0 ) {
				return;
			}
			self::delete_sets( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE owner_product_id = %d', (int) $product_id ) ) );
		}

		/**
		 * Action wpeasycart_product_duplicated: the copy gets its own copies of the original's own option sets ( its slots,
		 * variant rows, per-option images and modifiers point at them ). The copy is the store's own product: it is not
		 * linked to the original's fulfillment partner, so its fulfillment_provider is cleared.
		 *
		 * @param int $new_id Copy.
		 * @param int $old_id Original.
		 */
		public static function clone_owned_sets( $new_id, $old_id ) {
			global $wpdb;
			$new_id = (int) $new_id;
			$old_id = (int) $old_id;
			if ( ! self::ready() || $new_id <= 0 || $old_id <= 0 ) {
				return;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET fulfillment_provider = '' WHERE product_id = %d", $new_id ) );
			$sets = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option WHERE owner_product_id = %d ORDER BY option_id ASC', $old_id ), ARRAY_A );
			if ( ! $sets ) {
				return;
			}
			$option_map = array();
			$item_map   = array();
			foreach ( $sets as $set ) {
				$old_option = (int) $set['option_id'];
				unset( $set['option_id'] );
				$set['owner_product_id'] = $new_id;
				$set['square_id']        = '';
				$wpdb->insert( 'ec_option', $set );
				$new_option = (int) $wpdb->insert_id;
				if ( ! $new_option ) {
					continue;
				}
				$option_map[ $old_option ] = $new_option;
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_id ASC', $old_option ), ARRAY_A ) as $item ) {
					$old_item = (int) $item['optionitem_id'];
					unset( $item['optionitem_id'] );
					$item['option_id']      = $new_option;
					$item['square_id']      = '';
					$item['stripe_plan_id'] = '';
					$wpdb->insert( 'ec_optionitem', $item );
					if ( $wpdb->insert_id ) {
						$item_map[ $old_item ] = (int) $wpdb->insert_id;
					}
				}
			}
			self::remap_product( $new_id, $option_map, $item_map );
		}

		/**
		 * Point a product's slots, variant rows, per-option images and modifiers at other option sets and items.
		 *
		 * @param int   $product_id Product.
		 * @param array $option_map Old option id => new.
		 * @param array $item_map   Old option item id => new.
		 */
		private static function remap_product( $product_id, $option_map, $item_map ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id_1, option_id_2, option_id_3, option_id_4, option_id_5 FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( $product ) {
				$slots = array();
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$option_id      = (int) $product->{ 'option_id_' . $slot };
					$slots[ $slot ] = isset( $option_map[ $option_id ] ) ? $option_map[ $option_id ] : $option_id;
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET option_id_1 = %d, option_id_2 = %d, option_id_3 = %d, option_id_4 = %d, option_id_5 = %d WHERE product_id = %d', $slots[1], $slots[2], $slots[3], $slots[4], $slots[5], $product_id ) );
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitemquantity_id, optionitem_id_1, optionitem_id_2, optionitem_id_3, optionitem_id_4, optionitem_id_5 FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) ) as $row ) {
				$new     = array();
				$changed = false;
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					$item_id      = (int) $row->{ 'optionitem_id_' . $slot };
					$new[ $slot ] = isset( $item_map[ $item_id ] ) ? $item_map[ $item_id ] : $item_id;
					$changed      = $changed || $new[ $slot ] !== $item_id;
				}
				if ( $changed ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET optionitem_id_1 = %d, optionitem_id_2 = %d, optionitem_id_3 = %d, optionitem_id_4 = %d, optionitem_id_5 = %d WHERE optionitemquantity_id = %d', $new[1], $new[2], $new[3], $new[4], $new[5], (int) $row->optionitemquantity_id ) );
				}
			}
			foreach ( $item_map as $old_item => $new_item ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemimage SET optionitem_id = %d WHERE product_id = %d AND optionitem_id = %d', $new_item, $product_id, $old_item ) );
			}
			foreach ( $option_map as $old_option => $new_option ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET option_id = %d WHERE product_id = %d AND option_id = %d', $new_option, $product_id, $old_option ) );
			}
			if ( $item_map ) {
				self::remap_logic_items( $product_id, $item_map );
			}
			if ( class_exists( 'wp_easycart_variants' ) ) {
				wp_easycart_variants::forget( $product_id );
			}
		}

		/**
		 * A product's conditional rules read the choices of the option sets it now has its own copies of: a rule's optionitem_id
		 * follows the copy ( a duplicated product's rules kept the original's choices, so they never matched ).
		 *
		 * @since 6.0.7
		 * @param int   $product_id Product.
		 * @param array $item_map   Old option item id => new.
		 */
		private static function remap_logic_items( $product_id, $item_map ) {
			global $wpdb;
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_to_product_id, conditional_logic FROM ec_option_to_product WHERE product_id = %d AND conditional_logic IS NOT NULL AND conditional_logic <> ''", $product_id ) ) as $row ) {
				$meta = json_decode( (string) $row->conditional_logic );
				if ( ! is_object( $meta ) || ! isset( $meta->rules ) || ! is_array( $meta->rules ) ) {
					continue;
				}
				$changed = false;
				foreach ( $meta->rules as $rule ) {
					if ( ! is_object( $rule ) || ! isset( $rule->optionitem_id ) || ! is_numeric( $rule->optionitem_id ) || ! isset( $item_map[ (int) $rule->optionitem_id ] ) ) {
						continue;
					}
					$new_item            = $item_map[ (int) $rule->optionitem_id ];
					$rule->optionitem_id = is_string( $rule->optionitem_id ) ? (string) $new_item : $new_item;
					$changed             = true;
				}
				if ( $changed ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_option_to_product SET conditional_logic = %s WHERE option_to_product_id = %d', wp_json_encode( $meta ), (int) $row->option_to_product_id ) );
				}
			}
		}

		/**
		 * The own option sets of these products, for the product list's Undo ( a deleted product's sets are deleted with it ).
		 *
		 * @param int[] $product_ids Products.
		 * @return array array( 'ec_option' => rows, 'ec_optionitem' => rows ).
		 */
		public static function owned_sets_snapshot( $product_ids ) {
			global $wpdb;
			$out         = array(
				'ec_option'     => array(),
				'ec_optionitem' => array(),
			);
			$product_ids = array_values( array_filter( array_map( 'intval', (array) $product_ids ) ) );
			if ( ! self::ready() || ! $product_ids ) {
				return $out;
			}
			$out['ec_option'] = (array) $wpdb->get_results( 'SELECT * FROM ec_option WHERE owner_product_id IN ( ' . implode( ',', $product_ids ) . ' )', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			$option_ids       = array();
			foreach ( $out['ec_option'] as $option ) {
				$option_ids[] = (int) $option['option_id'];
			}
			if ( $option_ids ) {
				$out['ec_optionitem'] = (array) $wpdb->get_results( 'SELECT * FROM ec_optionitem WHERE option_id IN ( ' . implode( ',', $option_ids ) . ' )', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			}
			return $out;
		}

		/**
		 * Put back option sets from owned_sets_snapshot() ( with their ids ) for the products that were restored.
		 *
		 * @param array $snapshot    From owned_sets_snapshot().
		 * @param int[] $product_ids Products restored.
		 */
		public static function restore_owned_sets( $snapshot, $product_ids ) {
			global $wpdb;
			if ( ! self::ready() || ! is_array( $snapshot ) || empty( $snapshot['ec_option'] ) ) {
				return;
			}
			$back    = array_flip( array_map( 'intval', (array) $product_ids ) );
			$options = array();
			foreach ( (array) $snapshot['ec_option'] as $option ) {
				if ( isset( $back[ (int) $option['owner_product_id'] ] ) && ! $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE option_id = %d', (int) $option['option_id'] ) ) ) {
					$wpdb->insert( 'ec_option', $option );
					$options[ (int) $option['option_id'] ] = true;
				}
			}
			foreach ( isset( $snapshot['ec_optionitem'] ) ? (array) $snapshot['ec_optionitem'] : array() as $item ) {
				if ( isset( $options[ (int) $item['option_id'] ] ) ) {
					$wpdb->insert( 'ec_optionitem', $item );
				}
			}
		}

		// ---- A product's whole setup, for Undo ( 6.0.7, AI assistants ) ----.

		/** The ec_product columns setup_snapshot() keeps. */
		const SETUP_COLUMNS = array( 'option_id_1', 'option_id_2', 'option_id_3', 'option_id_4', 'option_id_5', 'use_advanced_optionset', 'use_both_option_types', 'use_optionitem_quantity_tracking', 'use_optionitem_images', 'show_stock_quantity', 'stock_quantity', 'manufacturer_id', 'product_images', 'image1', 'image2', 'image3', 'image4', 'image5' );

		/**
		 * Everything that makes up a product's setup beyond its own fields: its slots and option switches, its own option sets with
		 * their choices, the modifiers linked to it, its variations, photos per choice, gallery, brand and categories.
		 *
		 * @since 6.0.7
		 * @param int $product_id Product.
		 * @return array|null null when the product is gone.
		 */
		public static function setup_snapshot( $product_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ), ARRAY_A );
			if ( ! $product ) {
				return null;
			}
			$out = array(
				'product'               => array_intersect_key( $product, array_flip( self::SETUP_COLUMNS ) ),
				'ec_option'             => array(),
				'ec_optionitem'         => array(),
				'ec_option_to_product'  => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option_to_product WHERE product_id = %d ORDER BY option_to_product_id ASC', $product_id ), ARRAY_A ),
				'ec_optionitemquantity' => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d ORDER BY optionitemquantity_id ASC', $product_id ), ARRAY_A ),
				'ec_optionitemimage'    => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemimage WHERE product_id = %d ORDER BY optionitemimage_id ASC', $product_id ), ARRAY_A ),
				'categories'            => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d ORDER BY category_id ASC', $product_id ) ) ),
			);
			if ( self::ready() ) {
				$out['ec_option'] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_option WHERE owner_product_id = %d ORDER BY option_id ASC', $product_id ), ARRAY_A );
				$ids              = array_map( 'intval', wp_list_pluck( $out['ec_option'], 'option_id' ) );
				if ( $ids ) {
					$out['ec_optionitem'] = (array) $wpdb->get_results( 'SELECT * FROM ec_optionitem WHERE option_id IN ( ' . implode( ',', $ids ) . ' ) ORDER BY optionitem_id ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				}
			}
			return $out;
		}

		/**
		 * What a setup_snapshot() says, as one string ( an Undo checks nothing changed since ).
		 *
		 * @since 6.0.7
		 * @param array|null $snapshot Snapshot.
		 * @return string
		 */
		public static function setup_signature( $snapshot ) {
			return md5( (string) wp_json_encode( $snapshot ) );
		}

		/**
		 * Put a product's setup back as setup_snapshot() kept it: its own option sets and choices ( with their ids, so variations and
		 * orders still name them; sets and choices made since are deleted ), the modifiers linked to it, its variations, photos per
		 * choice, the product's columns and its categories. Shared option sets are never changed ( setup_snapshot() keeps none ).
		 *
		 * @since 6.0.7
		 * @param int   $product_id Product.
		 * @param array $snapshot   From setup_snapshot().
		 * @return true|WP_Error
		 */
		public static function restore_setup( $product_id, $snapshot ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( ! is_array( $snapshot ) || empty( $snapshot['product'] ) ) {
				return new WP_Error( 'wp_easycart_setup_snapshot', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
			}
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_product', __( 'Product not found.', 'wp-easycart' ) );
			}
			$rows = function ( $key ) use ( $snapshot ) {
				return isset( $snapshot[ $key ] ) ? (array) $snapshot[ $key ] : array();
			};
			if ( self::ready() ) {
				$kept = array();
				foreach ( $rows( 'ec_option' ) as $option ) {
					$kept[ (int) $option['option_id'] ] = $option;
				}
				$now  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE owner_product_id = %d', $product_id ) ) );
				$gone = array_diff( $now, array_keys( $kept ) );
				if ( $gone ) {
					self::delete_sets( $gone );
				}
				foreach ( $kept as $option_id => $option ) {
					if ( $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE option_id = %d', $option_id ) ) ) {
						$wpdb->update( 'ec_option', $option, array( 'option_id' => $option_id ) );
					} else {
						$wpdb->insert( 'ec_option', $option );
					}
					wp_cache_delete( 'wpeasycart-option-' . $option_id, 'wpeasycart-options' );
					wp_cache_delete( 'wpeasycart-optionset-optionitems-' . $option_id, 'wpeasycart-options' );
				}
				if ( $kept ) {
					$items = array();
					foreach ( $rows( 'ec_optionitem' ) as $item ) {
						$items[ (int) $item['optionitem_id'] ] = $item;
					}
					$in    = implode( ',', array_map( 'intval', array_keys( $kept ) ) );
					$extra = array_diff( array_map( 'intval', (array) $wpdb->get_col( "SELECT optionitem_id FROM ec_optionitem WHERE option_id IN ( $in )" ) ), array_keys( $items ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of integers.
					if ( $extra ) {
						$wpdb->query( 'DELETE FROM ec_optionitem WHERE optionitem_id IN ( ' . implode( ',', $extra ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
					}
					foreach ( $items as $item_id => $item ) {
						if ( $wpdb->get_var( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE optionitem_id = %d', $item_id ) ) ) {
							$wpdb->update( 'ec_optionitem', $item, array( 'optionitem_id' => $item_id ) );
						} else {
							$wpdb->insert( 'ec_optionitem', $item );
						}
						wp_cache_delete( 'wpeasycart-optionitem-' . $item_id, 'wpeasycart-optionitems' );
					}
				}
			}
			foreach ( array( 'ec_option_to_product', 'ec_optionitemquantity', 'ec_optionitemimage' ) as $table ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed table name.
				foreach ( $rows( $table ) as $row ) {
					$wpdb->insert( $table, $row );
				}
			}
			$columns = array_intersect_key( (array) $snapshot['product'], array_flip( self::SETUP_COLUMNS ) );
			if ( $columns ) {
				$wpdb->update( 'ec_product', $columns, array( 'product_id' => $product_id ) );
			}
			if ( isset( $snapshot['categories'] ) ) {
				self::set_categories( $product_id, (array) $snapshot['categories'] );
			}
			if ( class_exists( 'wp_easycart_variants' ) && method_exists( 'wp_easycart_variants', 'forget' ) ) {
				wp_easycart_variants::forget( $product_id );
			}
			self::flush_cache( $product_id );
			self::updated( $product_id );
			return true;
		}
	}

	wp_easycart_product_writer::init();

endif;

require_once __DIR__ . '/class-wp-easycart-product-lock.php';
