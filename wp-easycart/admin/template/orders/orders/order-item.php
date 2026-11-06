<?php
/**
 * Order line item.
 *
 * The picture, the title ( linked to the product while it exists ), where the line stands ( shipped, refunded, its
 * packages ), its options, then quantity × price, the line total and the edit / remove actions. Every element id, class
 * and hook the WP EasyCart PRO line edit uses is kept; PRO's add-line answer includes this file on its own, so everything
 * the order screen passes in ( $ecodv2_live_product_ids, $ecodv2_line_state ) is optional.
 *
 * @since 6.0.0
 * @since 6.0.2 Picture, quantity and shipping state; labelled action buttons.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$advanced_options = $wpdb->get_results( $wpdb->prepare( "SELECT ec_order_option.* FROM ec_order_option WHERE ec_order_option.orderdetail_id = %s ORDER BY order_option_id", $line_item->orderdetail_id ));
if( $advanced_options ){
	$order_detail_row = $wpdb->get_row( $wpdb->prepare( "SELECT ec_orderdetail.is_deconetwork, ec_orderdetail.deconetwork_id, ec_orderdetail.deconetwork_name, ec_orderdetail.deconetwork_product_code, ec_orderdetail.deconetwork_options, ec_orderdetail.deconetwork_color_code, ec_orderdetail.product_id, ec_orderdetail.deconetwork_image_link FROM ec_orderdetail WHERE ec_orderdetail.orderdetail_id = %d", $line_item->orderdetail_id ) );
	if( $order_detail_row !== false && $order_detail_row->is_deconetwork ){
		$deconetwork1 = new stdClass( );
		$deconetwork1->orderdetail_id = $line_item->orderdetail_id;
		$deconetwork1->option_name = __( 'DecoNetwork ID', 'wp-easycart' ) . ': ';
		$deconetwork1->optionitem_name = "";
		$deconetwork1->option_type = "text";
		$deconetwork1->option_value = $order_detail_row->deconetwork_id;
		$deconetwork1->option_price_change = "";

		$advanced_options[] = $deconetwork1;

		$deconetwork2 = new stdClass( );
		$deconetwork2->option_name = __( 'DecoNetwork Name', 'wp-easycart' ) . ': ';
		$deconetwork2->optionitem_name = "";
		$deconetwork2->option_type = "text";
		$deconetwork2->option_value =  $order_detail_row->deconetwork_name;
		$deconetwork2->option_price_change = "";
		$advanced_options[] = $deconetwork2;

		$deconetwork3 = new stdClass( );
		$deconetwork3->option_name = __( 'DecoNetwork Product Code', 'wp-easycart' ) . ': ';
		$deconetwork3->optionitem_name = "";
		$deconetwork3->option_type = "text";
		$deconetwork3->option_value = $order_detail_row->deconetwork_product_code;
		$deconetwork3->option_price_change = "";
		$advanced_options[] = $deconetwork3;

		$deconetwork4 = new stdClass( );
		$deconetwork4->option_name = __( 'DecoNetwork Options', 'wp-easycart' ) . ': ';
		$deconetwork4->optionitem_name = "";
		$deconetwork4->option_type = "text";
		$deconetwork4->option_value = $order_detail_row->deconetwork_options;
		$deconetwork4->option_price_change = "";
		$advanced_options[] = $deconetwork4;

		$deconetwork5 = new stdClass( );
		$deconetwork5->option_name = __( 'DecoNetwork Color Code', 'wp-easycart' ) . ': ';
		$deconetwork5->optionitem_name = "";
		$deconetwork5->option_type = "text";
		$deconetwork5->option_value = $order_detail_row->deconetwork_color_code;
		$deconetwork5->option_price_change = "";
		$advanced_options[] = $deconetwork5;

		$deconetwork6 = new stdClass( );
		$deconetwork6->option_name = __( 'DecoNetwork Image Link', 'wp-easycart' ) . ': ';
		$deconetwork6->optionitem_name = "";
		$deconetwork6->option_type = "text";
		$deconetwork6->option_value = $order_detail_row->deconetwork_image_link;
		$deconetwork6->option_price_change = "";
		$advanced_options[] = $deconetwork6;
	}
}
$ecodv2_line_image = class_exists( 'wp_easycart_admin_order_screen' ) ? wp_easycart_admin_order_screen::line_image( $line_item ) : '';
$ecodv2_state      = ( isset( $ecodv2_line_state ) && is_array( $ecodv2_line_state ) ) ? $ecodv2_line_state : null;
$ecodv2_line_qty   = (int) $line_item->quantity;
$ecodv2_line_refd  = isset( $line_item->refunded_quantity ) ? (int) $line_item->refunded_quantity : 0;
$ecodv2_line_pack  = ! empty( $ecodv2_pack );
?>
<div class="ec_admin_order_details_line_item ecodv2-line<?php echo ( $ecodv2_line_refd > 0 && $ecodv2_line_refd >= $ecodv2_line_qty ) ? ' is-refunded' : ''; ?><?php echo $ecodv2_line_pack ? ' has-pack' : ''; ?>" id="ec_admin_order_details_line_item_<?php echo esc_attr( $line_item->orderdetail_id ); ?>"<?php if ( $ecodv2_state ) { ?> data-state="<?php echo esc_attr( $ecodv2_state['group'] ); ?>"<?php } ?>>

	<?php if ( $ecodv2_line_pack ) { ?>
	<?php /* 6.0.2: a Packed tick while the order is being packed ( saved on the order line, packed_quantity ). */ ?>
	<label class="ecodv2-pack-check"><input type="checkbox" data-ecodv2-pack="<?php echo esc_attr( $line_item->orderdetail_id ); ?>"<?php checked( ! empty( $ecodv2_pack_checked ) ); ?> /><span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: product name. */ __( 'Packed: %s', 'wp-easycart' ), wp_strip_all_tags( wp_unslash( $line_item->title ) ) ) ); ?></span></label>
	<?php } ?>

	<div class="ecodv2-line-thumb<?php echo '' === $ecodv2_line_image ? ' is-empty' : ''; ?>" aria-hidden="true">
		<?php if ( '' !== $ecodv2_line_image ) { ?>
		<img src="<?php echo esc_url( $ecodv2_line_image ); ?>" alt="" loading="lazy" decoding="async" />
		<?php } else { ?>
		<span class="dashicons dashicons-<?php echo esc_attr( ! empty( $line_item->is_download ) ? 'download' : ( ! empty( $line_item->is_giftcard ) ? 'money-alt' : 'products' ) ); ?>"></span>
		<?php } ?>
		<?php if ( $ecodv2_line_qty > 1 ) { ?><span class="ecodv2-line-qty-badge"><?php echo esc_html( (string) $ecodv2_line_qty ); ?></span><?php } ?>
	</div>

	<div class="ec_admin_order_details_item_details">
		<?php
		/* 6.0.0: link the title to the product editor while the product still exists. The order details
		   screen passes $ecodv2_live_product_ids ( one batched query ); the PRO add-line AJAX response
		   includes this file on its own, so fall back to a single lookup there. Custom lines ( product_id 0 )
		   and deleted products stay plain text. The title span keeps its ID for the PRO line edit repaint. */
		$ecodv2_item_product_id = ( isset( $line_item->product_id ) ) ? (int) $line_item->product_id : 0;
		$ecodv2_item_product_exists = false;
		if ( $ecodv2_item_product_id > 0 ) {
			if ( isset( $ecodv2_live_product_ids ) && is_array( $ecodv2_live_product_ids ) ) {
				$ecodv2_item_product_exists = in_array( $ecodv2_item_product_id, $ecodv2_live_product_ids, true );
			} else {
				$ecodv2_item_product_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $ecodv2_item_product_id ) );
			}
		}
		if ( $ecodv2_item_product_exists ) { ?>
		<a class="ecodv2-line-title-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . $ecodv2_item_product_id ) ); ?>" target="_blank" rel="noopener"><span id="ec_admin_order_details_item_title_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>" class="ecodv2-line-title"><?php echo wp_easycart_escape_html( $line_item->title ); ?></span><span class="dashicons dashicons-external ecodv2-line-title-ext" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Open product in a new tab', 'wp-easycart' ); ?></span></a>
		<?php } else { ?>
		<span id="ec_admin_order_details_item_title_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>" class="ecodv2-line-title"><?php echo wp_easycart_escape_html( $line_item->title ); ?></span>
		<?php } ?>
		<?php
		if ( $ecodv2_line_refd > 0 ) {
			if ( $ecodv2_line_refd >= $ecodv2_line_qty ) {
				echo ' <span class="ecodv2-chip ecodv2-chip-refunded">' . esc_html__( 'Refunded', 'wp-easycart' ) . '</span>';
			} else {
				/* translators: 1: units refunded, 2: units on the line. */
				echo ' <span class="ecodv2-chip ecodv2-chip-refunded">' . esc_html( sprintf( __( '%1$d of %2$d refunded', 'wp-easycart' ), $ecodv2_line_refd, $ecodv2_line_qty ) ) . '</span>';
			}
		}
		/* Where the line stands when part of it has shipped, and the packages it is in ( the group heading says the rest ). */
		if ( $ecodv2_state && $ecodv2_state['quantity'] > 0 ) {
			if ( 'ship' === $ecodv2_state['group'] && $ecodv2_state['shipped'] > 0 ) {
				/* translators: 1: units shipped, 2: units on the line. */
				echo ' <span class="ecodv2-chip ecodv2-chip-ship">' . esc_html( sprintf( __( '%1$d of %2$d shipped', 'wp-easycart' ), (int) $ecodv2_state['shipped'], (int) $ecodv2_state['quantity'] ) ) . '</span>';
			}
		}
		/* 6.0.2 bug round 6: the package chip sits in a holder the page fills again after the packages change ( ecodv2_screen_refresh() ). */
		if ( $ecodv2_state ) {
			$ecodv2_pkg_text = class_exists( 'wp_easycart_admin_order_screen' ) && method_exists( 'wp_easycart_admin_order_screen', 'line_packages_text' ) ? wp_easycart_admin_order_screen::line_packages_text( $ecodv2_state ) : '';
			echo '<span class="ecodv2-line-pkgs" data-ecodv2-line-pkgs="' . esc_attr( (int) $line_item->orderdetail_id ) . '">' . ( '' !== $ecodv2_pkg_text ? ' <span class="ecodv2-chip ecodv2-chip-muted">' . esc_html( $ecodv2_pkg_text ) . '</span>' : '' ) . '</span>';
		}
		// Offers v2: fulfillment + applied-offer chips for this line.
		if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() ) {
			$wpec_line_offer_bits = array();
			if ( isset( $line_item->is_free_gift ) && $line_item->is_free_gift ) {
				$wpec_line_offer_bits[] = '<span class="ecodv2-chip ecodv2-chip-gift">' . wp_easycart_offers_text( 'cart_offers', 'gift_line_label' ) . '</span>';
			}
			if ( isset( $line_item->bundle_group_key ) && '' != $line_item->bundle_group_key ) {
				$wpec_line_offer_bits[] = '<span class="ecodv2-chip ecodv2-chip-bundle">' . wp_easycart_offers_text( 'cart_offers', 'bundle_line_label' ) . ' #' . esc_attr( substr( $line_item->bundle_group_key, 0, 6 ) ) . '</span>';
			}
			$wpec_line_offers = ( isset( $line_item->applied_offers ) && '' != $line_item->applied_offers ) ? json_decode( (string) $line_item->applied_offers, true ) : false;
			if ( is_array( $wpec_line_offers ) ) {
				foreach ( $wpec_line_offers as $wpec_line_offer ) {
					if ( isset( $wpec_line_offer['label'] ) && isset( $wpec_line_offer['amount'] ) && (float) $wpec_line_offer['amount'] > 0 ) {
						$wpec_line_offer_bits[] = '<span class="ecodv2-chip ecodv2-chip-offer">' . esc_attr( $wpec_line_offer['label'] ) . ' &minus;' . esc_attr( $GLOBALS['currency']->get_currency_display( (float) $wpec_line_offer['amount'], false ) ) . '</span>';
					}
				}
			}
			if ( count( $wpec_line_offer_bits ) > 0 ) {
				echo '<div class="ec_admin_order_details_line_item_offers ecodv2-line-chips">' . implode( ' ', $wpec_line_offer_bits ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each chip is escaped as it is built.
			}
		}
		?>
		<div class="ecodv2-item-meta">
		<?php if ( '' !== trim( (string) $line_item->model_number ) ) { ?>
		<div class="ec_details_option_label"><?php esc_html_e( 'SKU', 'wp-easycart' ); ?>:</div> <div class="ec_details_option_value" id="ec_admin_order_details_item_model_number_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>"><?php echo esc_html( $line_item->model_number ); ?></div>
		<?php } else { ?>
		<div class="ec_details_option_value ecodv2-legacy-hidden" id="ec_admin_order_details_item_model_number_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>"></div>
		<?php } ?>
		<?php
		if( $line_item->subscription_signup_fee > 0 ){
			echo '<div class="ec_details_option_label">' . esc_attr__( 'Sign Up Fee', 'wp-easycart' ) . ':</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_fee_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ';
			/* 6.0.5: in the store's own format ( it was always a point and two decimals, the symbol only when before ). */
			echo esc_html( $GLOBALS['currency']->get_currency_display( (float) $line_item->subscription_signup_fee, false ) );
			echo '</div>';
		}
		if( $line_item->optionitem_label_1 || $line_item->optionitem_name_1 ){
			if( $line_item->optionitem_label_1 )
				echo '<div class="ec_details_option_label">' . esc_attr( wp_easycart_option_names::recorded( $line_item->optionitem_label_1, $line_item->orderdetail_id ) ).':</div> ';
			else
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ' 1:</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_name_1_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->optionitem_name_1 ) . '</div>';
		}
		if( $line_item->optionitem_label_2 || $line_item->optionitem_name_2 ){
			if($line_item->optionitem_label_2)
				echo '<div class="ec_details_option_label">' . esc_attr( wp_easycart_option_names::recorded( $line_item->optionitem_label_2, $line_item->orderdetail_id ) ) . ':</div> ';
			else
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ' 2:</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_name_2_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->optionitem_name_2 ) . '</div>';
		}
		if( $line_item->optionitem_label_3 || $line_item->optionitem_name_3 ){
			if($line_item->optionitem_label_3)
				echo '<div class="ec_details_option_label">' . esc_attr( wp_easycart_option_names::recorded( $line_item->optionitem_label_3, $line_item->orderdetail_id ) ) . ':</div> ';
			else
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ' 3:</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_name_3_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->optionitem_name_3 ) . '</div>';
		}
		if( $line_item->optionitem_label_4 || $line_item->optionitem_name_4 ){
			if($line_item->optionitem_label_4)
				echo '<div class="ec_details_option_label">' . esc_attr( wp_easycart_option_names::recorded( $line_item->optionitem_label_4, $line_item->orderdetail_id ) ) . ':</div> ';
			else
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ' 4:</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_name_4_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->optionitem_name_4 ) . '</div>';
		}
		if( $line_item->optionitem_label_5 || $line_item->optionitem_name_5 ){
			if($line_item->optionitem_label_5)
				echo '<div class="ec_details_option_label">' . esc_attr( wp_easycart_option_names::recorded( $line_item->optionitem_label_5, $line_item->orderdetail_id ) ) . ':</div> ';
			else
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ' 5:</div> ';
			echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_optionitem_name_5_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->optionitem_name_5 ) . '</div>';
		}
		$is_download_allowed = true;
		foreach( $advanced_options as $advanced_option ){
			if ( isset( $advanced_option->optionitem_allow_download ) && ! $advanced_option->optionitem_allow_download ) {
				$is_download_allowed = false;
			}
			if ( $advanced_option->option_name ) {
				echo '<div class="ec_details_option_label">' . esc_attr( $advanced_option->option_name ) . ':</div> ';
			} else {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Option', 'wp-easycart' ) . ':</div> ';
			}
			if ( $advanced_option->option_type == 'file' ) {
				/* Gated download ( login + manage_options / wpec_orders ); the direct data-directory URL is only a fallback if the class is unavailable. */
				if ( class_exists( 'wp_easycart_admin_order_uploads' ) ) {
					$ec_upload_url = wp_easycart_admin_order_uploads::url( $line_item->orderdetail_id, $advanced_option->option_value );
				} else {
					$ec_upload_url = plugins_url( '/wp-easycart-data/products/uploads/' . $advanced_option->option_value, EC_PLUGIN_DATA_DIRECTORY );
				}
				$ec_upload_parts = explode( '/', (string) $advanced_option->option_value );
				$ec_upload_name = ( count( $ec_upload_parts ) > 1 ) ? $ec_upload_parts[ count( $ec_upload_parts ) - 1 ] : (string) $advanced_option->option_value;
				if ( class_exists( 'wp_easycart_admin_order_uploads' ) && ! wp_easycart_admin_order_uploads::file_available( $advanced_option->option_value ) ) {
					echo '<div class="ec_details_option_value"> <span class="ecodv2-file-missing" title="' . esc_attr__( 'The store did not keep this file when the item was added to the cart ( usually a file type or size uploads do not accept ), or it was deleted later. Ask the customer to send it again.', 'wp-easycart' ) . '"><span class="dashicons dashicons-warning"></span>' . esc_html__( 'File not received', 'wp-easycart' ) . '</span> <span class="ec_details_option_filename">(' . esc_html( $ec_upload_name ) . ')</span>';
				} else {
					echo '<div class="ec_details_option_value"> <a href="' . esc_url( $ec_upload_url ) . '" target="_blank" title="' . esc_attr( $ec_upload_name ) . '">' . esc_html__( 'Download File', 'wp-easycart' ) . '</a> <span class="ec_details_option_filename">(' . esc_html( $ec_upload_name ) . ')</span>';
				}
			} else if( $advanced_option->option_type == "grid" ) {
				echo '<div class="ec_details_option_value"> ' . esc_attr( $advanced_option->optionitem_name ) . ' (' . esc_attr( $advanced_option->option_value ) . ')';
			} else {
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_adv_optionitem_' . esc_attr( $line_item->orderdetail_id ) . '_' . esc_attr( isset( $advanced_option->order_option_id ) ? $advanced_option->order_option_id : '' ) . '"> ' . esc_attr( $advanced_option->option_value );
			}

			if ( ! empty( $advanced_option->optionitem_enable_custom_price_label ) && ( $advanced_option->optionitem_price != 0 || ( isset( $advanced_option->optionitem_price ) && $advanced_option->optionitem_price != 0 ) || ( isset( $advanced_option->optionitem_price_onetime ) && $advanced_option->optionitem_price_onetime != 0 ) ) ) {
				echo '<span class="ec_details_option_pricing">' . esc_attr( $advanced_option->optionitem_custom_price_label ) . '</span>';
			} else if ( isset( $advanced_option->optionitem_price ) && $advanced_option->optionitem_price > 0 ) {
				echo '<span class="ec_details_option_pricing"> (+' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->optionitem_price, false ) ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
			} else if ( isset( $advanced_option->optionitem_price ) && $advanced_option->optionitem_price < 0 ) {
				echo '<span class="ec_details_option_pricing"> (' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->optionitem_price, false ) ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
			} else if ( isset( $advanced_option->optionitem_price_onetime ) && $advanced_option->optionitem_price_onetime > 0 ) {
				echo '<span class="ec_details_option_pricing"> (+' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->optionitem_price_onetime, false ) ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
			} else if ( isset( $advanced_option->optionitem_price_onetime ) && $advanced_option->optionitem_price_onetime < 0 ) {
				echo '<span class="ec_details_option_pricing"> (' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->optionitem_price_onetime, false ) ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
			} else if ( isset( $advanced_option->optionitem_price_override ) && $advanced_option->optionitem_price_override > -1 ) {
				echo '<span class="ec_details_option_pricing"> (' . wp_easycart_language( )->get_text( 'cart', 'cart_item_new_price_option' ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->optionitem_price_override, false ) ) . ')</span>';
			} else if ( '' !== (string) $advanced_option->option_price_change && $advanced_option->option_price_change != '0.000' && $advanced_option->option_price_change == (string) number_format( (float) $advanced_option->option_price_change, 3, '.', '' ) ) {
				echo '<span class="ec_details_option_pricing"> ' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option->option_price_change, false ) ) . '</span>';
			} else if ( '' !== (string) $advanced_option->option_price_change && $advanced_option->option_price_change != '0.000' ) {
				echo '<span class="ec_details_option_pricing"> ' . esc_attr( $advanced_option->option_price_change ) . '</span>';
			}

			echo '</div>';
		}

		if( $line_item->is_giftcard ){
			if( $line_item->giftcard_id ){
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Gift Card ID', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_giftcard_id_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->giftcard_id ) . '</div>';
			}
			if($line_item->gift_card_email) {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Gift Card Send to Email', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_gift_card_email_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->gift_card_email ) . '</div>';
			}
			if($line_item->gift_card_to_name) {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Gift Card To', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_gift_card_to_name_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->gift_card_to_name ) . '</div>';
			}
			if($line_item->gift_card_from_name) {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Gift Card From', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_gift_card_from_name_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->gift_card_from_name ) . '</div>';
			}
			if($line_item->gift_card_message) {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Gift Card Message', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value" id="ec_admin_order_details_item_gift_card_message_display_' . esc_attr( $line_item->orderdetail_id ) . '"> ' . esc_attr( $line_item->gift_card_message ) . '</div>';
			}
			if($line_item->gift_card_email) {
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Manage', 'wp-easycart' ) . ':</div> ';
				/* 6.0.0: the address travels with the link so the confirmation can name it, and the label is translatable. */
				echo '<div class="ec_details_option_value"><a href="#" class="ecodv2-giftcard-resend" data-email="' . esc_attr( $line_item->gift_card_email ) . '" onclick="return ec_admin_resend_giftcard(' . esc_attr( $line_item->order_id ) . ', ' . esc_attr( $line_item->orderdetail_id ) . ', this );">' . esc_html__( 'Resend Gift Card Email', 'wp-easycart' ) . '</a></div>';
			}
		}

		if( $line_item->is_download ){
			if ( ! $is_download_allowed ) {
				echo '<div id="ec_details_option_no_downloads_' . esc_attr( $line_item->orderdetail_id ) . '" class="ecodv2-download-off">';
					echo '<div class="ec_details_option_label">' . esc_attr__( 'Download turned off by a choice on this line.', 'wp-easycart' ) . '</div> ';
					echo '<div class="ec_details_option_value"><button type="button" class="ecv2-btn ecv2-btn-sm" onclick="ec_admin_enable_download_item(\'' . esc_attr( $line_item->orderdetail_id ) . '\'); return false;">' . esc_html__( 'Enable Download', 'wp-easycart' ) . '</button></div>';
				echo '</div>';
			}
			if ( ! $is_download_allowed ) {
				echo '<div id="ec_details_option_yes_downloads_' . esc_attr( $line_item->orderdetail_id ) . '" style="display:none;">';
			}
			if( $line_item->is_amazon_download == 1 ){
				if( $line_item->amazon_key ){
					echo '<div class="ec_details_option_label">' . esc_attr__( 'Download File Name (S3 Server)', 'wp-easycart' ) . ':</div> ';
					echo '<div class="ec_details_option_value"> ' . esc_attr( $line_item->amazon_key ) . '</div>';
				}
			}else{
				if( $line_item->download_file_name ){
					echo '<div class="ec_details_option_label">' . esc_attr__( 'Download File Name (Web Server)', 'wp-easycart' ) . ':</div> ';
					echo '<div class="ec_details_option_value"> ' . esc_attr( $line_item->download_file_name ) . '</div>';
				}
			}
			if( $line_item->maximum_downloads_allowed ){
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Max Downloads Allowed', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value"> ' . esc_attr( $line_item->maximum_downloads_allowed ) . '</div>';
			}
			if( $line_item->download_timelimit_seconds ){
				echo '<div class="ec_details_option_label">' . esc_attr__( 'Download Time (seconds)', 'wp-easycart' ) . ':</div> ';
				echo '<div class="ec_details_option_value"> ' . esc_attr( $line_item->download_timelimit_seconds ) . '</div>';
			}
			echo '<div class="ecodv2-download-key"><div class="ec_details_option_label">' . esc_attr__( 'Unique Download ID (view manage downloads to find key)', 'wp-easycart' ) . ':</div>';
			echo '<div class="ec_details_option_value">';
			echo '<select class="ec_order_download_key select2" style="width:100% !important;" data-orderdetail-id="' . esc_attr( $line_item->orderdetail_id ) . '" aria-label="' . esc_attr__( 'Download key', 'wp-easycart' ) . '">';
			echo '<option value="0">' . esc_attr__( 'Select Download', 'wp-easycart' ) . '</option>';
			if( $line_item->download_key != '0' ){
				echo '<option value="' . esc_attr( $line_item->download_key ) . '" selected="selected">' . esc_attr( $line_item->download_key ) . '</option>';
			}
			echo '</select>';
			echo '</div></div>';
			if ( ! $is_download_allowed ) {
				echo '</div>';
			}
		}

		if( $line_item->subscription_id != 0 ){
			echo '<div class="ec_details_option_label">' . esc_attr__( 'Subscription ID', 'wp-easycart' ) . ' (' . esc_attr( $line_item->subscription_id ) . '):</div> ';
			echo '<div class="ec_details_option_value"><a href="admin.php?page=wp-easycart-orders&subpage=subscriptions&subscription_id=' . esc_attr( $line_item->subscription_id ) . '&ec_admin_form_action=edit" target="_blank">' . esc_attr__( 'View Subscription Information', 'wp-easycart' ) . '</a></div>';
		}

		do_action( 'wp_easycart_admin_order_details_item', $line_item );

		?>
		</div><?php /* .ecodv2-item-meta */ ?>
	</div>

	<?php
	/* Quantity × unit price and the line total. WP EasyCart PRO rewrites both by id after a line edit, in the same shape.
	   6.0.5: both in the store's own format ( number_format( …, 2 ) gave every store a point, a comma for thousands and two
	   decimals, so a euro store read "18.00€" beside totals of "70,43€" ); the filter now gets the amount as the receipts pass it. */
	$ecodv2_unit_display  = apply_filters( 'wp_easycart_cart_item_unit_price_display', $GLOBALS['currency']->get_currency_display( (float) $line_item->unit_price, false ), $line_item->product_id );
	?>
	<div class="ec_admin_order_details_item_price" id="ec_admin_order_details_item_price_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>"><?php echo esc_html( $line_item->quantity ); ?><span> x </span><?php echo esc_html( $ecodv2_unit_display ); ?></div>
	<div class="ec_admin_order_details_item_total" id="ec_admin_order_details_item_total_display_<?php echo esc_attr( $line_item->orderdetail_id ); ?>"><?php echo esc_html( $GLOBALS['currency']->get_currency_display( (float) $line_item->total_price, false ) ); ?></div>

	<div class="ec_admin_order_details_item_actions">
		<?php $delete_line_action = apply_filters( 'wp_easycart_admin_order_details_delete_line_action', 'show_pro_required' ); ?>
		<?php $edit_line_action = apply_filters( 'wp_easycart_admin_order_details_edit_line_action', 'show_pro_required' ); ?>
		<?php $ecodv2_line_name = wp_strip_all_tags( wp_unslash( $line_item->title ) ); ?>
		<?php /* Buttons ( keyboard and screen readers ); the ids and dashicons classes stay for the PRO line edit. */ ?>
		<button type="button" class="dashicons-before dashicons-edit ecodv2-line-act" onclick="ecodv2_open_line_modal( '<?php echo esc_attr( $line_item->orderdetail_id ); ?>', '<?php echo esc_attr( $edit_line_action ); ?>' ); return false;" id="ec_admin_order_line_edit_<?php echo esc_attr( $line_item->orderdetail_id ); ?>" title="<?php esc_attr_e( 'Edit line', 'wp-easycart' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Edit %s', 'wp-easycart' ), $ecodv2_line_name ) ); ?>"></button>
		<button type="button" class="dashicons-before dashicons-trash ecodv2-line-act" onclick="ecodv2_confirm_line_delete( '<?php echo esc_attr( $line_item->orderdetail_id ); ?>', this, '<?php echo esc_attr( $delete_line_action ); ?>' ); return false;" title="<?php esc_attr_e( 'Remove line', 'wp-easycart' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Remove %s', 'wp-easycart' ), $ecodv2_line_name ) ); ?>"></button>
	</div>

	<?php do_action( 'wp_easycart_admin_order_details_line_item_end', $line_item ); ?>
</div>
