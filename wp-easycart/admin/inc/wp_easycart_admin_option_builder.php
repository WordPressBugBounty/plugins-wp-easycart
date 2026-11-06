<?php
/**
 * The option builder window ( 6.0.7; plan, mockup and D1–D9 as recommended: https://claude.ai/artifact/PKnM67TKbwkAus7YGRfqcQ ).
 *
 * One window ( admin/template/products/options/option-set-slideout-v2.php, admin/js/option-set-slideout-v2.js ) makes, picks and
 * changes option sets wherever they are added: Products › Option sets › New option set, and the product editor's Add and Edit.
 * Creating a set stays ec_admin_ajax_ecv2_save_option_set and saving one for every product stays the option editor's
 * ecv2_option_save; this class answers the rest:
 *   product()           the product the window works on ( its variation sets, modifiers, variations, the plan's limit )
 *   sets()              "Use one you already have": the store's sets with their choices and how many products use each
 *   load()              one set for Edit: the option editor's models, who uses it, the variations each choice has
 *   save_for_product()  Edit for this product only: the product's own copy ( wp_easycart_product_writer::fork_set() ), then the
 *                       editor's save on the copy ( ecv2_option_save_set() )
 *   discard()           a set made for the product whose adding was cancelled
 * AJAX ecv2_option_builder_product / _sets / _load / _save_product / _discard, plain guard ecv2_option_builder_guard().
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_option_builder' ) ) :

	/**
	 * The option builder window's data and saves.
	 */
	final class wp_easycart_admin_option_builder {

		const NONCE = 'wp-easycart-ecv2-option-builder';

		/** Sets listed at a time in "Use one you already have". */
		const PAGE = 20;

		/** Choices shown for each listed set. */
		const CHOICES = 8;

		/**
		 * The copy groups of this request ( copy_groups() ).
		 *
		 * @var array|null
		 */
		private static $groups = null;

		/**
		 * Whether WP EasyCart PRO is licensed here ( modifiers ).
		 *
		 * @return bool
		 */
		public static function is_pro() {
			return '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' );
		}

		/**
		 * Whether an option type makes variations.
		 *
		 * @param string $type Option type.
		 * @return bool
		 */
		public static function is_variation_type( $type ) {
			return in_array( (string) $type, array( 'basic-combo', 'basic-swatch' ), true );
		}

		/**
		 * The most variation sets one product may have on this store's plan ( 5, or 2 without Pro ).
		 *
		 * @return int
		 */
		public static function variation_limit() {
			return self::is_pro() ? 5 : max( 1, (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 ) );
		}

		/**
		 * How shoppers choose, in the admin's words ( Dropdown, Checkboxes … ).
		 *
		 * @param string $type Option type.
		 * @return string
		 */
		public static function type_label( $type ) {
			$types = class_exists( 'wp_easycart_admin_option_table' ) ? wp_easycart_admin_option_table::types() : array();
			if ( in_array( $type, array( 'combo', 'basic-combo' ), true ) ) {
				return __( 'Dropdown', 'wp-easycart' );
			}
			if ( in_array( $type, array( 'swatch', 'basic-swatch' ), true ) ) {
				return __( 'Swatches', 'wp-easycart' );
			}
			return isset( $types[ $type ]['label'] ) ? wp_strip_all_tags( preg_replace( '/\s*\(.*\)\s*$/', '', (string) $types[ $type ]['label'] ) ) : (string) $type;
		}

		/**
		 * How many products use each set ( variation slots and modifier links ).
		 *
		 * @param int[] $option_ids Option sets.
		 * @return array option_id => count
		 */
		public static function used_by( $option_ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $option_ids ) ) );
			$out = array_fill_keys( $ids, 0 );
			if ( ! $ids ) {
				return $out;
			}
			$in = implode( ',', $ids );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
			for ( $n = 1; $n <= 5; $n++ ) {
				foreach ( (array) $wpdb->get_results( "SELECT option_id_$n AS option_id, COUNT(*) AS c FROM ec_product WHERE option_id_$n IN ( $in ) GROUP BY option_id_$n" ) as $row ) {
					$out[ (int) $row->option_id ] += (int) $row->c;
				}
			}
			foreach ( (array) $wpdb->get_results( "SELECT option_id, COUNT( DISTINCT product_id ) AS c FROM ec_option_to_product WHERE option_id IN ( $in ) GROUP BY option_id" ) as $row ) {
				$out[ (int) $row->option_id ] += (int) $row->c;
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $out;
		}

		/**
		 * The first choices of each set, for the list and the preview.
		 *
		 * @param int[] $option_ids Option sets.
		 * @return array option_id => array( 'items' => array( name, price, icon ), 'count' => int )
		 */
		public static function choices( $option_ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $option_ids ) ) );
			$out = array();
			foreach ( $ids as $id ) {
				$out[ $id ] = array(
					'items' => array(),
					'count' => 0,
				);
			}
			if ( ! $ids ) {
				return $out;
			}
			$rows = (array) $wpdb->get_results( 'SELECT option_id, optionitem_name, optionitem_price, optionitem_price_onetime, optionitem_icon FROM ec_optionitem WHERE option_id IN ( ' . implode( ',', $ids ) . ' ) ORDER BY option_id ASC, optionitem_order ASC, optionitem_id ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			foreach ( $rows as $row ) {
				$id = (int) $row->option_id;
				++$out[ $id ]['count'];
				if ( count( $out[ $id ]['items'] ) < self::CHOICES ) {
					$price = (float) $row->optionitem_price;
					if ( 0.0 === $price ) {
						$price = (float) $row->optionitem_price_onetime;
					}
					$icon                  = trim( (string) $row->optionitem_icon );
					$out[ $id ]['items'][] = array(
						'name'  => wp_unslash( (string) $row->optionitem_name ),
						'price' => $price,
						'icon'  => ( '' !== $icon && '#' === $icon[0] ) ? $icon : '',
					);
				}
			}
			return $out;
		}

		/**
		 * The product the window works on.
		 *
		 * @param int $product_id Product.
		 * @return array|null id, name, price, sets ( id, name, type, count, own, used_by ), modifiers ( id, name ), variations,
		 *                    limit, stock ( variant | total | none ), pro; null when there is no such product.
		 */
		public static function product( $product_id ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, price, option_id_1, option_id_2, option_id_3, option_id_4, option_id_5, use_optionitem_quantity_tracking, show_stock_quantity FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $product ) {
				return null;
			}
			$slots = array();
			for ( $n = 1; $n <= 5; $n++ ) {
				if ( (int) $product->{ 'option_id_' . $n } > 0 ) {
					$slots[] = (int) $product->{ 'option_id_' . $n };
				}
			}
			$links      = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_id FROM ec_option_to_product WHERE product_id = %d ORDER BY option_order ASC, option_to_product_id ASC', (int) $product_id ) ) );
			$all        = array_values( array_unique( array_merge( $slots, $links ) ) );
			$rows       = $all ? (array) $wpdb->get_results( 'SELECT * FROM ec_option WHERE option_id IN ( ' . implode( ',', $all ) . ' )', OBJECT_K ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			$used       = self::used_by( $all );
			$choices    = self::choices( $all );
			$owner      = function ( $row ) use ( $product ) {
				return isset( $row->owner_product_id ) && (int) $row->owner_product_id === (int) $product->product_id;
			};
			$sets       = array();
			$variations = 0;
			foreach ( $slots as $id ) {
				if ( ! isset( $rows[ $id ] ) ) {
					continue;
				}
				$count      = $choices[ $id ]['count'];
				$sets[]     = array(
					'id'      => $id,
					'name'    => wp_unslash( (string) $rows[ $id ]->option_name ),
					'type'    => (string) $rows[ $id ]->option_type,
					'count'   => $count,
					'own'     => $owner( $rows[ $id ] ),
					'used_by' => $used[ $id ],
				);
				$variations = $variations ? $variations * max( 1, $count ) : $count;
			}
			$modifiers = array();
			foreach ( $links as $id ) {
				if ( isset( $rows[ $id ] ) ) {
					$modifiers[] = array(
						'id'      => $id,
						'name'    => wp_unslash( (string) $rows[ $id ]->option_name ),
						'type'    => (string) $rows[ $id ]->option_type,
						'own'     => $owner( $rows[ $id ] ),
						'used_by' => $used[ $id ],
					);
				}
			}
			$stock = 'none';
			if ( (int) $product->use_optionitem_quantity_tracking ) {
				$stock = 'variant';
			} elseif ( (int) $product->show_stock_quantity ) {
				$stock = 'total';
			}
			return array(
				'id'         => (int) $product->product_id,
				'name'       => wp_unslash( (string) $product->title ),
				'price'      => (float) $product->price,
				'sets'       => $sets,
				'modifiers'  => $modifiers,
				'variations' => $variations,
				'limit'      => self::variation_limit(),
				'stock'      => $stock,
				'pro'        => self::is_pro(),
			);
		}

		/**
		 * The store's sets for "Use one you already have": those shared with every product, and the product's own.
		 *
		 * @param array $args q ( a name, label or choice ), kind ( all | variation | modifier ), product_id, offset, exact ( a name
		 *                    matched whole, any case: the window's check before a copy is made ).
		 * @return array items ( id, name, label, type, type_label, kind, choices, choice_count, used_by, own, on_product, locked ),
		 *               more, counts ( all, variation, modifier ).
		 */
		public static function sets( $args ) {
			global $wpdb;
			$args       = wp_parse_args(
				$args,
				array(
					'q'          => '',
					'kind'       => 'all',
					'product_id' => 0,
					'offset'     => 0,
					'exact'      => '',
				)
			);
			$product_id = (int) $args['product_id'];
			$shared     = class_exists( 'wp_easycart_product_writer' ) ? wp_easycart_product_writer::shared_sets_sql( 'o', $product_id ) : '';
			$variation  = "o.option_type IN ( 'basic-combo', 'basic-swatch' )";
			$where      = '1=1' . $shared;
			$params     = array();
			$q          = trim( (string) $args['q'] );
			if ( '' !== (string) $args['exact'] ) {
				$where   .= ' AND LOWER( o.option_name ) = LOWER( %s )';
				$params[] = trim( (string) $args['exact'] );
			} elseif ( '' !== $q ) {
				$like     = '%' . $wpdb->esc_like( $q ) . '%';
				$where   .= ' AND ( o.option_name LIKE %s OR o.option_label LIKE %s OR EXISTS ( SELECT 1 FROM ec_optionitem i WHERE i.option_id = o.option_id AND i.optionitem_name LIKE %s ) )';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
			$base = $where;
			if ( 'variation' === $args['kind'] ) {
				$where .= ' AND ' . $variation;
			} elseif ( 'modifier' === $args['kind'] ) {
				$where .= ' AND NOT ' . $variation;
			}
			$used_sql = '( ( SELECT COUNT(*) FROM ec_product p WHERE p.option_id_1 = o.option_id OR p.option_id_2 = o.option_id OR p.option_id_3 = o.option_id OR p.option_id_4 = o.option_id OR p.option_id_5 = o.option_id ) + ( SELECT COUNT( DISTINCT otp.product_id ) FROM ec_option_to_product otp WHERE otp.option_id = o.option_id ) )';
			$sql      = "SELECT o.option_id, o.option_name, o.option_label, o.option_type, o.owner_product_id, $used_sql AS used_by FROM ec_option o WHERE $where ORDER BY used_by DESC, o.option_name ASC, o.option_id ASC LIMIT %d OFFSET %d";
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $where and $used_sql are built from literals above; every value goes through prepare().
			$rows   = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( self::PAGE + 1, max( 0, (int) $args['offset'] ) ) ) ) );
			$counts = array();
			foreach ( array(
				'all'       => '',
				'variation' => ' AND ' . $variation,
				'modifier'  => ' AND NOT ' . $variation,
			) as $key => $extra ) {
				$count_sql      = "SELECT COUNT(*) FROM ec_option o WHERE $base$extra";
				$counts[ $key ] = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$more = count( $rows ) > self::PAGE;
			$rows = array_slice( $rows, 0, self::PAGE );
			$on   = array();
			if ( $product_id ) {
				$context = self::product( $product_id );
				foreach ( $context ? array_merge( $context['sets'], $context['modifiers'] ) : array() as $set ) {
					$on[ (int) $set['id'] ] = true;
				}
			}
			$choices = self::choices( wp_list_pluck( $rows, 'option_id' ) );
			$pro     = self::is_pro();
			$editor  = class_exists( 'wp_easycart_admin_option_table' ) && method_exists( 'wp_easycart_admin_option_table', 'editor_url' );
			$items   = array();
			foreach ( $rows as $row ) {
				$id      = (int) $row->option_id;
				$is_var  = self::is_variation_type( $row->option_type );
				$items[] = array(
					'id'           => $id,
					'name'         => wp_unslash( (string) $row->option_name ),
					'label'        => wp_strip_all_tags( wp_unslash( (string) $row->option_label ) ),
					'type'         => (string) $row->option_type,
					'type_label'   => self::type_label( $row->option_type ),
					'kind'         => $is_var ? 'variation' : 'modifier',
					'choices'      => $choices[ $id ]['items'],
					'choice_count' => $choices[ $id ]['count'],
					'used_by'      => (int) $row->used_by,
					'own'          => $product_id && (int) $row->owner_product_id === $product_id,
					'on_product'   => isset( $on[ $id ] ),
					'locked'       => ! $is_var && ! $pro,
					'edit_url'     => $editor ? wp_easycart_admin_option_table::editor_url( $id ) : '',
				);
			}
			return array(
				'items'  => $items,
				'more'   => $more,
				'counts' => $counts,
			);
		}

		/**
		 * One set for the window's Edit.
		 *
		 * @param int $option_id  Option set.
		 * @param int $product_id Product it is changed from ( 0: none ).
		 * @return array|WP_Error set ( the editor's set fields ), choices ( models with rows: variations on this product, rows_all,
		 *                        products_all ), used_by, products ( first 8 names ), own, kind, type_label, locked, square.
		 */
		public static function load( $option_id, $product_id ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_admin_option_editor_v2' ) ) {
				return new WP_Error( 'wp_easycart_option', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$editor = new wp_easycart_admin_option_editor_v2();
			if ( ! $editor->load( (int) $option_id ) ) {
				return new WP_Error( 'wp_easycart_option', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$o      = $editor->option;
			$is_var = self::is_variation_type( $o->option_type );
			$ids    = array_map( 'intval', wp_list_pluck( $editor->items, 'optionitem_id' ) );
			$here   = array();
			$all    = array();
			if ( $is_var && $ids ) {
				$in = implode( ',', $ids );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids; $n is 1 to 5.
				for ( $n = 1; $n <= 5; $n++ ) {
					foreach ( (array) $wpdb->get_results( "SELECT optionitem_id_$n AS item, COUNT(*) AS c, COUNT( DISTINCT product_id ) AS p FROM ec_optionitemquantity WHERE optionitem_id_$n IN ( $in ) GROUP BY optionitem_id_$n" ) as $row ) {
						$item = (int) $row->item;
						if ( ! isset( $all[ $item ] ) ) {
							$all[ $item ] = array( 0, 0 );
						}
						$all[ $item ][0] += (int) $row->c;
						$all[ $item ][1] += (int) $row->p;
					}
					if ( $product_id ) {
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT optionitem_id_$n AS item, COUNT(*) AS c FROM ec_optionitemquantity WHERE product_id = %d AND optionitem_id_$n IN ( $in ) GROUP BY optionitem_id_$n", (int) $product_id ) ) as $row ) {
							$here[ (int) $row->item ] = ( isset( $here[ (int) $row->item ] ) ? $here[ (int) $row->item ] : 0 ) + (int) $row->c;
						}
					}
				}
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			$choices = array();
			foreach ( $editor->items as $it ) {
				$model                 = wp_easycart_admin_option_editor_v2::item_to_model( $it );
				$id                    = (int) $it->optionitem_id;
				$model['rows']         = isset( $here[ $id ] ) ? $here[ $id ] : 0;
				$model['rows_all']     = isset( $all[ $id ] ) ? $all[ $id ][0] : 0;
				$model['products_all'] = isset( $all[ $id ] ) ? $all[ $id ][1] : 0;
				$choices[]             = $model;
			}
			$set = array(
				'type'       => (string) $o->option_type,
				'name'       => wp_unslash( (string) $o->option_name ),
				'label'      => wp_unslash( (string) $o->option_label ),
				'cart_label' => isset( $o->option_cart_label ) ? wp_unslash( (string) $o->option_cart_label ) : '',
				'required'   => (bool) $o->option_required,
				'error_text' => wp_unslash( (string) $o->option_error_text ),
				'meta'       => $editor->meta,
			);
			return array(
				'option_id'  => (int) $o->option_id,
				'set'        => $set,
				'choices'    => $choices,
				'used_by'    => (int) $editor->usage_total,
				'products'   => array_values( wp_list_pluck( $editor->usage, 'title' ) ),
				'own'        => $product_id && isset( $o->owner_product_id ) && (int) $o->owner_product_id === (int) $product_id,
				'kind'       => $is_var ? 'variation' : 'modifier',
				'type_label' => self::type_label( $o->option_type ),
				'locked'     => (bool) $editor->locked,
				'square'     => isset( $o->square_id ) && '' !== (string) $o->square_id,
				'edit_url'   => class_exists( 'wp_easycart_admin_option_table' ) ? wp_easycart_admin_option_table::editor_url( (int) $o->option_id ) : '',
			);
		}

		/**
		 * Edit for this product only: the product gets its own copy of the set, then the copy is saved with the changes.
		 *
		 * @param int   $product_id Product.
		 * @param int   $option_id  Option set it uses.
		 * @param array $set        The editor's set fields.
		 * @param array $choices    Models; ids are the set's choices, mapped to the copy's.
		 * @return array|WP_Error ecv2_option_save_set()'s answer plus option_id ( the copy ) and copied.
		 */
		public static function save_for_product( $product_id, $option_id, $set, $choices ) {
			if ( ! class_exists( 'wp_easycart_product_writer' ) || ! method_exists( 'wp_easycart_product_writer', 'fork_set' ) || ! function_exists( 'ecv2_option_save_set' ) ) {
				return new WP_Error( 'wp_easycart_option', __( 'Something went wrong. Please try again.', 'wp-easycart' ) );
			}
			$type = isset( $set['type'] ) ? (string) $set['type'] : '';
			if ( ! self::is_variation_type( $type ) && ! self::is_pro() ) {
				return new WP_Error( 'pro_required', wp_easycart_admin_option_editor_v2::lock_message() );
			}
			$fork = wp_easycart_product_writer::fork_set( $product_id, $option_id );
			if ( is_wp_error( $fork ) ) {
				return $fork;
			}
			foreach ( $choices as $i => $choice ) {
				$old                 = isset( $choice['id'] ) ? (int) $choice['id'] : 0;
				$choices[ $i ]['id'] = ( $old && isset( $fork['items'][ $old ] ) ) ? $fork['items'][ $old ] : 0;
			}
			$result = ecv2_option_save_set( $fork['option_id'], $set, $choices );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$result['option_id'] = (int) $fork['option_id'];
			$result['copied']    = (bool) $fork['copied'];
			/**
			 * A product took its own copy of an option set to change it for itself ( 6.0.7, the option builder window ).
			 *
			 * @since 6.0.7
			 * @param int  $product_id Product.
			 * @param int  $copy_id    The copy.
			 * @param int  $option_id  The store's set it was copied from.
			 * @param bool $copied     False when the product already owned the set.
			 */
			do_action( 'wp_easycart_option_set_forked', (int) $product_id, (int) $fork['option_id'], (int) $option_id, (bool) $fork['copied'] );
			return $result;
		}

		/**
		 * What the window's script needs ( ecosv2_vars.builder ).
		 *
		 * @return array
		 */
		public static function script_data() {
			return array(
				'nonce'        => wp_create_nonce( self::NONCE ),
				'editor_nonce' => class_exists( 'wp_easycart_admin_option_editor_v2' ) ? wp_create_nonce( wp_easycart_admin_option_editor_v2::NONCE ) : '',
				'pro'          => self::is_pro(),
				'limit'        => self::variation_limit(),
				'list_url'     => admin_url( 'admin.php?page=wp-easycart-products&subpage=option' ),
			);
		}

		/* ---- Copies ( the Option sets list, D6 ) ---- */

		/**
		 * Same-named copies: option sets of one name ( any case, spaces at the ends left out ) and one type, at least one of them a
		 * product's own. They come from a set made on each product instead of shared ( the product editor's inline form before 6.0.7,
		 * an AI assistant, an import ).
		 *
		 * @return array list of array( key, name, type, kind, ids ( int[], the store's own first ), count, owned ).
		 */
		public static function copy_groups() {
			global $wpdb;
			if ( null !== self::$groups ) {
				return self::$groups;
			}
			self::$groups = array();
			if ( ! class_exists( 'wp_easycart_product_writer' ) || ! wp_easycart_product_writer::ready() ) {
				return self::$groups;
			}
			$rows = (array) $wpdb->get_results( 'SELECT LOWER( TRIM( option_name ) ) AS name_key, option_type, COUNT(*) AS sets, SUM( owner_product_id > 0 ) AS owned, GROUP_CONCAT( option_id ORDER BY owner_product_id > 0, option_id ) AS ids, MIN( option_name ) AS name FROM ec_option GROUP BY LOWER( TRIM( option_name ) ), option_type HAVING COUNT(*) > 1 AND SUM( owner_product_id > 0 ) > 0 ORDER BY sets DESC, name ASC' );
			foreach ( $rows as $row ) {
				self::$groups[] = array(
					'key'   => $row->name_key . '|' . $row->option_type,
					'name'  => wp_unslash( (string) $row->name ),
					'type'  => (string) $row->option_type,
					'kind'  => self::is_variation_type( $row->option_type ) ? 'variation' : 'modifier',
					'ids'   => array_map( 'intval', explode( ',', (string) $row->ids ) ),
					'count' => (int) $row->sets,
					'owned' => (int) $row->owned,
				);
			}
			return self::$groups;
		}

		/**
		 * The copy group an option set is in.
		 *
		 * @param int $option_id Option set.
		 * @return array|null copy_groups() entry.
		 */
		public static function group_of( $option_id ) {
			foreach ( self::copy_groups() as $group ) {
				if ( in_array( (int) $option_id, $group['ids'], true ) ) {
					return $group;
				}
			}
			return null;
		}

		/**
		 * A set's choices as they are compared: name ( any case ) => what it adds, then once.
		 *
		 * @param int $option_id Option set.
		 * @return array
		 */
		private static function choice_keys( $option_id ) {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_name, optionitem_price, optionitem_price_onetime FROM ec_optionitem WHERE option_id = %d', (int) $option_id ) ) as $item ) {
				$out[ strtolower( trim( wp_unslash( (string) $item->optionitem_name ) ) ) ] = round( (float) $item->optionitem_price, 2 ) . '|' . round( (float) $item->optionitem_price_onetime, 2 );
			}
			ksort( $out );
			return $out;
		}

		/**
		 * What Merge copies would do for a modifier: the copies that become it ( on their products, the same choices with the same
		 * prices and the same must-answer ) and those left as they are, with why. A variation set's copies each hold their product's
		 * variations, so they are not merged here.
		 *
		 * @param int $option_id The modifier the others become ( shared first when it is a product's own ).
		 * @return array|WP_Error id, name, share, owner, merge ( option_id, product_id, title ), left ( title, why ).
		 */
		public static function merge_plan( $option_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', (int) $option_id ) );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_option_set', __( 'Option set not found.', 'wp-easycart' ) );
			}
			if ( self::is_variation_type( $row->option_type ) ) {
				return new WP_Error( 'wp_easycart_merge_variation', __( 'Copies of a variation set each keep their product’s variations, so they are not merged here. Save one to your option sets, then use it on those products in place of their copies.', 'wp-easycart' ) );
			}
			if ( ! self::is_pro() ) {
				return new WP_Error( 'pro_required', class_exists( 'wp_easycart_admin_option_editor_v2' ) ? wp_easycart_admin_option_editor_v2::lock_message() : __( 'Modifiers need Pro.', 'wp-easycart' ) );
			}
			if ( '' !== trim( (string) $row->square_id ) ) {
				return new WP_Error( 'wp_easycart_option_square', __( 'Square manages this option set: change it in Square.', 'wp-easycart' ) );
			}
			$group = self::group_of( (int) $row->option_id );
			if ( ! $group ) {
				return new WP_Error( 'wp_easycart_merge_none', __( 'This option set has no copies.', 'wp-easycart' ) );
			}
			$want     = self::choice_keys( (int) $row->option_id );
			$lockable = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::any();
			$merge    = array();
			$left     = array();
			foreach ( $group['ids'] as $id ) {
				if ( (int) $row->option_id === $id ) {
					continue;
				}
				$copy  = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_required, owner_product_id, square_id FROM ec_option WHERE option_id = %d', $id ) );
				$owner = $copy ? (int) $copy->owner_product_id : 0;
				if ( ! $copy ) {
					continue;
				}
				if ( $owner <= 0 ) {
					$left[] = array(
						'title' => __( 'Your option sets', 'wp-easycart' ),
						'why'   => __( 'Another saved set of this name: merge from its row, or delete it once no product uses it.', 'wp-easycart' ),
					);
					continue;
				}
				$title = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $owner ) );
				$title = null === $title ? '' : wp_unslash( (string) $title );
				$why   = '';
				if ( '' === $title ) {
					$why = __( 'Its product was deleted.', 'wp-easycart' );
				} elseif ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT option_to_product_id FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $owner, $id ) ) ) {
					$why = __( 'It is not on its product, so nothing shows it.', 'wp-easycart' );
				} elseif ( $lockable && wp_easycart_product_lock::is_locked( $owner, array( 'options' ) ) ) {
					$why = __( 'A service manages this product’s options.', 'wp-easycart' );
				} elseif ( '' !== trim( (string) $copy->square_id ) ) {
					$why = __( 'Square manages it.', 'wp-easycart' );
				} elseif ( self::choice_keys( $id ) !== $want ) {
					$why = __( 'Its choices or what they add are different.', 'wp-easycart' );
				} elseif ( (int) $copy->option_required !== (int) $row->option_required ) {
					$why = __( 'Shoppers must answer one and can skip the other.', 'wp-easycart' );
				}
				if ( '' !== $why ) {
					$left[] = array(
						'title' => '' === $title ? __( 'A deleted product', 'wp-easycart' ) : $title,
						'why'   => $why,
					);
					continue;
				}
				$merge[] = array(
					'option_id'  => $id,
					'product_id' => $owner,
					'title'      => $title,
				);
			}
			$owner = (int) $row->owner_product_id;
			return array(
				'id'    => (int) $row->option_id,
				'name'  => wp_unslash( (string) $row->option_name ),
				'share' => $owner > 0,
				'owner' => $owner > 0 ? wp_unslash( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $owner ) ) ) : '',
				'merge' => $merge,
				'left'  => $left,
			);
		}

		/**
		 * Merge copies: the modifier is saved to the store's option sets ( when it was a product's own ) and each matching copy is
		 * replaced by it on its product ( wp_easycart_product_writer::replace_modifier(): the link keeps its place, who sees it and
		 * its rules; carts and rules move to the saved choices; the copy is deleted ). Each product's setup goes in Recent changes
		 * with Undo ( its own copy back ).
		 *
		 * @param int $option_id The modifier.
		 * @return array|WP_Error merged, products, problems, shared, batch.
		 */
		public static function merge( $option_id ) {
			$plan = self::merge_plan( $option_id );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( ! $plan['merge'] ) {
				return new WP_Error( 'wp_easycart_merge_none', __( 'No copy matches it, so nothing was merged.', 'wp-easycart' ) );
			}
			if ( $plan['share'] ) {
				$shared = wp_easycart_product_writer::share_set( $plan['id'] );
				if ( is_wp_error( $shared ) ) {
					return $shared;
				}
			}
			$history  = class_exists( 'wp_easycart_settings_history' );
			$done     = array();
			$problems = array();
			foreach ( $plan['merge'] as $copy ) {
				$snapshot = wp_easycart_product_writer::setup_snapshot( $copy['product_id'] );
				$result   = wp_easycart_product_writer::replace_modifier( $copy['product_id'], $copy['option_id'], $plan['id'] );
				if ( is_wp_error( $result ) ) {
					$problems[] = $copy['title'] . ': ' . $result->get_error_message();
					continue;
				}
				$done[] = $copy['title'];
				if ( $history ) {
					wp_easycart_settings_history::note(
						array(
							'kind'     => 'product_setup',
							'key'      => 'product:' . (int) $copy['product_id'] . ':setup',
							/* translators: 1: product title, 2: option set */
							'label'    => sprintf( __( '%1$s: uses the saved %2$s', 'wp-easycart' ), $copy['title'], $plan['name'] ),
							'old'      => $snapshot,
							'new'      => wp_easycart_product_writer::setup_signature( wp_easycart_product_writer::setup_snapshot( $copy['product_id'] ) ),
							'old_text' => __( 'Its own copy', 'wp-easycart' ),
							'new_text' => $plan['name'],
						)
					);
				}
			}
			$batch = ( $history && $done ) ? wp_easycart_settings_history::commit( 'option-sets' ) : '';
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			self::$groups = null;
			/**
			 * Copies of a modifier were merged into it ( the Option sets list ).
			 *
			 * @since 6.0.7
			 * @param int      $option_id The saved modifier.
			 * @param string[] $products  The products whose copy it replaced.
			 */
			do_action( 'wp_easycart_option_set_copies_merged', $plan['id'], $done );
			return array(
				'merged'   => count( $done ),
				'products' => $done,
				'problems' => $problems,
				'shared'   => $plan['share'],
				'batch'    => $batch,
			);
		}

		/**
		 * Products to add a new set to ( "Add it to products now", the window from the Option sets list, D9 ): what each has now.
		 *
		 * @param string $q Search ( title or SKU ); empty: the most recent.
		 * @return array list of array( id, title, sku, image, sets, variations, limit, locked ).
		 */
		public static function find_products( $q ) {
			global $wpdb;
			$q     = trim( (string) $q );
			$where = 'WHERE 1=1' . ( function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( 'p' ) : '' );
			if ( '' !== $q ) {
				$like   = '%' . $wpdb->esc_like( $q ) . '%';
				$where .= $wpdb->prepare( ' AND ( p.title LIKE %s OR p.model_number LIKE %s )', $like, $like );
			}
			$thumb = function_exists( 'wp_easycart_admin_catalog_v2_thumb_select' ) ? ', ' . wp_easycart_admin_catalog_v2_thumb_select( 'p' ) : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is literals and prepare() parts; $thumb is a static column list.
			$rows   = (array) $wpdb->get_results( "SELECT p.product_id, p.title, p.model_number, p.option_id_1, p.option_id_2, p.option_id_3, p.option_id_4, p.option_id_5$thumb FROM ec_product p $where ORDER BY " . ( '' === $q ? 'p.product_id DESC' : 'p.title ASC' ) . ' LIMIT 12' );
			$limit  = self::variation_limit();
			$counts = array();
			$ids    = array();
			foreach ( $rows as $row ) {
				for ( $n = 1; $n <= 5; $n++ ) {
					if ( (int) $row->{ 'option_id_' . $n } ) {
						$ids[] = (int) $row->{ 'option_id_' . $n };
					}
				}
			}
			$names = array();
			if ( $ids ) {
				$in = implode( ',', array_unique( $ids ) );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
				foreach ( (array) $wpdb->get_results( "SELECT option_id, COUNT(*) AS c FROM ec_optionitem WHERE option_id IN ( $in ) GROUP BY option_id" ) as $c ) {
					$counts[ (int) $c->option_id ] = (int) $c->c;
				}
				foreach ( (array) $wpdb->get_results( "SELECT option_id, option_name FROM ec_option WHERE option_id IN ( $in )" ) as $o ) {
					$names[ (int) $o->option_id ] = wp_unslash( (string) $o->option_name );
				}
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			$lockable = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::any();
			$out      = array();
			foreach ( $rows as $row ) {
				$sets       = array();
				$variations = 1;
				for ( $n = 1; $n <= 5; $n++ ) {
					$id = (int) $row->{ 'option_id_' . $n };
					if ( $id ) {
						$sets[]      = array(
							'id'    => $id,
							'name'  => isset( $names[ $id ] ) ? $names[ $id ] : '',
							'count' => isset( $counts[ $id ] ) ? $counts[ $id ] : 0,
						);
						$variations *= max( 1, isset( $counts[ $id ] ) ? $counts[ $id ] : 0 );
					}
				}
				$out[] = array(
					'id'         => (int) $row->product_id,
					'title'      => wp_unslash( (string) $row->title ),
					'sku'        => (string) $row->model_number,
					'image'      => function_exists( 'wp_easycart_admin_catalog_v2_product_thumb' ) ? wp_easycart_admin_catalog_v2_product_thumb( $row ) : '',
					'sets'       => $sets,
					'variations' => $sets ? $variations : 0,
					'limit'      => $limit,
					'locked'     => $lockable && wp_easycart_product_lock::is_locked( (int) $row->product_id, array( 'options', 'variants' ) ),
				);
			}
			return $out;
		}
	}

endif;

/**
 * The option builder window's requests: a store manager and the window's nonce.
 *
 * @since 6.0.7
 */
function ecv2_option_builder_guard() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	check_ajax_referer( wp_easycart_admin_option_builder::NONCE, 'nonce' );
}

add_action( 'wp_ajax_ecv2_option_builder_product', 'ecv2_option_builder_product' );
/**
 * The product the window works on. POST: product_id.
 */
function ecv2_option_builder_product() {
	ecv2_option_builder_guard();
	$product = wp_easycart_admin_option_builder::product( isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0 );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
	}
	wp_send_json_success( $product );
}

add_action( 'wp_ajax_ecv2_option_builder_sets', 'ecv2_option_builder_sets' );
/**
 * "Use one you already have" and the name check. POST: q, kind, product_id, offset, exact.
 */
function ecv2_option_builder_sets() {
	ecv2_option_builder_guard();
	wp_send_json_success(
		wp_easycart_admin_option_builder::sets(
			array(
				'q'          => isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '',
				'kind'       => isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'all',
				'product_id' => isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0,
				'offset'     => isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0,
				'exact'      => isset( $_POST['exact'] ) ? sanitize_text_field( wp_unslash( $_POST['exact'] ) ) : '',
			)
		)
	);
}

add_action( 'wp_ajax_ecv2_option_builder_load', 'ecv2_option_builder_load' );
/**
 * One set for Edit. POST: option_id, product_id.
 */
function ecv2_option_builder_load() {
	ecv2_option_builder_guard();
	$data = wp_easycart_admin_option_builder::load( isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0, isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0 );
	if ( is_wp_error( $data ) ) {
		wp_send_json_error( array( 'message' => $data->get_error_message() ) );
	}
	wp_send_json_success( $data );
}

add_action( 'wp_ajax_ecv2_option_builder_save_product', 'ecv2_option_builder_save_product' );
/**
 * Edit for this product only. POST: product_id, option_id, set ( JSON ), choices ( JSON ).
 */
function ecv2_option_builder_save_product() {
	ecv2_option_builder_guard();
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payloads; ecv2_option_save_set() sanitizes every field it writes.
	$set     = json_decode( wp_unslash( isset( $_POST['set'] ) ? $_POST['set'] : '{}' ), true );
	$choices = json_decode( wp_unslash( isset( $_POST['choices'] ) ? $_POST['choices'] : '[]' ), true );
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( ! is_array( $set ) || ! is_array( $choices ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid payload.', 'wp-easycart' ) ) );
	}
	$result = wp_easycart_admin_option_builder::save_for_product( isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0, isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0, $set, $choices );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( $result );
}

add_action( 'wp_ajax_ecv2_option_builder_discard', 'ecv2_option_builder_discard' );
/**
 * A set made for the product whose adding was cancelled. POST: product_id, option_id.
 */
function ecv2_option_builder_discard() {
	ecv2_option_builder_guard();
	$done = class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'discard_owned_set' ) && wp_easycart_product_writer::discard_owned_set( isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0, isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0 );
	wp_send_json_success( array( 'discarded' => $done ) );
}

add_action( 'wp_ajax_ecv2_option_builder_share', 'ecv2_option_builder_share' );
/**
 * Let other products use it ( the Option sets list's row menu, before 6.0.7 "Save to my option sets" ): a product's own set becomes the store's. POST: option_id.
 */
function ecv2_option_builder_share() {
	ecv2_option_builder_guard();
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	$done      = class_exists( 'wp_easycart_product_writer' ) ? wp_easycart_product_writer::share_set( $option_id ) : new WP_Error( 'wp_easycart_option_set', __( 'Option set not found.', 'wp-easycart' ) );
	if ( is_wp_error( $done ) ) {
		wp_send_json_error( array( 'message' => $done->get_error_message() ) );
	}
	wp_send_json_success( array( 'message' => __( 'Saved to your option sets: every product can use it now.', 'wp-easycart' ) ) );
}

add_action( 'wp_ajax_ecv2_option_builder_merge', 'ecv2_option_builder_merge' );
/**
 * Merge copies of a modifier ( the Option sets list ). POST: option_id, do ( preview | merge ).
 */
function ecv2_option_builder_merge() {
	ecv2_option_builder_guard();
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	$do        = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'preview';
	$result    = 'merge' === $do ? wp_easycart_admin_option_builder::merge( $option_id ) : wp_easycart_admin_option_builder::merge_plan( $option_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			)
		);
	}
	wp_send_json_success( $result );
}

add_action( 'wp_ajax_ecv2_option_builder_find_products', 'ecv2_option_builder_find_products' );
/**
 * Products to add a new set to ( the window from the Option sets list ). POST: q.
 */
function ecv2_option_builder_find_products() {
	ecv2_option_builder_guard();
	wp_send_json_success( array( 'items' => wp_easycart_admin_option_builder::find_products( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) ) );
}

/*
 * A merged product's Undo ( its own copy back ) on a WordPress without the Abilities API: WP EasyCart's AI assistants register the
 * same filter where they load ( wp_easycart_abilities_products::undo_setup() ).
 */
if ( ! class_exists( 'wp_easycart_abilities_products' ) && ! function_exists( 'ecv2_option_builder_undo_setup' ) ) {
	/**
	 * Put a product's setup back ( filter wp_easycart_settings_history_undo_product_setup ): only while nothing changed it since.
	 *
	 * @param true|WP_Error $result Result so far.
	 * @param object        $row    History row.
	 * @return true|WP_Error
	 */
	function ecv2_option_builder_undo_setup( $result, $row ) {
		global $wpdb;
		if ( ! preg_match( '/^product:(\d+):setup$/', (string) $row->setting_key, $m ) || ! class_exists( 'wp_easycart_product_writer' ) ) {
			return $result;
		}
		$product_id = (int) $m[1];
		$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
		if ( ! $product ) {
			return new WP_Error( 'gone', __( 'The product was deleted.', 'wp-easycart' ) );
		}
		if ( class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, array( 'options', 'variants' ) ) ) {
			return new WP_Error( 'locked', __( 'A service manages it now.', 'wp-easycart' ) );
		}
		$old = json_decode( (string) $row->old_value, true );
		$new = json_decode( (string) $row->new_value, true );
		$old = is_array( $old ) && isset( $old['v'] ) ? $old['v'] : null;
		$new = is_array( $new ) && isset( $new['v'] ) ? (string) $new['v'] : '';
		if ( ! is_array( $old ) ) {
			return new WP_Error( 'none', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
		}
		if ( wp_easycart_product_writer::setup_signature( wp_easycart_product_writer::setup_snapshot( $product_id ) ) !== $new ) {
			return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
		}
		return wp_easycart_product_writer::restore_setup( $product_id, $old );
	}
	add_filter( 'wp_easycart_settings_history_undo_product_setup', 'ecv2_option_builder_undo_setup', 10, 2 );
}
