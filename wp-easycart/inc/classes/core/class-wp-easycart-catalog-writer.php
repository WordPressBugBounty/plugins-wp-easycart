<?php
/**
 * WP EasyCart — categories and manufacturers from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_catalog_writer makes, changes and deletes categories and manufacturers the way their admin
 * screens do: the row, its store page through wp_easycart_post_sync, the store's own hooks ( wpeasycart_category_added /
 * _updated / _deleted, wpeasycart_manufacturer_added / _updated / _deleted, which also forget the store's cached lists ).
 * A delete goes through the admin's safe delete ( wp_easycart_admin_safe_delete ): what the record touched is kept as a
 * snapshot staff can put back from Store Status › Recently deleted for 30 days, and products are never deleted with it.
 *
 * Callers pass plain values ( already unslashed ); every value is cleaned here. Only the keys given are written on an update.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_catalog_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Categories and manufacturers from code.
	 */
	class wp_easycart_catalog_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		// ---- Categories ----.

		/**
		 * A category row, or null.
		 *
		 * @param int $category_id Category.
		 * @return object|null
		 */
		public static function category_row( $category_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_category WHERE category_id = %d', (int) $category_id ) );
			return $row ? $row : null;
		}

		/**
		 * Every category below one ( children, their children … ), from one query.
		 *
		 * @param int $category_id Category.
		 * @return int[]
		 */
		public static function category_descendants( $category_id ) {
			global $wpdb;
			$children = array();
			foreach ( (array) $wpdb->get_results( 'SELECT category_id, parent_id FROM ec_category' ) as $row ) {
				$children[ (int) $row->parent_id ][] = (int) $row->category_id;
			}
			$out  = array();
			$todo = array( (int) $category_id );
			while ( $todo ) {
				$parent = array_shift( $todo );
				foreach ( isset( $children[ $parent ] ) ? $children[ $parent ] : array() as $child ) {
					if ( ! in_array( $child, $out, true ) && (int) $category_id !== $child ) {
						$out[]  = $child;
						$todo[] = $child;
					}
				}
			}
			return $out;
		}

		/**
		 * Make or change a category.
		 *
		 * Keys: category_id ( 0 = new ), name, parent_id ( 0 = top level ), is_active, is_featured, priority ( a higher number
		 * shows first; a new category goes last among its siblings when not given ), image ( an address ), description ( HTML ),
		 * slug ( its store page's address ). A new category needs a name. Fires wpeasycart_category_added or
		 * wpeasycart_category_updated.
		 *
		 * @param array $data Category data.
		 * @return int|WP_Error Category id.
		 */
		public static function save_category( $data ) {
			global $wpdb;
			$data        = (array) $data;
			$category_id = isset( $data['category_id'] ) ? (int) $data['category_id'] : 0;
			$is_new      = $category_id <= 0;
			$existing    = $is_new ? null : self::category_row( $category_id );
			if ( ! $is_new && ! $existing ) {
				return new WP_Error( 'wp_easycart_category_not_found', __( 'Category not found.', 'wp-easycart' ) );
			}

			$row = array();
			if ( array_key_exists( 'name', $data ) || $is_new ) {
				$name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
				if ( '' === $name ) {
					return new WP_Error( 'wp_easycart_category_name', __( 'A category needs a name.', 'wp-easycart' ) );
				}
				$row['category_name'] = $name;
			}
			if ( array_key_exists( 'parent_id', $data ) ) {
				$parent = max( 0, (int) $data['parent_id'] );
				if ( $parent && ! self::category_row( $parent ) ) {
					return new WP_Error( 'wp_easycart_category_parent', __( 'The parent category does not exist.', 'wp-easycart' ) );
				}
				if ( ! $is_new && $parent && ( $parent === $category_id || in_array( $parent, self::category_descendants( $category_id ), true ) ) ) {
					return new WP_Error( 'wp_easycart_category_parent', __( 'A category cannot be placed inside itself.', 'wp-easycart' ) );
				}
				$row['parent_id'] = $parent;
			}
			$flags = array(
				'is_active'   => 'is_active',
				'is_featured' => 'featured_category',
			);
			foreach ( $flags as $key => $column ) {
				if ( array_key_exists( $key, $data ) ) {
					$row[ $column ] = empty( $data[ $key ] ) ? 0 : 1;
				}
			}
			if ( array_key_exists( 'priority', $data ) ) {
				$row['priority'] = (int) $data['priority'];
			}
			if ( array_key_exists( 'image', $data ) ) {
				// A web address, or a file name in wp-easycart-data/products/categories ( ec_category::get_image() reads both ).
				$image        = trim( (string) $data['image'] );
				$row['image'] = preg_match( '#^https?://#i', $image ) ? esc_url_raw( $image ) : sanitize_text_field( wp_basename( $image ) );
			}
			if ( array_key_exists( 'description', $data ) ) {
				$description              = (string) $data['description'];
				$row['short_description'] = function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( $description ) : wp_kses_post( $description );
			}
			$slug = array_key_exists( 'slug', $data ) ? sanitize_title( (string) $data['slug'] ) : '';

			if ( $is_new ) {
				$row = array_merge(
					array(
						'is_active'         => 1,
						'featured_category' => 0,
						'parent_id'         => 0,
						'image'             => '',
						'short_description' => '',
					),
					$row
				);
				if ( ! isset( $row['priority'] ) ) {
					$row['priority'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE( MAX( priority ), 0 ) FROM ec_category WHERE parent_id = %d', (int) $row['parent_id'] ) ) + 1;
				}
				if ( false === $wpdb->insert( 'ec_category', $row ) || ! $wpdb->insert_id ) {
					return new WP_Error( 'wp_easycart_category_insert', __( 'The category could not be saved.', 'wp-easycart' ) );
				}
				$category_id = (int) $wpdb->insert_id;
				self::category_page( $category_id, $slug );
				do_action( 'wpeasycart_category_added', $category_id );
				return $category_id;
			}

			if ( $row ) {
				$wpdb->update( 'ec_category', $row, array( 'category_id' => $category_id ) );
			}
			if ( isset( $row['category_name'] ) || isset( $row['is_active'] ) || '' !== $slug || ! (int) $existing->post_id ) {
				self::category_page( $category_id, $slug );
			}
			do_action( 'wpeasycart_category_updated', $category_id );
			return $category_id;
		}

		/**
		 * The category's store page, made or kept in step with its name, status and slug ( as the Categories screen keeps it ).
		 *
		 * @param int    $category_id Category.
		 * @param string $slug        New slug ( '' = keep ).
		 * @return int Post id.
		 */
		private static function category_page( $category_id, $slug ) {
			global $wpdb;
			$category = self::category_row( $category_id );
			if ( ! $category || ! function_exists( 'wp_easycart_post_sync' ) ) {
				return 0;
			}
			$post = array(
				'post_content' => '[ec_store groupid="' . (int) $category_id . '"]',
				'post_status'  => (int) $category->is_active ? 'publish' : 'private',
				'post_title'   => function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $category->category_name ) : $category->category_name,
				'post_type'    => 'ec_store',
			);
			if ( '' !== $slug ) {
				$post['post_name'] = $slug;
			}
			if ( (int) $category->post_id ) {
				$post_id = (int) wp_easycart_post_sync()->update( 'category', (int) $category_id, (int) $category->post_id, $post );
			} else {
				$post['post_excerpt'] = '';
				$post_id              = (int) wp_easycart_post_sync()->insert( 'category', (int) $category_id, $post );
			}
			if ( $post_id && $post_id !== (int) $category->post_id ) {
				if ( function_exists( 'wp_set_post_tags' ) ) {
					wp_set_post_tags( $post_id, array( 'category' ), true );
				}
				$wpdb->update( 'ec_category', array( 'post_id' => $post_id ), array( 'category_id' => (int) $category_id ) );
			}
			return $post_id;
		}

		/**
		 * Delete a category through the safe delete.
		 *
		 * @param int   $category_id Category.
		 * @param array $args        strategy: lift ( its subcategories move up a level; default ), move ( its products and
		 *                           subcategories go to target_id ) or cascade ( its subcategories are deleted too ); target_id;
		 *                           redirect ( default true: its page's address goes to the target's or the store page ).
		 * @return array|WP_Error trash_id, message.
		 */
		public static function delete_category( $category_id, $args = array() ) {
			if ( ! self::category_row( $category_id ) ) {
				return new WP_Error( 'wp_easycart_category_not_found', __( 'Category not found.', 'wp-easycart' ) );
			}
			$args = wp_parse_args(
				$args,
				array(
					'strategy'  => 'lift',
					'target_id' => 0,
					'redirect'  => true,
				)
			);
			if ( ! in_array( $args['strategy'], array( 'lift', 'move', 'cascade' ), true ) ) {
				return new WP_Error( 'wp_easycart_delete_strategy', __( 'That option is not available for this record.', 'wp-easycart' ) );
			}
			return self::safe_delete( 'category', $category_id, $args );
		}

		// ---- Manufacturers ----.

		/**
		 * A manufacturer row, or null.
		 *
		 * @param int $manufacturer_id Manufacturer.
		 * @return object|null
		 */
		public static function manufacturer_row( $manufacturer_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $manufacturer_id ) );
			return $row ? $row : null;
		}

		/**
		 * Make or change a manufacturer.
		 *
		 * Keys: manufacturer_id ( 0 = new ), name ( no other manufacturer may have it ), slug, safety ( EU product safety:
		 * address, country, email, website, rep_name, rep_address, rep_email; wp_easycart_product_safety::save_maker() ). Fires
		 * wpeasycart_manufacturer_added or wpeasycart_manufacturer_updated.
		 *
		 * @param array $data Manufacturer data.
		 * @return int|WP_Error Manufacturer id.
		 */
		public static function save_manufacturer( $data ) {
			global $wpdb;
			$data            = (array) $data;
			$manufacturer_id = isset( $data['manufacturer_id'] ) ? (int) $data['manufacturer_id'] : 0;
			$is_new          = $manufacturer_id <= 0;
			$existing        = $is_new ? null : self::manufacturer_row( $manufacturer_id );
			if ( ! $is_new && ! $existing ) {
				return new WP_Error( 'wp_easycart_manufacturer_not_found', __( 'Manufacturer not found.', 'wp-easycart' ) );
			}

			$name = null;
			if ( array_key_exists( 'name', $data ) || $is_new ) {
				$name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
				if ( '' === $name ) {
					return new WP_Error( 'wp_easycart_manufacturer_name', __( 'A manufacturer needs a name.', 'wp-easycart' ) );
				}
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE name = %s AND manufacturer_id != %d', $name, $manufacturer_id ) ) ) {
					return new WP_Error( 'wp_easycart_manufacturer_name_taken', __( 'A manufacturer with that name already exists.', 'wp-easycart' ) );
				}
			}
			$slug = array_key_exists( 'slug', $data ) ? sanitize_title( (string) $data['slug'] ) : '';

			if ( $is_new ) {
				if ( false === $wpdb->insert(
					'ec_manufacturer',
					array(
						'name'   => $name,
						'clicks' => 0,
					)
				) || ! $wpdb->insert_id ) {
					return new WP_Error( 'wp_easycart_manufacturer_insert', __( 'The manufacturer could not be saved.', 'wp-easycart' ) );
				}
				$manufacturer_id = (int) $wpdb->insert_id;
			} elseif ( null !== $name ) {
				$wpdb->update( 'ec_manufacturer', array( 'name' => $name ), array( 'manufacturer_id' => $manufacturer_id ) );
			}
			if ( ! empty( $data['safety'] ) && is_array( $data['safety'] ) && class_exists( 'wp_easycart_product_safety' ) ) {
				wp_easycart_product_safety::save_maker( $manufacturer_id, $data['safety'] );
			}
			if ( $is_new || null !== $name || '' !== $slug || ! (int) $existing->post_id ) {
				self::manufacturer_page( $manufacturer_id, $slug );
			}
			if ( $is_new ) {
				do_action( 'wpeasycart_manufacturer_added', $manufacturer_id );
			} else {
				do_action( 'wpeasycart_manufacturer_updated', $manufacturer_id );
			}
			return $manufacturer_id;
		}

		/**
		 * The manufacturer's store page, made or kept in step with its name and slug.
		 *
		 * @param int    $manufacturer_id Manufacturer.
		 * @param string $slug            New slug ( '' = keep ).
		 * @return int Post id.
		 */
		private static function manufacturer_page( $manufacturer_id, $slug ) {
			global $wpdb;
			$manufacturer = self::manufacturer_row( $manufacturer_id );
			if ( ! $manufacturer || ! function_exists( 'wp_easycart_post_sync' ) ) {
				return 0;
			}
			$post = array(
				'post_content' => '[ec_store manufacturerid="' . (int) $manufacturer_id . '"]',
				'post_status'  => 'publish',
				'post_title'   => function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $manufacturer->name ) : $manufacturer->name,
				'post_type'    => 'ec_store',
			);
			if ( '' !== $slug ) {
				$post['post_name'] = $slug;
			}
			if ( (int) $manufacturer->post_id ) {
				$post_id = (int) wp_easycart_post_sync()->update( 'manufacturer', (int) $manufacturer_id, (int) $manufacturer->post_id, $post );
			} else {
				$post['post_excerpt'] = '';
				$post_id              = (int) wp_easycart_post_sync()->insert( 'manufacturer', (int) $manufacturer_id, $post );
			}
			if ( $post_id && $post_id !== (int) $manufacturer->post_id ) {
				if ( function_exists( 'wp_set_post_tags' ) ) {
					wp_set_post_tags( $post_id, array( 'manufacturer' ), true );
				}
				$wpdb->update( 'ec_manufacturer', array( 'post_id' => $post_id ), array( 'manufacturer_id' => (int) $manufacturer_id ) );
			}
			return $post_id;
		}

		/**
		 * Delete a manufacturer through the safe delete.
		 *
		 * @param int   $manufacturer_id Manufacturer.
		 * @param array $args            strategy: remove ( its products are left without a manufacturer; default ) or replace
		 *                               ( they move to target_id ); target_id; redirect ( default true ).
		 * @return array|WP_Error trash_id, message.
		 */
		public static function delete_manufacturer( $manufacturer_id, $args = array() ) {
			if ( ! self::manufacturer_row( $manufacturer_id ) ) {
				return new WP_Error( 'wp_easycart_manufacturer_not_found', __( 'Manufacturer not found.', 'wp-easycart' ) );
			}
			$args = wp_parse_args(
				$args,
				array(
					'strategy'  => 'remove',
					'target_id' => 0,
					'redirect'  => true,
				)
			);
			if ( ! in_array( $args['strategy'], array( 'remove', 'replace' ), true ) ) {
				return new WP_Error( 'wp_easycart_delete_strategy', __( 'That option is not available for this record.', 'wp-easycart' ) );
			}
			return self::safe_delete( 'manufacturer', $manufacturer_id, $args );
		}

		// ---- Shared ----.

		/**
		 * Run the admin's safe delete ( loaded here when the request has no admin ). 6.0.7: public, for the option set writer.
		 *
		 * @param string $type category | manufacturer | option.
		 * @param int    $id   Record.
		 * @param array  $args strategy, target_id, redirect.
		 * @return array|WP_Error trash_id, message.
		 */
		public static function safe_delete( $type, $id, $args ) {
			if ( ! function_exists( 'wp_easycart_admin_safe_delete' ) && defined( 'EC_PLUGIN_DIRECTORY' ) ) {
				include_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_safe_delete.php';
			}
			if ( ! function_exists( 'wp_easycart_admin_safe_delete' ) ) {
				return new WP_Error( 'wp_easycart_delete_unavailable', __( 'Deleting is not available.', 'wp-easycart' ) );
			}
			$result = wp_easycart_admin_safe_delete()->execute(
				$type,
				(int) $id,
				array(
					'strategy'  => sanitize_key( (string) $args['strategy'] ),
					'target_id' => (int) $args['target_id'],
					'redirect'  => ! empty( $args['redirect'] ),
				)
			);
			if ( is_wp_error( $result ) ) {
				return new WP_Error( 'wp_easycart_delete_' . $result->get_error_code(), $result->get_error_message() );
			}
			return array(
				'trash_id' => isset( $result['trash_id'] ) ? (string) $result['trash_id'] : '',
				'message'  => isset( $result['message'] ) ? (string) $result['message'] : '',
			);
		}
	}

endif;
