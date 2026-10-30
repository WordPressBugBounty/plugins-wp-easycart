<?php
/**
 * WP EasyCart — shipping receipts on the order screen ( 6.0.6 ).
 *
 * Read only: the receipts saved for an order and its packages ( from the WP EasyCart app, through WP EasyCart PRO's app
 * API ) under the Fulfillment card's packages, with each photo's View and Download. Nothing prints while the order has
 * none. Data: wp_easycart_shipping_receipts.
 *
 * @package wp-easycart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_shipping_receipts' ) ) :

	/**
	 * The order screen's Shipping receipts block.
	 */
	class wp_easycart_admin_shipping_receipts {

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_easycart_ecv2_order_details_packages', array( __CLASS__, 'print_order_block' ), 20, 2 );
		}

		/**
		 * Action wp_easycart_ecv2_order_details_packages ( 20 ): the receipts, after the packages.
		 *
		 * @param object $order Order row.
		 * @param string $state Fulfillment state.
		 */
		public static function print_order_block( $order, $state = '' ) {
			if ( ! is_object( $order ) || empty( $order->order_id ) || ! class_exists( 'wp_easycart_shipping_receipts' ) || ! wp_easycart_shipping_receipts::ready() || ! wp_easycart_shipping_receipts::can_manage() ) {
				return;
			}
			$all = wp_easycart_shipping_receipts::for_order( (int) $order->order_id );
			if ( ! $all ) {
				return;
			}
			$rows = array();
			if ( ! $all['order']['empty'] ) {
				$rows[] = array( __( 'Order', 'wp-easycart' ), '', $all['order'] );
			}
			foreach ( $all['packages'] as $receipt ) {
				if ( ! $receipt['empty'] ) {
					$sub    = trim( $receipt['carrier'] . ( '' !== $receipt['tracking_number'] ? ' · ' . $receipt['tracking_number'] : '' ) );
					$rows[] = array( $receipt['label'], $sub, $receipt );
				}
			}
			if ( ! $rows ) {
				return;
			}
			echo '<div class="ecpk-order ecsr-receipts" id="ecsr_receipts">';
			echo '<div class="ecpk-order-head"><span class="ecpk-eyebrow">' . esc_html__( 'Shipping receipts', 'wp-easycart' ) . '</span></div>';
			echo '<ul class="ecsr-list" style="list-style:none;margin:0;padding:0;display:grid;gap:8px;">';
			foreach ( $rows as $row ) {
				self::print_row( $row[0], $row[1], $row[2] );
			}
			echo '</ul></div>';
		}

		/**
		 * One receipt.
		 *
		 * @param string $title   Order or Package N.
		 * @param string $sub     Carrier and tracking number.
		 * @param array  $receipt wp_easycart_shipping_receipts::get().
		 */
		private static function print_row( $title, $sub, $receipt ) {
			$facts = array();
			if ( '' !== $receipt['number'] ) {
				$facts[] = array( __( 'Receipt number', 'wp-easycart' ), $receipt['number'] );
			}
			if ( (float) $receipt['amount'] > 0 ) {
				$amount  = class_exists( 'wp_easycart_admin_order_screen' ) ? wp_easycart_admin_order_screen::money( $receipt['amount'] ) : number_format( (float) $receipt['amount'], 2 );
				$facts[] = array( __( 'Amount paid', 'wp-easycart' ), $amount );
			}
			if ( '' !== $receipt['date'] ) {
				$time    = strtotime( $receipt['date'] );
				$facts[] = array( __( 'Date', 'wp-easycart' ), function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( $time, 'date' ) : date_i18n( get_option( 'date_format' ), $time ) );
			}
			if ( '' !== $receipt['captured_by'] || '' !== $receipt['captured_at'] ) {
				$when    = '' !== $receipt['captured_at'] ? strtotime( $receipt['captured_at'] ) : 0;
				$when    = $when ? ( function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( $when, 'date_time' ) : date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when ) ) : '';
				$facts[] = array( __( 'Captured by', 'wp-easycart' ), implode( ' · ', array_filter( array( '' !== $receipt['captured_by'] ? $receipt['captured_by'] : __( 'Unknown', 'wp-easycart' ), $when ) ) ) );
			}
			echo '<li class="ecsr-item" style="border:1px solid var(--ecv2-g200,#e5e7eb);border-radius:10px;padding:10px 12px;background:#fff;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:10px 16px;">';
			echo '<div class="ecsr-item-main" style="flex:1 1 240px;min-width:0;">';
			echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:baseline;"><strong>' . esc_html( $title ) . '</strong>';
			if ( '' !== $sub ) {
				echo '<span style="color:var(--ecv2-g500,#6b7280);font-size:12px;">' . esc_html( $sub ) . '</span>';
			}
			echo '</div>';
			if ( $facts ) {
				echo '<dl style="display:grid;grid-template-columns:max-content minmax(0,1fr);gap:2px 12px;margin:6px 0 0;font-size:13px;">';
				foreach ( $facts as $fact ) {
					echo '<dt style="color:var(--ecv2-g500,#6b7280);">' . esc_html( $fact[0] ) . '</dt><dd style="margin:0;">' . esc_html( $fact[1] ) . '</dd>';
				}
				echo '</dl>';
			}
			if ( '' !== $receipt['note'] ) {
				echo '<p style="margin:6px 0 0;font-size:13px;white-space:pre-line;">' . esc_html( $receipt['note'] ) . '</p>';
			}
			echo '</div>';
			if ( $receipt['has_photo'] ) {
				$view = wp_easycart_shipping_receipts::download_url( $receipt['order_id'], $receipt['shipment_id'] );
				$save = wp_easycart_shipping_receipts::download_url( $receipt['order_id'], $receipt['shipment_id'], true );
				echo '<div class="ecsr-item-photo" style="display:flex;align-items:center;gap:10px;flex:0 0 auto;margin-left:auto;">';
				echo '<a href="' . esc_url( $view ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $view ) . '" alt="' . esc_attr__( 'Receipt photo', 'wp-easycart' ) . '" loading="lazy" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid var(--ecv2-g200,#e5e7eb);display:block;"></a>';
				echo '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $view ) . '" target="_blank" rel="noopener">' . esc_html__( 'View photo', 'wp-easycart' ) . '</a>';
				echo '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost" href="' . esc_url( $save ) . '">' . esc_html__( 'Download', 'wp-easycart' ) . '</a>';
				echo '</div>';
			}
			echo '</li>';
		}
	}

	wp_easycart_admin_shipping_receipts::init();

endif;
