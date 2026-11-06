<?php
/**
 * WP EasyCart — the one way to change a product's or a variation's stock from code ( 6.0.7 ).
 *
 * The static class wp_easycart_inventory holds what Products › Inventory's central helper did
 * ( wp_easycart_admin_inventory::apply_stock_change(), which now calls change() ): the quantity is written, a variation's
 * change rolls up into its product's total and wpeasycart_inventory_stock_changed fires, which low stock emails
 * ( ec_notifications ) and WP EasyCart PRO's stock history listen to. Moved to core so requests without the admin ( the
 * WP EasyCart API, WP EasyCart for Zapier ) reach it without loading admin files.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_inventory' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Stock changes.
	 */
	class wp_easycart_inventory {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * Apply a stock change to a product or a variation row and broadcast it.
		 *
		 * An adjustment is one UPDATE that adds to what is stored, so two changes at the same moment both count.
		 *
		 * @param array $args {
		 *   @type int    $product_id            Required.
		 *   @type int    $optionitemquantity_id 0 for product-level stock.
		 *   @type string $mode                  'set' or 'adjust'.
		 *   @type int    $value                 New quantity ( set ) or delta ( adjust ).
		 *   @type string $reason                Machine key, e.g. manual-set, manual-add, manual-remove,
		 *                                       tracking-started, received, recount, damaged, correction,
		 *                                       restock-refund, order, import.
		 *   @type string $source                manual | manual-set | order | import | square | api.
		 *                                       manual-set marks an absolute quantity typed by a merchant
		 *                                       ( so history can say "set" even when a reason was chosen ).
		 *   @type string $note                  Optional free-text note.
		 *   @type int    $floor                 Optional lowest quantity a removal may leave, e.g. 0 ( since 6.0.0 ).
		 * }
		 * @return array|false Change data on success ( old_quantity, new_quantity, delta, ... ); false when the product or
		 *                     variation is not there or the database refused the write.
		 */
		public static function change( $args ) {
			global $wpdb;

			$args = wp_parse_args(
				$args,
				array(
					'product_id'            => 0,
					'optionitemquantity_id' => 0,
					'mode'                  => 'set',
					'value'                 => 0,
					'reason'                => 'manual-set',
					'source'                => 'manual',
					'note'                  => '',
					'floor'                 => null,
				)
			);

			$product_id = (int) $args['product_id'];
			$oiq_id     = (int) $args['optionitemquantity_id'];
			$value      = (int) $args['value'];
			if ( $product_id <= 0 ) {
				return false;
			}

			if ( $oiq_id > 0 ) {
				$old = $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM ec_optionitemquantity WHERE optionitemquantity_id = %d AND product_id = %d', $oiq_id, $product_id ) );
			} else {
				$old = $wpdb->get_var( $wpdb->prepare( 'SELECT stock_quantity FROM ec_product WHERE product_id = %d', $product_id ) );
			}
			if ( null === $old ) {
				return false;
			}
			$old    = (int) $old;
			$adjust = ( 'adjust' === $args['mode'] );
			$floor  = ( $adjust && $value < 0 && null !== $args['floor'] ) ? (int) $args['floor'] : null;

			if ( $oiq_id > 0 ) {
				if ( ! $adjust ) {
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET quantity = %d WHERE optionitemquantity_id = %d AND product_id = %d', $value, $oiq_id, $product_id ) );
				} elseif ( null !== $floor ) {
					/* A removal never pushes stock below the floor ( and never lowers stock that is already below it ). */
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET quantity = GREATEST( quantity + %d, LEAST( quantity, %d ) ) WHERE optionitemquantity_id = %d AND product_id = %d', $value, $floor, $oiq_id, $product_id ) );
				} else {
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET quantity = quantity + %d WHERE optionitemquantity_id = %d AND product_id = %d', $value, $oiq_id, $product_id ) );
				}
				if ( false === $done ) {
					return false;
				}
				$new = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM ec_optionitemquantity WHERE optionitemquantity_id = %d', $oiq_id ) );
				// A product that counts stock per variation keeps its total: wp_easycart_variants::rollup_stock()'s rule ( enabled
				// variations, an untracked one counting 1 ) in one UPDATE, so a second change at the same moment is not lost. A product
				// that counts its stock as a whole keeps it.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = ( SELECT COALESCE( SUM( CASE WHEN is_stock_tracking_enabled = 1 THEN quantity ELSE 1 END ), 0 ) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 ) WHERE product_id = %d AND use_optionitem_quantity_tracking = 1', $product_id, $product_id ) );
			} else {
				if ( ! $adjust ) {
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = %d WHERE product_id = %d', $value, $product_id ) );
				} elseif ( null !== $floor ) {
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = GREATEST( stock_quantity + %d, LEAST( stock_quantity, %d ) ) WHERE product_id = %d', $value, $floor, $product_id ) );
				} else {
					$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET stock_quantity = stock_quantity + %d WHERE product_id = %d', $value, $product_id ) );
				}
				if ( false === $done ) {
					return false; /* e.g. a number past the column's range */
				}
				$new = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT stock_quantity FROM ec_product WHERE product_id = %d', $product_id ) );
			}
			if ( $adjust && null === $floor ) {
				// What this change did is exactly the value; what was there before is worked back from the stock read after it, so
				// another change landing between the two reads never shows in this change's delta.
				$old = $new - $value;
			}

			$change = array(
				'product_id'            => $product_id,
				'optionitemquantity_id' => $oiq_id,
				'old_quantity'          => $old,
				'new_quantity'          => $new,
				'delta'                 => $new - $old,
				'reason'                => sanitize_key( $args['reason'] ),
				'source'                => sanitize_key( $args['source'] ),
				'note'                  => sanitize_text_field( $args['note'] ),
				'user_id'               => get_current_user_id(),
			);

			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::stock_changed(); /* the store's cached product rows hold the stock */
			}

			/**
			 * Fires after any inventory quantity write made through the
			 * central helper. PRO hooks this to record ec_inventory_log
			 * entries. Third parties may hook it for sync purposes.
			 *
			 * @param array $change See wp_easycart_inventory::change().
			 */
			do_action( 'wpeasycart_inventory_stock_changed', $change );

			return $change;
		}
	}

endif;
