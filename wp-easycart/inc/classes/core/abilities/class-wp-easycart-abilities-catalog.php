<?php
/**
 * WP EasyCart — the catalog abilities for AI assistants ( 6.0.7, Phase 2 ): find products with what can be changed on them, change
 * up to 50 at a time ( previewed first, listed in Recent changes with Undo ), and bring a store across with the importer.
 *
 * Product changes go through wp_easycart_product_writer::save() ( the product hooks fire, the store page and the price history
 * follow ) and never touch a field a service manages ( wp_easycart_product_lock: Square, a fulfillment partner, a plan group ). Each
 * changed field is a settings history row of kind product_field ( key product:<id>:<column> ), which Undo puts back while the field
 * still holds what the assistant wrote.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_catalog' ) ) :

	/**
	 * The catalog abilities.
	 */
	class wp_easycart_abilities_catalog {

		/** Products one change may touch. */
		const MAX_PRODUCTS = 50;

		/** Seconds an import or undo works in one call. */
		const IMPORT_SECONDS = 20;

		/**
		 * Hook Undo for product changes ( Recent changes, undo-change ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_product_field', array( __CLASS__, 'undo_field' ), 10, 2 );
		}

		/**
		 * What an assistant may change: input key => column, label, lock field, type.
		 *
		 * @return array
		 */
		public static function fields() {
			return array(
				'title'             => array( 'title', __( 'Title', 'wp-easycart' ), 'title', 'text' ),
				'sku'               => array( 'model_number', __( 'SKU', 'wp-easycart' ), 'sku', 'text' ),
				'price'             => array( 'price', __( 'Price', 'wp-easycart' ), 'price', 'money' ),
				'compare_at_price'  => array( 'list_price', __( 'Compare-at price', 'wp-easycart' ), 'list_price', 'money' ),
				'cost'              => array( 'product_cost', __( 'Cost', 'wp-easycart' ), '', 'money' ),
				'stock'             => array( 'stock_quantity', __( 'Stock', 'wp-easycart' ), 'stock', 'int' ),
				'weight'            => array( 'weight', __( 'Weight', 'wp-easycart' ), 'weight', 'number' ),
				'active'            => array( 'activate_in_store', __( 'Active', 'wp-easycart' ), '', 'flag' ),
				'taxable'           => array( 'is_taxable', __( 'Charged tax', 'wp-easycart' ), '', 'yesno' ),
				'description'       => array( 'description', __( 'Description', 'wp-easycart' ), 'description', 'html' ),
				'short_description' => array( 'short_description', __( 'Short description', 'wp-easycart' ), 'description', 'html' ),
				'specifications'    => array( 'specifications', __( 'Specifications', 'wp-easycart' ), 'description', 'specs' ),
				'seo_description'   => array( 'seo_description', __( 'Search engine description', 'wp-easycart' ), '', 'text' ),
			);
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$products = array( 'wpec_products' );
			$change   = array(
				'type'       => 'object',
				'properties' => array(
					'product_id'        => array( 'type' => 'integer' ),
					'find_sku'          => array(
						'type'        => 'string',
						'description' => 'The product\'s SKU, when its product_id is not known.',
					),
					'title'             => array( 'type' => 'string' ),
					'sku'               => array(
						'type'        => 'string',
						'description' => 'A new SKU ( letters, numbers, dashes, underscores, dots, slashes; unique ).',
					),
					'price'             => array( 'type' => 'number' ),
					'compare_at_price'  => array(
						'type'        => 'number',
						'description' => 'The struck-through price a sale is compared with; 0 for none.',
					),
					'cost'              => array( 'type' => 'number' ),
					'stock'             => array(
						'type'        => 'integer',
						'description' => 'Units in stock, for a product that counts its stock as a whole ( not per variation ).',
					),
					'weight'            => array( 'type' => 'number' ),
					'active'            => array(
						'type'        => 'boolean',
						'description' => 'Shown in the store ( true ) or a draft ( false ).',
					),
					'taxable'           => array(
						'type'        => 'boolean',
						'description' => 'Whether sales tax ( or VAT ) is charged on it: false for something the store\'s state or country doesn\'t tax, such as food in many US states.',
					),
					'description'       => array(
						'type'        => 'string',
						'description' => 'Plain text or simple HTML.',
					),
					'short_description' => array( 'type' => 'string' ),
					'specifications'    => array(
						'type'        => 'string',
						'description' => 'The Specifications tab: one "Label: value" per line, such as tasting notes, roast, origin, process ( empty hides the tab ).',
					),
					'seo_description'   => array( 'type' => 'string' ),
				),
			);
			return array(
				'list-products'           => array(
					'label'       => __( 'List products', 'wp-easycart' ),
					'description' => 'Products with what an assistant can change on them: id, title, SKU, price, compare-at price, cost, stock, weight, active, and the fields a service such as Square manages ( locked ). Filter by words, a category or stock; 50 at a time with offset.',
					'category'    => 'wp-easycart-catalog',
					'caps'        => $products,
					'input'       => array(
						'search'      => array( 'type' => 'string' ),
						'category_id' => array( 'type' => 'integer' ),
						'stock'       => array(
							'type'        => 'string',
							'description' => 'low ( 5 or fewer ), out, or all.',
						),
						'active'      => array(
							'type'        => 'string',
							'description' => 'active, drafts or all ( default ).',
						),
						'offset'      => array( 'type' => 'integer' ),
					),
					'callback'    => array( __CLASS__, 'list_products' ),
				),
				'preview-product-changes' => array(
					'label'       => __( 'Preview product changes', 'wp-easycart' ),
					'description' => 'Check changes to up to 50 products before making them ( new prices, a sale\'s compare-at prices, stock counts, titles, descriptions, whether tax is charged, active or draft ). Answers each product\'s changes as before → after, anything refused and why, and a plan_id for update-products. Work out the new values yourself ( 10% off = price × 0.9 ).',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'preview',
					'caps'        => $products,
					'input'       => array(
						'changes' => array(
							'type'  => 'array',
							'items' => $change,
						),
					),
					'required'    => array( 'changes' ),
					'callback'    => array( __CLASS__, 'preview_changes' ),
				),
				'update-products'         => array(
					'label'       => __( 'Update products', 'wp-easycart' ),
					'description' => 'Make the product changes a preview-product-changes plan_id holds. They are listed in Recent changes with Undo ( undo-change with the batch this answers ).',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'plan_id' => array( 'type' => 'string' ),
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_products' ),
				),
				'get-import-sources'      => array(
					'label'       => __( 'Get import sources', 'wp-easycart' ),
					'description' => 'Where products can be brought across from ( WooCommerce on this site, a connected Square account ): what each holds, what can come across, the choices, an import that is running and the last runs ( to undo one ).',
					'category'    => 'wp-easycart-catalog',
					'caps'        => $products,
					'callback'    => array( __CLASS__, 'import_sources' ),
				),
				'start-import'            => array(
					'label'       => __( 'Start an import', 'wp-easycart' ),
					'description' => 'Bring products across from a source ( see get-import-sources ). Try a trial of 10 products first ( trial true ). Works for about 20 seconds; call continue-import until it is done. Every product it made can be removed with undo-import.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'source'   => array( 'type' => 'string' ),
						'entities' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'What to bring across ( products, reviews … ); the source\'s defaults when left out.',
						),
						'choices'  => array(
							'type'        => 'object',
							'description' => 'The source\'s choices by key ( see get-import-sources ); defaults when left out.',
						),
						'trial'    => array( 'type' => 'boolean' ),
					),
					'required'    => array( 'source' ),
					'callback'    => array( __CLASS__, 'start_import' ),
				),
				'continue-import'         => array(
					'label'       => __( 'Continue the import', 'wp-easycart' ),
					'description' => 'Work on the running import for about 20 seconds more and say where it stands ( WP-Cron also finishes it ). Call again until status is done.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'idempotent'  => true,
					'caps'        => $products,
					'callback'    => array( __CLASS__, 'continue_import' ),
				),
				'undo-import'             => array(
					'label'       => __( 'Undo an import', 'wp-easycart' ),
					'description' => 'Remove what an import run made ( products, categories, brands, reviews; and the trial a full run followed ). Products it only updated stay. Works for about 20 seconds; call again while left is above 0.',
					'category'    => 'wp-easycart-catalog',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $products,
					'input'       => array(
						'run_id' => array( 'type' => 'integer' ),
					),
					'required'    => array( 'run_id' ),
					'callback'    => array( __CLASS__, 'undo_import' ),
				),
			);
		}

		/* ---- Products ---- */

		/**
		 * A product as an assistant reads it.
		 *
		 * @param object $row ec_product row.
		 * @return array
		 */
		private static function product_out( $row ) {
			$locked = class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::locked_fields( $row ) : array();
			$by     = class_exists( 'wp_easycart_product_lock' ) && $locked ? wp_easycart_product_lock::managed_by( $row ) : '';
			$keys   = array();
			foreach ( self::fields() as $key => $field ) {
				if ( '' !== $field[2] && in_array( $field[2], $locked, true ) ) {
					$keys[] = $key;
				}
			}
			if ( ! empty( $row->use_optionitem_quantity_tracking ) ) {
				$keys[] = 'stock';
			}
			return array(
				'product_id'       => (int) $row->product_id,
				'title'            => wp_easycart_abilities_setup::text( $row->title ),
				'sku'              => (string) $row->model_number,
				'price'            => (float) $row->price,
				'compare_at_price' => (float) $row->list_price,
				'cost'             => isset( $row->product_cost ) ? (float) $row->product_cost : 0.0,
				'stock'            => ! empty( $row->show_stock_quantity ) ? ( ! empty( $row->use_optionitem_quantity_tracking ) ? 'per variation' : (int) $row->stock_quantity ) : 'not counted',
				'weight'           => (float) $row->weight,
				'active'           => ! empty( $row->activate_in_store ),
				'taxable'          => ! empty( $row->is_taxable ),
				'locked'           => array_values( array_unique( $keys ) ),
				'managed_by'       => is_string( $by ) && '' !== $by && class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_abilities_setup::text( wp_easycart_product_lock::label( $by ) ) : '',
				'edit_url'         => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . (int) $row->product_id . '&ec_admin_form_action=edit' ),
			);
		}

		/**
		 * Products to change.
		 *
		 * @param array $in search, category_id, stock, active, offset.
		 * @return array
		 */
		public static function list_products( $in ) {
			global $wpdb;
			$where = array( '1=1' );
			if ( function_exists( 'wp_easycart_product_draft_sql' ) ) {
				$where[] = '1=1' . wp_easycart_product_draft_sql( 'p' );
			}
			$search = isset( $in['search'] ) ? trim( sanitize_text_field( (string) $in['search'] ) ) : '';
			if ( '' !== $search ) {
				$like    = '%' . $wpdb->esc_like( $search ) . '%';
				$where[] = $wpdb->prepare( '( p.title LIKE %s OR p.model_number LIKE %s )', $like, $like );
			}
			if ( ! empty( $in['category_id'] ) ) {
				$where[] = $wpdb->prepare( 'p.product_id IN ( SELECT product_id FROM ec_categoryitem WHERE category_id = %d )', (int) $in['category_id'] );
			}
			$stock = isset( $in['stock'] ) ? sanitize_key( (string) $in['stock'] ) : 'all';
			if ( 'low' === $stock ) {
				$where[] = 'p.show_stock_quantity = 1 AND p.stock_quantity <= 5';
			} elseif ( 'out' === $stock ) {
				$where[] = 'p.show_stock_quantity = 1 AND p.stock_quantity <= 0';
			}
			$active = isset( $in['active'] ) ? sanitize_key( (string) $in['active'] ) : 'all';
			if ( 'active' === $active ) {
				$where[] = 'p.activate_in_store = 1';
			} elseif ( 'drafts' === $active ) {
				$where[] = 'p.activate_in_store = 0';
			}
			$offset = isset( $in['offset'] ) ? max( 0, (int) $in['offset'] ) : 0;
			$sql    = implode( ' AND ', $where );
			$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product p WHERE {$sql}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- each part is prepared above.
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT p.* FROM ec_product p WHERE {$sql} ORDER BY p.title, p.product_id LIMIT %d, %d", $offset, self::MAX_PRODUCTS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- each part is prepared above.
			$out    = array();
			foreach ( (array) $rows as $row ) {
				$out[] = self::product_out( $row );
			}
			return wp_easycart_abilities::answer(
				/* translators: 1: products shown, 2: products found */
				sprintf( _n( '%1$d of %2$d product.', '%1$d of %2$d products.', $total, 'wp-easycart' ), count( $out ), $total ),
				array(
					'products'    => $out,
					'total'       => $total,
					'next_offset' => ( $offset + count( $out ) < $total ) ? $offset + count( $out ) : null,
				)
			);
		}

		/**
		 * A field's value as people read it.
		 *
		 * @param string $type  Type.
		 * @param mixed  $value Value.
		 * @return string
		 */
		private static function shown( $type, $value ) {
			if ( 'money' === $type ) {
				return wp_easycart_abilities::money( $value );
			}
			if ( 'flag' === $type ) {
				return $value ? __( 'Active', 'wp-easycart' ) : __( 'Draft', 'wp-easycart' );
			}
			if ( 'yesno' === $type ) {
				return $value ? __( 'Yes', 'wp-easycart' ) : __( 'No', 'wp-easycart' );
			}
			if ( 'html' === $type || 'specs' === $type ) {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/<br\s*\/?>|<\/(p|div|li|h[1-6])>/i', ' ', (string) $value ) ) ) );
				return strlen( $text ) > 80 ? substr( $text, 0, 77 ) . '…' : $text;
			}
			return (string) $value;
		}

		/**
		 * A value as the column stores it.
		 *
		 * @param string $type  Type.
		 * @param mixed  $value Value.
		 * @return mixed
		 */
		private static function stored( $type, $value ) {
			switch ( $type ) {
				case 'money':
				case 'number':
					return round( max( 0, (float) $value ), 'money' === $type ? 2 : 3 );
				case 'int':
					return (int) $value;
				case 'flag':
				case 'yesno':
					return ( empty( $value ) || '0' === (string) $value || 'false' === (string) $value ) ? 0 : 1;
				case 'specs':
					// Plain "Label: value" lines become the list the product editor's Write with AI makes.
					$value = (string) $value;
					if ( wp_strip_all_tags( $value ) === $value && class_exists( 'wp_easycart_admin_ai' ) ) {
						$value = wp_easycart_admin_ai::html( $value, 'specifications' );
					}
					return function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( $value ) : wp_kses_post( $value );
				case 'html':
					$value = (string) $value;
					if ( wp_strip_all_tags( $value ) === $value && class_exists( 'wp_easycart_admin_product_builder' ) && method_exists( 'wp_easycart_admin_product_builder', 'description_html' ) ) {
						$value = wp_easycart_admin_product_builder::description_html( $value );
					}
					return function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( $value ) : wp_kses_post( $value );
				default:
					return sanitize_text_field( (string) $value );
			}
		}

		/**
		 * Work out a list of product changes.
		 *
		 * @param array $changes Changes.
		 * @return array|WP_Error products ( product_id => changes ), refused, shown.
		 */
		private static function plan( $changes ) {
			global $wpdb;
			$changes = array_values( (array) $changes );
			if ( ! $changes ) {
				return new WP_Error( 'wp_easycart_products_none', __( 'Give at least one product change.', 'wp-easycart' ) );
			}
			if ( count( $changes ) > self::MAX_PRODUCTS ) {
				/* translators: %d: products */
				return new WP_Error( 'wp_easycart_products_many', sprintf( __( 'Change at most %d products at a time.', 'wp-easycart' ), self::MAX_PRODUCTS ) );
			}
			$fields  = self::fields();
			$plan    = array();
			$refused = array();
			$shown   = array();
			foreach ( $changes as $index => $change ) {
				$change = (array) $change;
				$row    = null;
				if ( ! empty( $change['product_id'] ) ) {
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $change['product_id'] ) );
				} elseif ( ! empty( $change['find_sku'] ) ) {
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE model_number = %s', sanitize_text_field( (string) $change['find_sku'] ) ) );
				}
				if ( ! $row ) {
					$refused[] = array(
						'change' => $index,
						'why'    => __( 'No product has that product_id or SKU.', 'wp-easycart' ),
					);
					continue;
				}
				$id     = (int) $row->product_id;
				$locked = class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::locked_fields( $row ) : array();
				/* 6.0.7: a field update-products doesn't change is refused, never ignored ( "Nothing would change" read as done ). */
				foreach ( array_diff( array_keys( $change ), array_keys( $fields ), array( 'product_id', 'find_sku' ) ) as $unknown ) {
					$refused[] = array(
						'product_id' => $id,
						'field'      => (string) $unknown,
						/* translators: %s: the fields update-products changes */
						'why'        => sprintf( __( 'update-products doesn’t change that. It changes: %s. Options, variations, photos and categories are in preview-product-setup.', 'wp-easycart' ), implode( ', ', array_keys( $fields ) ) ),
					);
				}
				foreach ( $fields as $key => $field ) {
					if ( ! array_key_exists( $key, $change ) ) {
						continue;
					}
					list( $column, $label, $lock, $type ) = $field;
					$why                                  = '';
					if ( '' !== $lock && in_array( $lock, $locked, true ) ) {
						$why = wp_strip_all_tags( wp_easycart_product_lock::message( $row ) );
					} elseif ( 'stock' === $key && ! empty( $row->use_optionitem_quantity_tracking ) ) {
						$why = __( 'This product counts stock per variation; change it on the product’s variations.', 'wp-easycart' );
					} elseif ( 'stock' === $key && empty( $row->show_stock_quantity ) ) {
						$why = __( 'This product doesn’t count its stock. Switch Track stock on in the product editor first.', 'wp-easycart' );
					} elseif ( 'title' === $key && '' === trim( (string) $change[ $key ] ) ) {
						$why = __( 'A product needs a title.', 'wp-easycart' );
					} elseif ( 'sku' === $key ) {
						$sku = preg_replace( '/[^A-Za-z0-9\-_\/.]/', '', str_replace( ' ', '-', sanitize_text_field( (string) $change[ $key ] ) ) );
						if ( '' === $sku ) {
							$why = __( 'The SKU can only use letters, numbers, dashes, underscores, dots and slashes.', 'wp-easycart' );
						} elseif ( $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d', $sku, $id ) ) ) {
							/* translators: %s: SKU */
							$why = sprintf( __( 'Another product already uses the SKU %s.', 'wp-easycart' ), $sku );
						}
					} elseif ( in_array( $type, array( 'money', 'number' ), true ) && ( ! is_numeric( $change[ $key ] ) || (float) $change[ $key ] < 0 ) ) {
						$why = __( 'It needs a number of 0 or more.', 'wp-easycart' );
					}
					if ( '' !== $why ) {
						$refused[] = array(
							'product_id' => $id,
							'field'      => $key,
							'why'        => $why,
						);
						continue;
					}
					$new = ( 'sku' === $key ) ? $sku : self::stored( $type, $change[ $key ] );
					$old = isset( $row->{$column} ) ? $row->{$column} : '';
					if ( wp_easycart_settings_history::same( $old, $new ) || ( in_array( $type, array( 'money', 'number', 'int' ), true ) && abs( (float) $old - (float) $new ) < 0.0005 ) ) {
						continue;
					}
					$plan[ $id ][ $key ] = array(
						'column' => $column,
						'old'    => $old,
						'new'    => $new,
					);
					$shown[]             = array(
						'product_id' => $id,
						'product'    => wp_easycart_abilities_setup::text( $row->title ),
						'field'      => $label,
						'from'       => self::shown( $type, $old ),
						'to'         => self::shown( $type, $new ),
					);
				}
			}
			return array(
				'products' => $plan,
				'refused'  => $refused,
				'shown'    => $shown,
			);
		}

		/**
		 * Preview product changes.
		 *
		 * @param array $in changes.
		 * @return array|WP_Error
		 */
		public static function preview_changes( $in ) {
			$plan = self::plan( isset( $in['changes'] ) ? $in['changes'] : array() );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data = array(
				'changes' => $plan['shown'],
				'refused' => $plan['refused'],
			);
			if ( ! $plan['products'] ) {
				return wp_easycart_abilities::answer( __( 'Nothing would change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'products', array( 'changes' => $in['changes'] ), wp_easycart_abilities::fingerprint( $plan['products'] ) );
			return wp_easycart_abilities::answer(
				/* translators: 1: changes, 2: products */
				sprintf( _n( '%1$d changes to %2$d product. Show them to the store owner, then call update-products with the plan_id.', '%1$d changes to %2$d products. Show them to the store owner, then call update-products with the plan_id.', count( $plan['products'] ), 'wp-easycart' ), count( $plan['shown'] ), count( $plan['products'] ) ),
				$data
			);
		}

		/**
		 * Make a previewed plan's changes.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_products( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'products' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan( $saved['args']['changes'] );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( wp_easycart_abilities::fingerprint( $plan['products'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'These products changed since the preview. Run preview-product-changes again.', 'wp-easycart' ) );
			}
			$done   = array();
			$failed = array();
			foreach ( $plan['products'] as $product_id => $fields ) {
				$result = self::write( $product_id, $fields );
				if ( is_wp_error( $result ) ) {
					$failed[] = array(
						'product_id' => $product_id,
						'why'        => $result->get_error_message(),
					);
					continue;
				}
				$done[] = $product_id;
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			return wp_easycart_abilities::answer(
				/* translators: %d: products */
				sprintf( _n( 'Changed %d product. Recent changes lists it with Undo.', 'Changed %d products. Recent changes lists them with Undo.', count( $done ), 'wp-easycart' ), count( $done ) ),
				array(
					'changed' => $done,
					'failed'  => $failed,
					'refused' => $plan['refused'],
					'batch'   => $batch,
				),
				array( __( 'Recent changes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home#ecsu_history' ) )
			);
		}

		/**
		 * Write a product's fields and note them for the history.
		 *
		 * @param int   $product_id Product.
		 * @param array $fields     key => column, old, new.
		 * @param bool  $note       Note them in the settings history.
		 * @return int|WP_Error
		 */
		private static function write( $product_id, $fields, $note = true ) {
			global $wpdb;
			$map  = array(
				'title'             => 'title',
				'sku'               => 'model_number',
				'price'             => 'price',
				'compare_at_price'  => 'list_price',
				'cost'              => 'product_cost',
				'stock'             => 'stock_quantity',
				'weight'            => 'weight',
				'active'            => 'activate_in_store',
				'taxable'           => 'is_taxable',
				'description'       => 'description',
				'short_description' => 'short_description',
				'specifications'    => 'specifications',
				'seo_description'   => 'seo_description',
			);
			$data = array( 'product_id' => (int) $product_id );
			foreach ( $fields as $key => $change ) {
				$data[ $map[ $key ] ] = $change['new'];
			}
			if ( isset( $fields['specifications'] ) ) {
				/* The product page shows its Specifications tab while there are some. */
				$data['extra']['use_specifications'] = '' !== trim( wp_strip_all_tags( (string) $fields['specifications']['new'] ) ) ? 1 : 0;
			}
			$title  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $product_id ) );
			$result = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( isset( $fields['stock'] ) ) {
				/** This action is documented in admin/inc/wp_easycart_admin_inventory.php */
				do_action(
					'wpeasycart_inventory_stock_changed',
					array(
						'product_id'            => (int) $product_id,
						'optionitemquantity_id' => 0,
						'old_quantity'          => (int) $fields['stock']['old'],
						'new_quantity'          => (int) $fields['stock']['new'],
						'delta'                 => (int) $fields['stock']['new'] - (int) $fields['stock']['old'],
						'reason'                => 'manual-set',
						'source'                => 'manual-set',
						'note'                  => __( 'AI assistant', 'wp-easycart' ),
						'user_id'               => get_current_user_id(),
					)
				);
			}
			if ( $note && class_exists( 'wp_easycart_settings_history' ) ) {
				$labels = self::fields();
				foreach ( $fields as $key => $change ) {
					wp_easycart_settings_history::note(
						array(
							'kind'     => 'product_field',
							'page'     => '',
							'key'      => 'product:' . (int) $product_id . ':' . $key,
							/* translators: 1: product title, 2: field */
							'label'    => sprintf( __( '%1$s: %2$s', 'wp-easycart' ), wp_easycart_abilities_setup::text( $title ), $labels[ $key ][1] ),
							'old'      => $change['old'],
							'new'      => $change['new'],
							'old_text' => self::shown( $labels[ $key ][3], $change['old'] ),
							'new_text' => self::shown( $labels[ $key ][3], $change['new'] ),
						)
					);
				}
			}
			return (int) $result;
		}

		/**
		 * Put a product field back ( filter wp_easycart_settings_history_undo_product_field ): only while it still holds what was
		 * written and no service manages it now.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_field( $result, $row ) {
			global $wpdb;
			if ( ! preg_match( '/^product:(\d+):([a-z_]+)$/', (string) $row->setting_key, $m ) ) {
				return $result;
			}
			$fields = self::fields();
			$key    = $m[2];
			if ( ! isset( $fields[ $key ] ) ) {
				return $result;
			}
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $m[1] ) );
			if ( ! $product ) {
				return new WP_Error( 'gone', __( 'The product was deleted.', 'wp-easycart' ) );
			}
			list( $column, , $lock, $type ) = $fields[ $key ];
			if ( '' !== $lock && class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, $lock ) ) {
				return new WP_Error( 'locked', __( 'A service manages it now.', 'wp-easycart' ) );
			}
			$old = json_decode( (string) $row->old_value, true );
			$new = json_decode( (string) $row->new_value, true );
			$old = is_array( $old ) && array_key_exists( 'v', $old ) ? $old['v'] : null;
			$new = is_array( $new ) && array_key_exists( 'v', $new ) ? $new['v'] : null;
			$now = isset( $product->{$column} ) ? $product->{$column} : null;
			$num = in_array( $type, array( 'money', 'number', 'int', 'flag', 'yesno' ), true );
			if ( $num ? abs( (float) $now - (float) $new ) >= 0.0005 : ! wp_easycart_settings_history::same( $now, $new ) ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$written = self::write(
				(int) $product->product_id,
				array(
					$key => array(
						'column' => $column,
						'old'    => $now,
						'new'    => $old,
					),
				),
				false
			);
			return is_wp_error( $written ) ? $written : true;
		}

		/* ---- Imports ---- */

		/**
		 * A job as an assistant reads it.
		 *
		 * @param array|null $job Job.
		 * @return array|null
		 */
		private static function job_out( $job ) {
			if ( ! is_array( $job ) ) {
				return null;
			}
			$phases = array();
			foreach ( (array) $job['phases'] as $phase ) {
				$phases[] = array(
					'step'  => wp_easycart_abilities_setup::text( $phase['label'] ),
					'done'  => (int) $phase['done'],
					'total' => (int) $phase['total'],
					'state' => (string) $phase['state'],
				);
			}
			return array(
				'run_id' => (int) $job['id'],
				'source' => wp_easycart_abilities_setup::text( $job['label'] ),
				'trial'  => ! empty( $job['trial'] ),
				'status' => (string) $job['status'],
				'steps'  => $phases,
				'counts' => (array) $job['counts'],
				'error'  => wp_easycart_abilities_setup::text( isset( $job['error'] ) ? $job['error'] : '' ),
			);
		}

		/** The Import page. */
		private static function import_url() {
			return class_exists( 'wp_easycart_admin_import' ) ? wp_easycart_admin_import::url() : admin_url( 'admin.php?page=wp-easycart-products&subpage=import' );
		}

		/**
		 * The sources, the running job and the last runs.
		 *
		 * @return array|WP_Error
		 */
		public static function import_sources() {
			if ( ! class_exists( 'wp_easycart_import' ) || ! wp_easycart_import::ready() ) {
				return new WP_Error( 'wp_easycart_import_update', __( 'The importer needs WP EasyCart’s database update first ( Store Status ).', 'wp-easycart' ) );
			}
			$sources = array();
			foreach ( wp_easycart_import::sources() as $id => $source ) {
				$detect   = $source->detect();
				$entities = array();
				foreach ( $source->entities( $detect ) as $key => $entity ) {
					$entities[] = array(
						'key'       => $key,
						'label'     => wp_easycart_abilities_setup::text( $entity['label'] ),
						'count'     => isset( $entity['count'] ) ? (int) $entity['count'] : null,
						'available' => ! empty( $entity['available'] ),
						'default'   => ! empty( $entity['default'] ),
					);
				}
				$choices = array();
				foreach ( $source->fields( $detect ) as $key => $field ) {
					$choices[ $key ] = array(
						'label'   => wp_easycart_abilities_setup::text( $field['label'] ),
						'type'    => (string) $field['type'],
						'options' => isset( $field['options'] ) ? array_map( array( 'wp_easycart_abilities_setup', 'text' ), (array) $field['options'] ) : array(),
						'default' => $field['default'],
					);
				}
				$sources[] = array(
					'source'    => $id,
					'label'     => wp_easycart_abilities_setup::text( $source->label() ),
					'available' => ! empty( $detect['available'] ),
					'status'    => wp_easycart_abilities_setup::text( isset( $detect['status'] ) ? $detect['status'] : '' ),
					'entities'  => $entities,
					'choices'   => $choices,
				);
			}
			$runs = array();
			foreach ( array_slice( wp_easycart_import::runs(), 0, 5, true ) as $run ) {
				$runs[] = array(
					'run_id'  => (int) $run['id'],
					'source'  => wp_easycart_abilities_setup::text( $run['label'] ),
					'trial'   => ! empty( $run['trial'] ),
					'status'  => (string) $run['status'],
					'counts'  => (array) $run['counts'],
					'started' => gmdate( 'Y-m-d H:i', (int) $run['started'] ) . ' UTC',
				);
			}
			return wp_easycart_abilities::answer(
				__( 'Start with a trial of 10 products; Square needs connecting first in Settings › Payment or the Import page.', 'wp-easycart' ),
				array(
					'sources' => $sources,
					'running' => wp_easycart_import::is_open() ? self::job_out( wp_easycart_import::job() ) : null,
					'runs'    => $runs,
				),
				array( __( 'Import page', 'wp-easycart' ) => self::import_url() )
			);
		}

		/**
		 * Start an import and work on it.
		 *
		 * @param array $in source, entities, choices, trial.
		 * @return array|WP_Error
		 */
		public static function start_import( $in ) {
			if ( ! class_exists( 'wp_easycart_import' ) ) {
				return new WP_Error( 'wp_easycart_import', __( 'The importer is not available.', 'wp-easycart' ) );
			}
			$source = wp_easycart_import::source( isset( $in['source'] ) ? sanitize_key( (string) $in['source'] ) : '' );
			if ( ! $source ) {
				return new WP_Error( 'wp_easycart_import_source', __( 'That import source is not available; see get-import-sources.', 'wp-easycart' ) );
			}
			$entities = isset( $in['entities'] ) ? array_map( 'sanitize_key', (array) $in['entities'] ) : array();
			if ( ! $entities ) {
				foreach ( $source->entities( $source->detect() ) as $key => $entity ) {
					if ( ! empty( $entity['available'] ) && ! empty( $entity['default'] ) ) {
						$entities[] = $key;
					}
				}
			}
			$job = wp_easycart_import::start(
				$source->id(),
				array(
					'entities' => $entities,
					'fields'   => isset( $in['choices'] ) ? (array) $in['choices'] : array(),
				),
				! empty( $in['trial'] )
			);
			if ( is_wp_error( $job ) ) {
				return $job;
			}
			return self::continue_import( array() );
		}

		/**
		 * Work on the running import.
		 *
		 * @param array $in Nothing.
		 * @return array|WP_Error
		 */
		public static function continue_import( $in ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the ability's input ( none ).
			if ( ! class_exists( 'wp_easycart_import' ) ) {
				return new WP_Error( 'wp_easycart_import', __( 'The importer is not available.', 'wp-easycart' ) );
			}
			$job = wp_easycart_import::job();
			if ( ! $job ) {
				return wp_easycart_abilities::answer( __( 'No import is running.', 'wp-easycart' ), array( 'status' => 'none' ) );
			}
			if ( 'running' === $job['status'] ) {
				$job = wp_easycart_import::step( self::IMPORT_SECONDS, false );
			}
			$out = self::job_out( $job );
			if ( 'done' === $out['status'] ) {
				/* translators: %d: run id */
				$summary = sprintf( __( 'The import is done ( run %d ). Imported products keep their store status; check them, and undo-import removes everything it made.', 'wp-easycart' ), $out['run_id'] );
			} elseif ( 'paused' === $out['status'] ) {
				/* translators: %s: why */
				$summary = sprintf( __( 'The import stopped: %s The store owner can resume it on the Import page.', 'wp-easycart' ), $out['error'] );
			} else {
				$summary = ! empty( $job['busy'] ) ? __( 'The import is working in another request; call continue-import again in a moment.', 'wp-easycart' ) : __( 'Still importing; call continue-import again.', 'wp-easycart' );
			}
			return wp_easycart_abilities::answer( $summary, $out, array( __( 'Import page', 'wp-easycart' ) => self::import_url() ) );
		}

		/**
		 * Undo a run, a slice at a time.
		 *
		 * @param array $in run_id.
		 * @return array|WP_Error
		 */
		public static function undo_import( $in ) {
			if ( ! class_exists( 'wp_easycart_import' ) ) {
				return new WP_Error( 'wp_easycart_import', __( 'The importer is not available.', 'wp-easycart' ) );
			}
			$run_id = isset( $in['run_id'] ) ? absint( $in['run_id'] ) : 0;
			if ( ! $run_id || ! wp_easycart_import::run( $run_id ) ) {
				return new WP_Error( 'wp_easycart_import_run', __( 'There is no import run with that id; see get-import-sources.', 'wp-easycart' ) );
			}
			$out = wp_easycart_import::undo( $run_id, self::IMPORT_SECONDS );
			return wp_easycart_abilities::answer(
				$out['done']
					/* translators: %d: items */
					? sprintf( __( 'Removed what the import made ( %d items in this call ).', 'wp-easycart' ), (int) $out['removed'] )
					/* translators: %d: items left */
					: sprintf( __( '%d items left to remove; call undo-import again.', 'wp-easycart' ), (int) $out['left'] ),
				array(
					'run_id'  => $run_id,
					'removed' => (int) $out['removed'],
					'left'    => (int) $out['left'],
					'done'    => (bool) $out['done'],
				)
			);
		}
	}

endif;
