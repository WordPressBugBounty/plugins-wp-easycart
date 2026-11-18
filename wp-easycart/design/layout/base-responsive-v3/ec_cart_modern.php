<?php
/**
 * The classic checkout's cart page in the one-page checkout's cart look ( 6.0.6, Matt: "the one on the single page layout looks so
 * much better, we can just use that design by default" ).
 *
 * Drawn by ec_cartpage::display_cart() while the cart page look is Modern ( ec_cartpage::cart_page_template(): Settings › Design ›
 * Cart & checkout look, ec_option_cart_page_look ) and the store has no copy of ec_cart.php in wp-easycart-data. Everything the
 * table ( ec_cart.php ) shows is here, with the ids and functions the cart's scripts use: the lines are the one-page cart's cards
 * ( ec_cart_v2.php: the − / + stepper saves on change, Remove under it ) with the coupon ( or the Offers code box ), gift card and
 * shipping estimate under them, and beside them a summary box holding the totals lines ( ec_cart_totals.php ), the express buttons,
 * Checkout ( the checkout_info step ) and Continue shopping. Two columns as the table had ( Matt: "The checkout button would end up
 * miles down the page if someone added 5-10 items to the cart" ), one column on the screen sizes Settings › Design › Cart & checkout
 * look sets to one ( data-wpec-one-column, ec-store.css ).
 *
 * @package WP_EasyCart
 * @since   6.0.6
 */

if ( ! isset( $cartpage ) ) {
	$cartpage = $this;
}
/* A one-page checkout phrase, or the English until the store's wording has it ( as ec_cart_v2.php ). */
$wpec_cart_text = function( $key, $fallback ) {
	$text = wp_easycart_language()->get_text( 'cart_onepage', $key );
	return ( is_string( $text ) && '' !== trim( $text ) ) ? $text : $fallback;
};
/* A phrase of any section, or the English until the store's wording has it ( 6.0.6: the "or pay with" line and the phone rows ). */
$wpec_cart_phrase = function( $section, $key, $fallback ) {
	$text = wp_easycart_language()->get_text( $section, $key );
	return ( is_string( $text ) && '' !== trim( $text ) ) ? $text : $fallback;
};
/* A tool's one-line row on phones ( 6.0.6: the coupon, gift card and shipping estimate fold to a row each there, open when in use ). */
$wpec_cart_tool_toggle = function( $kind, $label, $open ) {
	return '<button type="button" class="ec_cart_modern_tool_toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="ec_cart_modern_tool_' . esc_attr( $kind ) . '_body"><span>' . wp_kses_post( $label ) . '</span></button>';
};
/* 6.0.6 ( Matt: cart lines on phones waste space ): a chosen option's name before its choice ( "Size: Small" ), from the option set. */
$wpec_cart_option_name = function( $line, $slot ) {
	$label = isset( $line->{ 'optionitem' . $slot . '_label' } ) ? trim( wp_strip_all_tags( (string) $line->{ 'optionitem' . $slot . '_label' } ) ) : '';
	$label = rtrim( $label, ': ' );
	return ( '' === $label ) ? '' : '<span class="ec_cart_line_option_name">' . esc_html( $label ) . ':</span> ';
};
/* A line's state for phones: one item ( the total says the price ), and a reduced price, whose struck price stays shown ( ec-store.js
   wpeasycart_cart_line_state() follows the cart's answers ). */
$wpec_cart_line_state = function( $line, $unit_html ) {
	$state = ( (int) $line->quantity <= 1 ) ? ' ec_cart_line_single' : '';
	if ( preg_match( '/ec_cartitem_price_discounted|ec_caritem_price_promo_discount|ec_product_old_price/', (string) $unit_html ) ) {
		$state .= ' ec_cart_line_keep_price';
	}
	return $state;
};
/* Which step the address names ( the cart page shows the cart itself on any step while the minimum order is not met ). */
$wpec_cart_step = isset( $_GET['ec_page'] ) ? sanitize_key( wp_unslash( $_GET['ec_page'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which checkout step the address names.
$wpec_cart_minimum = (float) apply_filters( 'wpeasycart_minimum_order_total', get_option( 'ec_option_minimum_order_total' ) );
/* The PayPal button on the cart page, as the table shows it. */
$wpec_cart_paypal = ( 'paypal' == get_option( 'ec_option_payment_third_party' ) && apply_filters( 'wp_easycart_allow_paypal_express', false ) && get_option( 'ec_option_paypal_express_page1_checkout' ) && ( '1' == get_option( 'ec_option_paypal_enable_credit' ) || '1' == get_option( 'ec_option_paypal_enable_pay_now' ) ) && $cartpage->order_totals->grand_total > 0 && ( '' != $GLOBALS['ec_cart_data']->cart_data->user_id || ( get_option( 'ec_option_allow_guest' ) && ! $cartpage->has_downloads ) ) && ! $cartpage->cart->has_preorder_items() && ! $cartpage->cart->has_restaurant_items() );
/* The screen sizes that show the cart in one column ( the cart's columns per screen size, as the table follows them in head_content.php ). */
$wpec_cart_one_column = ( class_exists( 'wp_easycart_cart_fit' ) && method_exists( 'wp_easycart_cart_fit', 'one_column_sizes' ) ) ? wp_easycart_cart_fit::one_column_sizes() : 'tablet_wide tablet smartphone';
?>
<?php if ( $cartpage->should_display_cart() ) { ?>

<section class="ec_cart_page ec_cart_page_modern">

	<div class="ec_cart_error" id="ec_stripe_error" style="display:none;">
		<div>
			<?php echo wp_easycart_language()->get_text( 'ec_errors', 'payment_failed' ); ?>
		</div>
	</div>

	<?php if ( $cartpage->cart->has_restaurant_items() && ! $cartpage->cart->is_restaurant_open() ) { ?>
	<div class="ec_cart_error">
		<div>
			<?php echo class_exists( 'wp_easycart_pickup' ) && method_exists( 'wp_easycart_pickup', 'closed_text' ) ? wp_kses_post( wp_easycart_pickup::closed_text() ) : wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_closed' ); /* 6.0.7: when it opens ( case study L37 ) */ ?>
		</div>
	</div>
	<?php } ?>

	<?php /* 6.0.6: on the cart step the line is one small heading on phones, with the item count ( .ec_cart_breadcrumbs_cart, ec-store.css;
	   ec-store.js wpeasycart_cart_count() follows quantity changes ). */
	$wpec_cart_count_one  = $wpec_cart_phrase( 'account_orders', 'account_orders_item_one', '1 item' );
	$wpec_cart_count_many = $wpec_cart_phrase( 'account_orders', 'account_orders_item_many', '[count] items' );
	$wpec_cart_count      = (int) $cartpage->cart->total_items; ?>
	<?php if ( null !== $wpec_cart_step ) {
		/* 6.0.6: the checkout steps line ( display_checkout_steps(): Shipping when the order has one, finished steps as links, one small line on phones ). */
		$cartpage->display_checkout_steps( $wpec_cart_step );
	} else { ?>
	<div class="ec_cart_breadcrumbs<?php echo ( null === $wpec_cart_step ) ? ' ec_cart_breadcrumbs_cart' : ''; ?>">
		<div class="ec_cart_breadcrumb<?php if ( null !== $wpec_cart_step ) { ?> ec_inactive<?php } ?>"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_title' ); ?></div>
		<div class="ec_cart_breadcrumb_divider"></div>
		<div class="ec_cart_breadcrumb<?php if ( 'checkout_info' !== $wpec_cart_step ) { ?> ec_inactive<?php } ?>"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_checkout_details_title' ); ?></div>
		<div class="ec_cart_breadcrumb_divider"></div>
		<div class="ec_cart_breadcrumb<?php if ( 'checkout_payment' !== $wpec_cart_step ) { ?> ec_inactive<?php } ?>"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_submit_payment_title' ); ?></div>
		<?php if ( null === $wpec_cart_step ) { ?>
		<div class="ec_cart_breadcrumb_count" data-one="<?php echo esc_attr( wp_strip_all_tags( $wpec_cart_count_one ) ); ?>" data-many="<?php echo esc_attr( wp_strip_all_tags( $wpec_cart_count_many ) ); ?>"><?php echo esc_html( str_replace( '[count]', number_format_i18n( $wpec_cart_count ), wp_strip_all_tags( 1 === $wpec_cart_count ? $wpec_cart_count_one : $wpec_cart_count_many ) ) ); ?></div>
		<?php } ?>
	</div>
	<?php } ?>

	<?php if ( null === $wpec_cart_step || ( $wpec_cart_minimum > 0 && $wpec_cart_minimum > $cartpage->cart->subtotal ) ) { ?>

	<div class="ec_cart_modern">

		<?php do_action( 'wpeasycart_cart_top_left', $cartpage ); ?>

		<div class="ec_cart_backorders_present" id="ec_cart_backorder_message"<?php if ( ! $cartpage->cart->has_backordered_item() ) { ?> style="display:none;"<?php } ?>><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_backordered_message' ); ?></div>
		<?php do_action( 'wpeasycart_cart_post_minimum_notice' ); ?>

		<?php /* The two columns: the products with the coupon, gift card and estimate under them ( .ec_cart_modern_main ), and the summary box beside them. */ ?>
		<div class="ec_cart_table_subtotal_row ec_cart_modern_bottom" data-wpec-one-column="<?php echo esc_attr( $wpec_cart_one_column ); ?>">
		<div class="ec_cart_modern_main">

		<div class="ec_cart_table ec_cart_table_compact">
			<div class="ec_cart_table_headers">
				<div class="ec_cart_table_header_name ec_cart_table_details"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_header_column1' ); ?></div>
				<div class="ec_cart_table_header_price ec_cart_table_price"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_header_column3' ); ?></div>
				<div class="ec_cart_table_header_quantity ec_cart_table_quantity"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_header_column4' ); ?></div>
				<div class="ec_cart_table_header_total ec_cart_table_total"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_header_column5' ); ?></div>
			</div>

			<div class="ec_cart_table_body">
				<?php $user_zones = $cartpage->mysqli->get_zone_ids( $GLOBALS['ec_cart_data']->cart_data->shipping_country, $GLOBALS['ec_cart_data']->cart_data->shipping_state ); ?>
				<?php wp_easycart_product_photos::prime_lines( $cartpage->cart->cart ); ?>
				<?php for ( $cartitem_index = 0; $cartitem_index < count( $cartpage->cart->cart ); $cartitem_index++ ) { ?>
				<?php $wpec_line = $cartpage->cart->cart[ $cartitem_index ]; ?>
				<?php $wpec_unit_html = $wpec_line->get_unit_price(); ?>
				<?php do_action( 'wpeasycart_cart_item_row_pre', $wpec_line, $cartitem_index ); ?>
				<div class="ec_cart_table_error_row" id="ec_cartitem_max_error_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>">
					<div><?php echo wp_easycart_language()->get_text( 'cart', 'cartitem_max_error' ); ?></div>
				</div>

				<div class="ec_cart_table_error_row" id="ec_cartitem_min_error_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>">
					<div><?php echo wp_easycart_language()->get_text( 'cart', 'cartitem_min_error' ); ?></div>
				</div>

				<?php /* 6.0.6: on phones a compact line ( .ec_cart_line_compact ): the total beside the title ( .ec_cart_table_mobile_total ), the options
				   on one line with their names, "each" after the unit price, which shows only with more than one or a reduced price, and Remove
				   beside the stepper. */ ?>
				<div class="ec_cart_table_row ec_cart_line_compact<?php echo esc_attr( $wpec_cart_line_state( $wpec_line, $wpec_unit_html ) ); ?>" id="ec_cartitem_row_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>">
					<div class="ec_cart_table_column_details ec_cart_table_details">
						<div class="ec_cart_table_image">
							<img src="<?php echo esc_attr( wp_easycart_product_photos::src( $wpec_line->get_image_url(), 'cart' ) ); ?>" alt="<?php echo esc_attr( str_replace( '"', '&quot;', $wpec_line->title ) ); ?>" />
						</div>
						<div class="ec_cart_table_details_content" id="ec_cartitem_details_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>">
							<div class="ec_cart_table_total ec_cart_table_mobile_total" id="ec_cartitem_total_mobile_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"><?php echo wp_easycart_escape_html( $wpec_line->get_total() ); ?></div>
							<a href="<?php echo esc_attr( $wpec_line->get_title_link() ); ?>" class="ec_cartitem_title"><?php $wpec_line->display_title(); ?></a>
							<div class="ec_cart_table_mobile_price" id="ec_cartitem_price_mobile_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>" data-wpec-each="<?php echo esc_attr( wp_strip_all_tags( $wpec_cart_phrase( 'cart', 'cart_item_each', 'each' ) ) ); ?>"><?php echo wp_easycart_escape_html( $wpec_unit_html ); ?></div>
							<?php if ( get_option( 'ec_option_use_shipping' ) && $wpec_line->is_shippable && '0' != $wpec_line->shipping_restriction ) {
								$zone_found = true;
								if ( '' != $GLOBALS['ec_cart_data']->cart_data->shipping_country && '' != $GLOBALS['ec_cart_data']->cart_data->shipping_state ) {
									$zone_found = false;
									for ( $j = 0; $j < count( $user_zones ); $j++ ) {
										if ( $wpec_line->shipping_restriction == $user_zones[ $j ]->zone_id ) {
											$zone_found = true;
										}
									}
								}
								?>
								<div class="ec_cart_error ec_cart_error_line_item" id="ec_cartitem_shipping_restriction_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"<?php echo ( $zone_found ) ? ' style="display:none;"' : ''; ?>><div><?php echo wp_easycart_language()->get_text( 'cart', 'cartitem_location_error' ); ?></div></div>
								<?php
							} ?>
							<?php if ( $wpec_line->use_optionitem_quantity_tracking && $wpec_line->allow_backorders ) { ?>
							<div class="ec_cart_backorder_date" id="ec_cartitem_backorder_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"<?php if ( $wpec_line->optionitem_stock_quantity >= $wpec_line->quantity ) { ?> style="display:none;"<?php } ?>><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_some_backordered' ); ?> <?php echo esc_attr( $wpec_line->optionitem_stock_quantity ); ?> <?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_some_backordered_remaining' ); ?><?php if ( '' != $wpec_line->backorder_fill_date ) { ?> <?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_backorder_until' ); ?> <?php echo wp_easycart_escape_html( $wpec_line->backorder_fill_date ); ?><?php } ?></div>
							<?php } else if ( $wpec_line->show_stock_quantity && $wpec_line->allow_backorders ) { ?>
							<div class="ec_cart_backorder_date" id="ec_cartitem_backorder_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"<?php if ( $wpec_line->stock_quantity > $wpec_line->quantity ) { ?> style="display:none;"<?php } ?>><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_backordered' ); ?><?php if ( '' != $wpec_line->backorder_fill_date ) { ?> <?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_backorder_until' ); ?> <?php echo wp_easycart_escape_html( $wpec_line->backorder_fill_date ); ?><?php } ?></div>
							<?php } ?>
							<?php if ( $wpec_line->optionitem1_name ) { ?>
							<dl class="ec_cart_line_options">
								<?php for ( $wpec_slot = 1; $wpec_slot <= 5; $wpec_slot++ ) { ?>
									<?php
									$wpec_option_name  = $wpec_line->{ 'optionitem' . $wpec_slot . '_name' };
									$wpec_option_price = $wpec_line->{ 'optionitem' . $wpec_slot . '_price' };
									if ( ! $wpec_option_name ) {
										continue;
									}
									?>
								<dt><?php echo $wpec_cart_option_name( $wpec_line, $wpec_slot ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?><?php echo esc_attr( $wpec_option_name ); ?><?php
									if ( $wpec_option_price > 0 ) {
										?><span class="ec_cart_line_optionitem_pricing"> ( +<?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $wpec_option_price ) ); ?> )</span><?php
									} else if ( $wpec_option_price < 0 ) {
										?><span class="ec_cart_line_optionitem_pricing"> ( <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $wpec_option_price ) ); ?> )</span><?php
									} ?></dt>
								<?php } ?>
							</dl>
							<?php } ?>

							<?php if ( $wpec_line->use_advanced_optionset || $wpec_line->use_both_option_types ) { ?>
							<dl>
								<?php foreach ( $wpec_line->advanced_options as $advanced_option_set ) { ?>
									<?php if ( 'grid' == $advanced_option_set->option_type ) { ?>
									<dt><?php echo wp_easycart_escape_html( $advanced_option_set->optionitem_name ); ?>: <?php echo esc_attr( $advanced_option_set->optionitem_value ); ?><?php
									if ( $advanced_option_set->optionitem_enable_custom_price_label && ( 0 != $advanced_option_set->optionitem_price || ( isset( $advanced_option_set->optionitem_price ) && 0 != $advanced_option_set->optionitem_price ) || ( isset( $advanced_option_set->optionitem_price_onetime ) && 0 != $advanced_option_set->optionitem_price_onetime ) ) ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> ' . esc_attr( wp_easycart_language()->convert_text( $advanced_option_set->optionitem_custom_price_label ) ) . '</span>';
									} else if ( $advanced_option_set->optionitem_price > 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (+' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price < 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_onetime > 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (+' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_onetime < 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_override > -1 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (' . wp_easycart_language()->get_text( 'cart', 'cart_item_new_price_option' ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_override ) ) . ')</span>';
									} ?></dt>
									<?php } else if ( 'dimensions1' == $advanced_option_set->option_type || 'dimensions2' == $advanced_option_set->option_type ) { ?>
									<dt><?php echo wp_easycart_escape_html( $advanced_option_set->option_label ); ?>: <?php $dimensions = json_decode( $advanced_option_set->optionitem_value ); if ( is_array( $dimensions ) && 2 == count( $dimensions ) ) { echo esc_attr( $dimensions[0] ); if ( ! get_option( 'ec_option_enable_metric_unit_display' ) ) { echo '"'; } echo esc_attr( ' x ' . $dimensions[1] ); if ( ! get_option( 'ec_option_enable_metric_unit_display' ) ) { echo '"'; } } else if ( is_array( $dimensions ) && 4 == count( $dimensions ) ) { echo esc_attr( $dimensions[0] . ' ' . $dimensions[1] . '" x ' . $dimensions[2] . ' ' . $dimensions[3] ) . '"'; } ?></dt>
									<?php } else { ?>
									<dt><?php echo wp_easycart_escape_html( $advanced_option_set->option_label ); ?>: <?php echo esc_attr( $advanced_option_set->optionitem_value ); ?><?php
									if ( $advanced_option_set->optionitem_enable_custom_price_label && ( 0 != $advanced_option_set->optionitem_price || ( isset( $advanced_option_set->optionitem_price ) && 0 != $advanced_option_set->optionitem_price ) || ( isset( $advanced_option_set->optionitem_price_onetime ) && 0 != $advanced_option_set->optionitem_price_onetime ) ) ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> ' . esc_attr( wp_easycart_language()->convert_text( $advanced_option_set->optionitem_custom_price_label ) ) . '</span>';
									} else if ( $advanced_option_set->optionitem_price > 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing">' . esc_attr( ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price < 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing">' . esc_attr( ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_item_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_onetime > 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing">' . esc_attr( ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_onetime < 0 ) {
										echo '<span class="ec_cart_line_optionitem_pricing">' . esc_attr( ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) ) . ' ' . wp_easycart_language()->get_text( 'cart', 'cart_order_adjustment' ) . ')</span>';
									} else if ( $advanced_option_set->optionitem_price_override > -1 ) {
										echo '<span class="ec_cart_line_optionitem_pricing"> (' . wp_easycart_language()->get_text( 'cart', 'cart_item_new_price_option' ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_override ) ) . ')</span>';
									} ?></dt>
									<?php } ?>
								<?php } ?>
							</dl>
							<?php } ?>

							<?php if ( $wpec_line->is_giftcard ) { ?>
							<dl>
								<dt><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_gift_card_recipient_name' ); ?>: <?php echo esc_attr( $wpec_line->gift_card_to_name ); ?></dt>
								<dt><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_gift_card_recipient_email' ); ?>: <?php echo esc_attr( $wpec_line->gift_card_email ); ?></dt>
								<dt><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_gift_card_sender_name' ); ?>: <?php echo esc_attr( $wpec_line->gift_card_from_name ); ?></dt>
								<dt><?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_gift_card_message' ); ?>: <?php echo esc_attr( $wpec_line->gift_card_message ); ?></dt>
							</dl>
							<?php } ?>

							<?php if ( $wpec_line->is_deconetwork ) { ?>
							<dl>
								<dt><?php echo esc_attr( $wpec_line->deconetwork_options ); ?></dt>
								<dt><?php echo '<a href="https://' . esc_attr( get_option( 'ec_option_deconetwork_url' ) ) . esc_attr( $wpec_line->deconetwork_edit_link ) . '">' . wp_easycart_language()->get_text( 'cart', 'deconetwork_edit' ) . '</a>'; ?></dt>
							</dl>
							<?php } ?>
							<?php do_action( 'wp_easycart_cartitem_post_optionitems', $wpec_line ); ?>
							<?php if ( get_option( 'ec_option_show_promotion_discount_total' ) && ( $wpec_line->promotion_discount_total > 0 || $wpec_line->promotion_discount_line_total > 0 ) ) { ?>
								<div class="ec_details_price_promo_discount"><span class="dashicons dashicons-tag"></span><span class="ec_details_price_promo_discount_label"> <?php echo esc_attr( $wpec_line->promotion_text ); ?></span></div>
							<?php } ?>
							<?php if ( get_option( 'ec_option_show_coupon_discount_total' ) && ( $wpec_line->coupon_discount_total > 0 || $wpec_line->coupon_discount_line_total > 0 ) ) { ?>
								<div class="ec_details_price_coupon_discount"><span class="dashicons dashicons-tag"></span><span class="ec_details_price_coupon_discount_label"> <?php echo esc_attr( $wpec_line->coupon_code ); ?></span></div>
							<?php } ?>
						</div>
					</div>
					<div class="ec_cart_table_column_price ec_cart_table_price" id="ec_cartitem_price_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"><?php echo wp_easycart_escape_html( $wpec_unit_html ); ?></div>
					<div class="ec_cart_table_column_quantity ec_cart_table_quantity">
						<?php if ( $wpec_line->grid_quantity > 0 ) { ?>
							<span class="ec_offer_locked_quantity"><?php echo esc_attr( $wpec_line->grid_quantity ); ?></span>
						<?php } else if ( $wpec_line->is_deconetwork ) { ?>
							<span class="ec_offer_locked_quantity"><?php echo esc_attr( $wpec_line->quantity ); ?></span>
						<?php } else if ( wp_easycart_offers_active() && ( $wpec_line->free_gift_offer_id > 0 || '' != $wpec_line->bundle_group_key ) ) { ?>
							<div class="ec_cartitem_updating" id="ec_cartitem_updating_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"></div>
							<span class="ec_offer_locked_quantity"><?php echo esc_attr( $wpec_line->quantity ); ?></span>
						<?php } else { ?>
						<?php /* The stepper ( − quantity + ): the buttons change the box, whose change event saves it ( ec_cartitem_update_v2() ), as typing a number does. */ ?>
						<div class="ec_cart_table_qty">
							<button type="button" class="ec_cart_table_qty_step ec_cart_table_qty_minus" data-step="-1" aria-label="<?php echo esc_attr( wp_strip_all_tags( $wpec_cart_text( 'quantity_decrease', __( 'Decrease quantity', 'wp-easycart' ) ) ) ); ?>">&minus;</button>
							<input type="number" value="<?php echo esc_attr( $wpec_line->quantity ); ?>" id="ec_quantity_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>" autocomplete="off" step="1" min="<?php echo esc_attr( $wpec_line->min_quantity ); ?>" max="<?php echo esc_attr( $wpec_line->max_quantity ); ?>"<?php echo ( class_exists( 'wp_easycart_cart_quantity' ) ) ? wp_easycart_cart_quantity::note_attributes( $wpec_line ) : ''; ?> class="ec_quantity ec_table_quantity_box" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart', 'cart_header_column4' ) ) ); ?>" onchange="ec_cartitem_update_v2( '<?php echo esc_attr( $wpec_line->cartitem_id ); ?>', '<?php echo esc_attr( $wpec_line->cartitem_id ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-update-cart-item-' . (int) $wpec_line->cartitem_id ) ); ?>' );" />
							<button type="button" class="ec_cart_table_qty_step ec_cart_table_qty_plus" data-step="1" aria-label="<?php echo esc_attr( wp_strip_all_tags( $wpec_cart_text( 'quantity_increase', __( 'Increase quantity', 'wp-easycart' ) ) ) ); ?>">+</button>
							<div class="ec_cartitem_updating" id="ec_cartitem_updating_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"></div>
						</div>
						<?php } ?>
						<div class="ec_cartitem_delete<?php if ( wp_easycart_offers_active() && $wpec_line->free_gift_offer_id > 0 ) { ?> ec_offer_locked_control<?php } ?>" id="ec_cartitem_delete_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_cartitem_delete( '<?php echo esc_attr( $wpec_line->cartitem_id ); ?>', '<?php echo esc_attr( $wpec_line->model_number ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-delete-cart-item-' . (int) $wpec_line->cartitem_id ) ); ?>' );<?php
						if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
							echo 'ec_ga4_remove_from_cart( \'' . esc_attr( $wpec_line->model_number ) . '\', \'' . esc_attr( str_replace( "'", "\'", $wpec_line->title ) ) . '\', jQuery( document.getElementById( \'ec_quantity_' . esc_attr( $wpec_line->cartitem_id ) . '\' ) ).val(), \'' . esc_attr( number_format( $wpec_line->unit_price, 2, '.', '' ) ) . '\', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $wpec_line->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
						}
						?>"><?php echo wp_kses_post( $wpec_cart_text( 'remove', __( 'Remove', 'wp-easycart' ) ) ); ?></div>
						<div class="ec_cartitem_deleting" id="ec_cartitem_deleting_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"></div>
					</div>
					<div class="ec_cart_table_column_total ec_cart_table_total" id="ec_cartitem_total_<?php echo esc_attr( $wpec_line->cartitem_id ); ?>"><?php echo wp_easycart_escape_html( $wpec_line->get_total() ); ?></div>
				</div>
				<?php } ?>
			</div>
		</div>

		<?php
		/* The coupon, gift card and shipping estimate, under the products ( beside the summary box under them in one column, under it on a
		   phone ). 6.0.6: each is a one-line row on phones ( .ec_cart_modern_tool_toggle ) that opens its fields ( .ec_cart_modern_tool_body ),
		   open already while a code or an estimate is in use. */
		ob_start();
		if ( wp_easycart_offers_active() ) {
			ob_start();
			wp_easycart_offers_template(
				'ec_offer_codes.php',
				array(
					'cartpage'     => $cartpage,
					'offer_result' => ( isset( $cartpage->offer_result ) ) ? $cartpage->offer_result : null,
				)
			);
			$wpec_offer_box  = ob_get_clean();
			$wpec_offer_open = ( false !== strpos( $wpec_offer_box, 'ec_offer_applied_codes' ) );
			echo '<div class="ec_cart_modern_tool ec_cart_modern_tool_offers' . ( $wpec_offer_open ? ' is-open' : '' ) . '">';
			echo $wpec_cart_tool_toggle( 'offers', $wpec_cart_phrase( 'cart_coupons', 'cart_coupon_toggle', 'Add a coupon code' ), $wpec_offer_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
			echo '<div class="ec_cart_modern_tool_body" id="ec_cart_modern_tool_offers_body">' . $wpec_offer_box . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the Offers code box's own template output.
			echo '</div>';
		} else if ( get_option( 'ec_option_show_coupons' ) ) {
			$wpec_coupon_open = ( isset( $cartpage->coupon ) || $cartpage->is_coupon_expired() ); ?>
		<div class="ec_cart_modern_tool ec_cart_modern_tool_coupon<?php echo $wpec_coupon_open ? ' is-open' : ''; ?>">
			<?php echo $wpec_cart_tool_toggle( 'coupon', $wpec_cart_phrase( 'cart_coupons', 'cart_coupon_toggle', 'Add a coupon code' ), $wpec_coupon_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
			<div class="ec_cart_modern_tool_body" id="ec_cart_modern_tool_coupon_body">
			<div class="ec_cart_header ec_cart_coupon_part"><label for="ec_coupon_code"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_coupon_title' ); ?></label></div>
			<div class="ec_cart_error_message ec_cart_coupon_part" id="ec_coupon_error"<?php if ( $cartpage->is_coupon_expired() ) { ?> style="display:block;"<?php } ?>><?php echo esc_attr( $cartpage->get_coupon_expiration_note() ); ?></div>
			<div class="ec_cart_success_message ec_cart_coupon_part" id="ec_coupon_success"<?php if ( isset( $cartpage->coupon ) && ! $cartpage->is_coupon_expired() ) { ?> style="display:block;"<?php } ?>><?php if ( isset( $cartpage->coupon ) ) { if ( $cartpage->discount->coupon_matches <= 0 ) { echo wp_easycart_language()->get_text( 'cart_coupons', 'coupon_not_applicable' ); } else { echo wp_easycart_language()->convert_text( $cartpage->coupon->message ); } } ?></div>
			<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_coupon_part">
				<div class="ec_cart_input_column">
					<input type="text" name="ec_coupon_code" id="ec_coupon_code" value="<?php if ( isset( $cartpage->coupon ) ) { echo esc_attr( $cartpage->coupon_code ); } ?>" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_coupon' ); ?>" onkeydown="if ( 13 === event.keyCode ) { event.preventDefault(); document.getElementById( 'ec_apply_coupon' ).click(); }" />
				</div>
				<div class="ec_cart_button_column">
					<div class="ec_cart_button" id="ec_apply_coupon" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_apply_coupon( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
					<div class="ec_cart_button_working" id="ec_applying_coupon_v2"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ); ?></div>
				</div>
			</div>
			</div>
		</div>
		<?php }
		if ( get_option( 'ec_option_show_giftcards' ) ) {
			$wpec_giftcard_open = ( '' != $cartpage->gift_card ); ?>
		<div class="ec_cart_modern_tool ec_cart_modern_tool_giftcard<?php echo $wpec_giftcard_open ? ' is-open' : ''; ?>">
			<?php echo $wpec_cart_tool_toggle( 'giftcard', $wpec_cart_phrase( 'cart_coupons', 'cart_gift_card_toggle', 'Use a gift card' ), $wpec_giftcard_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
			<div class="ec_cart_modern_tool_body" id="ec_cart_modern_tool_giftcard_body">
			<div class="ec_cart_header ec_cart_giftcard_part"><label for="ec_gift_card"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_gift_card_title' ); ?></label></div>
			<div class="ec_cart_error_message ec_cart_giftcard_part" id="ec_gift_card_error"></div>
			<div class="ec_cart_success_message ec_cart_giftcard_part" id="ec_gift_card_success"<?php if ( '' != $cartpage->gift_card ) { ?> style="display:block;"<?php } ?>><?php if ( '' != $cartpage->gift_card ) { echo wp_easycart_language()->convert_text( $cartpage->giftcard->message ); } ?></div>
			<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_giftcard_part">
				<div class="ec_cart_input_column">
					<input type="text" name="ec_gift_card" id="ec_gift_card" value="<?php echo esc_attr( $cartpage->gift_card ); ?>" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_gift_code' ); ?>" onkeydown="if ( 13 === event.keyCode ) { event.preventDefault(); document.getElementById( 'ec_apply_gift_card' ).click(); }" />
				</div>
				<div class="ec_cart_button_column">
					<div class="ec_cart_button" id="ec_apply_gift_card" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_apply_gift_card( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-gift-card-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
					<div class="ec_cart_button_working" id="ec_applying_gift_card_v2"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ); ?></div>
				</div>
			</div>
			</div>
		</div>
		<?php }
		if ( get_option( 'ec_option_use_estimate_shipping' ) && get_option( 'ec_option_use_shipping' ) && ( $cartpage->cart->shippable_total_items > 0 || $cartpage->order_totals->handling_total > 0 ) ) {
			$wpec_estimate_open = ( '' != $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip ); ?>
		<div class="ec_cart_modern_tool ec_cart_modern_tool_estimate<?php echo $wpec_estimate_open ? ' is-open' : ''; ?>">
			<?php echo $wpec_cart_tool_toggle( 'estimate', $wpec_cart_phrase( 'cart_estimate_shipping', 'cart_estimate_shipping_toggle', 'Estimate shipping' ), $wpec_estimate_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
			<div class="ec_cart_modern_tool_body" id="ec_cart_modern_tool_estimate_body">
			<div class="ec_cart_header ec_cart_estimate_part"><?php echo wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_button' ); ?></div>
			<?php if ( get_option( 'ec_option_estimate_shipping_country' ) ) { ?>
			<div class="ec_cart_input_row ec_cart_estimate_part">
				<?php $cartpage->display_estimate_shipping_country_select(); ?>
			</div>
			<?php } ?>
			<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_estimate_part">
				<?php if ( get_option( 'ec_option_estimate_shipping_zip' ) ) { ?>
				<div class="ec_cart_input_column">
					<input type="text" name="ec_estimate_zip" id="ec_estimate_zip" value="<?php if ( '' != $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip ) { echo esc_attr( $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip ); } ?>" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_hint' ); ?>" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_hint' ) ) ); ?>" onkeydown="if ( 13 === event.keyCode ) { event.preventDefault(); document.getElementById( 'ec_estimate_shipping' ).click(); }" />
				</div>
				<?php } ?>
				<div class="ec_cart_button_column">
					<div class="ec_cart_button" id="ec_estimate_shipping" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_estimate_shipping( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-estimate-shipping-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
					<div class="ec_cart_button_working" id="ec_estimating_shipping"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ); ?></div>
				</div>
			</div>
			</div>
		</div>
		<?php }
		$wpec_cart_tools = trim( ob_get_clean() );
		?>

		<?php if ( '' !== $wpec_cart_tools ) { ?>
		<div class="ec_cart_modern_tools">
			<?php echo $wpec_cart_tools; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed above, escaped there. ?>
		</div>
		<?php } ?>

		</div><?php /* .ec_cart_modern_main */ ?>

			<div class="ec_cart_table_subtotal ec_cart_modern_summary" id="ec_cart_totals">
				<p class="ec_cart_header ec_top ec_cart_modern_summary_title" role="heading" aria-level="2"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_label' ); ?></p>
				<div class="ec_cart_modern_summary_lines">
					<?php $cartpage->load_cart_total_lines( true ); ?>
				</div>
				<input type="hidden" name="ec_cart_weight" id="ec_cart_weight" value="<?php echo esc_attr( $cartpage->cart->weight ); ?>" />

				<?php do_action( 'wp_easycart_totals_after' ); ?>

				<?php
				/* 6.0.6 ( Matt: Checkout "drops into a position that is easy to overlook and feel stuck" ): Checkout first and alone, then every
				   express option in one group under "or pay with" ( Shopify and BigCommerce put their own checkout first; no cart puts express buttons
				   on both sides of it ). The group is the one-page checkout's Express checkout strip ( .ec_cart_express_button_container: equal
				   buttons, PayPal, Venmo and Pay Later as buttons of their own, never PayPal's card button, laid out by ec-express-strip.js ), with
				   the store's terms box and the phone PayPal needs above the buttons, so they read as part of paying that way, never as a step before
				   Checkout. What the wallets and the wp_easycart_cart_after_checkout_button hook ( Amazon Pay ) print is kept aside first: no group
				   over nothing. */
				$wpec_cart_open     = ( ! $cartpage->cart->has_restaurant_items() || wp_easycart_pickup::takes_restaurant_orders( $cartpage->cart ) ); /* 6.0.8: ordering ahead takes the order while closed */
				$wpec_cart_checkout = ( $wpec_cart_open && apply_filters( 'wpeasycart_show_checkout_button', true ) );
				$wpec_cart_wallets  = '';
				if ( $wpec_cart_open ) {
					ob_start();
					if ( 'stripe' == get_option( 'ec_option_payment_process_method' ) || 'stripe_connect' == get_option( 'ec_option_payment_process_method' ) ) {
						$cartpage->print_stripe_payment_button();
					}
					if ( 'square' == get_option( 'ec_option_payment_process_method' ) ) {
						$cartpage->print_square_payment_button();
					}
					$wpec_cart_wallets = trim( (string) ob_get_clean() );
				}
				ob_start();
				do_action( 'wp_easycart_cart_after_checkout_button', $cartpage );
				$wpec_cart_after = trim( (string) ob_get_clean() );
				$wpec_cart_strip = ( '' !== $wpec_cart_wallets || $wpec_cart_paypal );
				?>

				<?php if ( class_exists( 'wp_easycart_locations' ) && method_exists( 'wp_easycart_locations', 'print_cart_line' ) ) { wp_easycart_locations::print_cart_line( $cartpage->cart ); } /* 6.0.8: where the order is collected, with Change */ ?>
				<?php if ( $wpec_cart_checkout ) { ?>
				<div class="ec_cart_table_checkout_button_row">
					<?php /* InitiateCheckout fires when checkout starts ( wp_easycart_meta_initiate_checkout() ), not on this button. */ ?>
					<a class="ec_cart_table_checkout_button ec_cart_button_checkout" href="<?php echo esc_attr( wpeasycart_links()->get_cart_page( 'checkout_info' ) ); ?>" onclick="wp_easycart_cart_checkout_click();"<?php do_action( 'wpeasycart_checkout_button_ahref' ); ?>><?php echo wp_easycart_language()->get_text( 'cart', 'cart_checkout' ); ?>
						<div class="wp-easycart-ld-ring wp-easycart-ld-spin" style="color:#fff"></div>
					</a>
				</div>
				<?php } ?>

				<?php if ( $wpec_cart_strip || '' !== $wpec_cart_after ) { ?>
				<div class="ec_cart_modern_express">
					<?php if ( $wpec_cart_checkout ) { ?>
					<div class="ec_cart_modern_express_or"><span><?php echo wp_kses_post( $wpec_cart_phrase( 'cart', 'cart_express_or', 'or pay with' ) ); ?></span></div>
					<?php } ?>
					<?php /* The express buttons skip the checkout: the store's terms box, and a phone box where PayPal is among them, above them
					   ( 6.0.6, wp_easycart_checkout_needs; on phones folded until a button asks for them ). */
					if ( $wpec_cart_strip && $wpec_cart_open && class_exists( 'wp_easycart_checkout_needs' ) ) {
						wp_easycart_checkout_needs::print_express( $wpec_cart_paypal, 'cart' );
					} ?>
					<?php if ( $wpec_cart_strip ) {
						$wpec_cart_express_style = $cartpage->express_button_style(); ?>
					<div class="ec_cart_express_button_container<?php echo ( $wpec_cart_paypal ) ? '' : ' ec_cart_express_button_container_single'; ?>" data-wpec-express-min="150" style="--wpec-express-height:<?php echo (int) $wpec_cart_express_style['height']; ?>px; --wpec-express-radius:<?php echo (int) $wpec_cart_express_style['radius']; ?>px;">
						<?php echo $wpec_cart_wallets; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the wallet buttons' own markup and script, as ec_cartpage printed them above. ?>
						<?php if ( $wpec_cart_paypal ) { ?>
						<div id="paypal-button-container"></div>
						<?php /* PayPal could not start ( ec_cart_paypal_button_code.php shows it ). */ ?>
						<div class="ec_cart_error wpec-paypal-error" style="display:none;"><div><?php echo wp_kses_post( wp_easycart_language()->get_text( 'ec_errors', 'thirdparty_failed' ) ); ?></div></div>
						<div id="paypal-success-cover" style="display:none; cursor:default; position:fixed; top:0; left:0; width:100%; height:100%; z-index:999999; background-color: rgba(0, 0, 0, 0.8); color:#FFF;">
							<style>
							@keyframes rotation{
								0%  { transform:rotate(0deg); }
								100%{ transform:rotate(359deg); }
							}
							</style>
							<div style='font-family: "HelveticaNeue", "HelveticaNeue-Light", "Helvetica Neue Light", helvetica, arial, sans-serif; font-size: 14px; text-align: center; -webkit-box-sizing: border-box; -moz-box-sizing: border-box; -ms-box-sizing: border-box; box-sizing: border-box; width: 350px; top: 50%; left: 50%; position: absolute; margin-left: -165px; margin-top: -80px; cursor: pointer; text-align: center;'>
								<div class="paypal-checkout-logo">
									<img class="paypal-checkout-logo-pp" alt="pp" src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjQiIGhlaWdodD0iMzIiIHZpZXdCb3g9IjAgMCAyNCAzMiIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiBwcmVzZXJ2ZUFzcGVjdFJhdGlvPSJ4TWluWU1pbiBtZWV0Ij4KICAgIDxwYXRoIGZpbGw9IiNmZmZmZmYiIG9wYWNpdHk9IjAuNyIgZD0iTSAyMC43MDIgOS40NDYgQyAyMC45ODIgNy4zNDcgMjAuNzAyIDUuOTQ3IDE5LjU3OCA0LjU0OCBDIDE4LjM2MSAzLjE0OCAxNi4yMDggMi41NDggMTMuNDkzIDIuNTQ4IEwgNS41MzYgMi41NDggQyA0Ljk3NCAyLjU0OCA0LjUwNiAyLjk0OCA0LjQxMiAzLjU0OCBMIDEuMTM2IDI1Ljc0IEMgMS4wNDIgMjYuMjM5IDEuMzIzIDI2LjYzOSAxLjc5MSAyNi42MzkgTCA2Ljc1MyAyNi42MzkgTCA2LjM3OCAyOC45MzggQyA2LjI4NSAyOS4yMzggNi42NTkgMjkuNjM4IDYuOTQgMjkuNjM4IEwgMTEuMTUzIDI5LjYzOCBDIDExLjYyMSAyOS42MzggMTEuOTk1IDI5LjIzOCAxMi4wODkgMjguNzM5IEwgMTIuMTgyIDI4LjUzOSBMIDEyLjkzMSAyMy4zNDEgTCAxMy4wMjUgMjMuMDQxIEMgMTMuMTE5IDIyLjQ0MSAxMy40OTMgMjIuMTQxIDEzLjk2MSAyMi4xNDEgTCAxNC42MTYgMjIuMTQxIEMgMTguNjQyIDIyLjE0MSAyMS43MzEgMjAuMzQyIDIyLjY2OCAxNS40NDMgQyAyMy4wNDIgMTMuMzQ0IDIyLjg1NSAxMS41NDUgMjEuODI1IDEwLjM0NSBDIDIxLjQ1MSAxMC4wNDYgMjEuMDc2IDkuNjQ2IDIwLjcwMiA5LjQ0NiBMIDIwLjcwMiA5LjQ0NiI+PC9wYXRoPgogICAgPHBhdGggZmlsbD0iI2ZmZmZmZiIgb3BhY2l0eT0iMC43IiBkPSJNIDIwLjcwMiA5LjQ0NiBDIDIwLjk4MiA3LjM0NyAyMC43MDIgNS45NDcgMTkuNTc4IDQuNTQ4IEMgMTguMzYxIDMuMTQ4IDE2LjIwOCAyLjU0OCAxMy40OTMgMi41NDggTCA1LjUzNiAyLjU0OCBDIDQuOTc0IDIuNTQ4IDQuNTA2IDIuOTQ4IDQuNDEyIDMuNTQ4IEwgMS4xMzYgMjUuNzQgQyAxLjA0MiAyNi4yMzkgMS4zMjMgMjYuNjM5IDEuNzkxIDI2LjYzOSBMIDYuNzUzIDI2LjYzOSBMIDcuOTcgMTguMzQyIEwgNy44NzYgMTguNjQyIEMgOC4wNjMgMTguMDQzIDguNDM4IDE3LjY0MyA5LjA5MyAxNy42NDMgTCAxMS40MzMgMTcuNjQzIEMgMTYuMDIxIDE3LjY0MyAxOS41NzggMTUuNjQzIDIwLjYwOCA5Ljk0NiBDIDIwLjYwOCA5Ljc0NiAyMC42MDggOS41NDYgMjAuNzAyIDkuNDQ2Ij48L3BhdGg+CiAgICA8cGF0aCBmaWxsPSIjZmZmZmZmIiBkPSJNIDkuMjggOS40NDYgQyA5LjI4IDkuMTQ2IDkuNDY4IDguODQ2IDkuODQyIDguNjQ2IEMgOS45MzYgOC42NDYgMTAuMTIzIDguNTQ2IDEwLjIxNiA4LjU0NiBMIDE2LjQ4OSA4LjU0NiBDIDE3LjIzOCA4LjU0NiAxNy44OTMgOC42NDYgMTguNTQ4IDguNzQ2IEMgMTguNzM2IDguNzQ2IDE4LjgyOSA4Ljc0NiAxOS4xMSA4Ljg0NiBDIDE5LjIwNCA4Ljk0NiAxOS4zOTEgOC45NDYgMTkuNTc4IDkuMDQ2IEMgMTkuNjcyIDkuMDQ2IDE5LjY3MiA5LjA0NiAxOS44NTkgOS4xNDYgQyAyMC4xNCA5LjI0NiAyMC40MjEgOS4zNDYgMjAuNzAyIDkuNDQ2IEMgMjAuOTgyIDcuMzQ3IDIwLjcwMiA1Ljk0NyAxOS41NzggNC42NDggQyAxOC4zNjEgMy4yNDggMTYuMjA4IDIuNTQ4IDEzLjQ5MyAyLjU0OCBMIDUuNTM2IDIuNTQ4IEMgNC45NzQgMi41NDggNC41MDYgMy4wNDggNC40MTIgMy41NDggTCAxLjEzNiAyNS43NCBDIDEuMDQyIDI2LjIzOSAxLjMyMyAyNi42MzkgMS43OTEgMjYuNjM5IEwgNi43NTMgMjYuNjM5IEwgNy45NyAxOC4zNDIgTCA5LjI4IDkuNDQ2IFoiPjwvcGF0aD4KICAgIDxnIHRyYW5zZm9ybT0ibWF0cml4KDAuNDk3NzM3LCAwLCAwLCAwLjUyNjEyLCAxLjEwMTQ0LCAwLjYzODY1NCkiIG9wYWNpdHk9IjAuMiI+CiAgICAgICAgPHBhdGggZmlsbD0iIzIzMWYyMCIgZD0iTTM5LjMgMTYuN2MwLjkgMC41IDEuNyAxLjEgMi4zIDEuOCAxIDEuMSAxLjYgMi41IDEuOSA0LjEgMC4zLTMuMi0wLjItNS44LTEuOS03LjgtMC42LTAuNy0xLjMtMS4yLTIuMS0xLjdDMzkuNSAxNC4yIDM5LjUgMTUuNCAzOS4zIDE2Ljd6Ij48L3BhdGg+CiAgICAgICAgPHBhdGggZmlsbD0iIzIzMWYyMCIgZD0iTTAuNCA0NS4yTDYuNyA1LjZDNi44IDQuNSA3LjggMy43IDguOSAzLjdoMTZjNS41IDAgOS44IDEuMiAxMi4yIDMuOSAxLjIgMS40IDEuOSAzIDIuMiA0LjggMC40LTMuNi0wLjItNi4xLTIuMi04LjRDMzQuNyAxLjIgMzAuNCAwIDI0LjkgMEg4LjljLTEuMSAwLTIuMSAwLjgtMi4zIDEuOUwwIDQ0LjFDMCA0NC41IDAuMSA0NC45IDAuNCA0NS4yeiI+PC9wYXRoPgogICAgICAgIDxwYXRoIGZpbGw9IiMyMzFmMjAiIGQ9Ik0xMC43IDQ5LjRsLTAuMSAwLjZjLTAuMSAwLjQgMC4xIDAuOCAwLjQgMS4xbDAuMy0xLjdIMTAuN3oiPjwvcGF0aD4KICAgIDwvZz4KPC9zdmc+Cg=="><img class="paypal-checkout-logo-paypal" alt="paypal" src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjMyIiB2aWV3Qm94PSIwIDAgMTAwIDMyIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHByZXNlcnZlQXNwZWN0UmF0aW89InhNaW5ZTWluIG1lZXQiPgogICAgPHBhdGggZmlsbD0iI2ZmZmZmZiIgZD0iTSAxMiA1LjMxNSBMIDQuMiA1LjMxNSBDIDMuNyA1LjMxNSAzLjIgNS43MTUgMy4xIDYuMjE1IEwgMCAyNi4yMTUgQyAtMC4xIDI2LjYxNSAwLjIgMjYuOTE1IDAuNiAyNi45MTUgTCA0LjMgMjYuOTE1IEMgNC44IDI2LjkxNSA1LjMgMjYuNTE1IDUuNCAyNi4wMTUgTCA2LjIgMjAuNjE1IEMgNi4zIDIwLjExNSA2LjcgMTkuNzE1IDcuMyAxOS43MTUgTCA5LjggMTkuNzE1IEMgMTQuOSAxOS43MTUgMTcuOSAxNy4yMTUgMTguNyAxMi4zMTUgQyAxOSAxMC4yMTUgMTguNyA4LjUxNSAxNy43IDcuMzE1IEMgMTYuNiA2LjAxNSAxNC42IDUuMzE1IDEyIDUuMzE1IFogTSAxMi45IDEyLjYxNSBDIDEyLjUgMTUuNDE1IDEwLjMgMTUuNDE1IDguMyAxNS40MTUgTCA3LjEgMTUuNDE1IEwgNy45IDEwLjIxNSBDIDcuOSA5LjkxNSA4LjIgOS43MTUgOC41IDkuNzE1IEwgOSA5LjcxNSBDIDEwLjQgOS43MTUgMTEuNyA5LjcxNSAxMi40IDEwLjUxNSBDIDEyLjkgMTAuOTE1IDEzLjEgMTEuNjE1IDEyLjkgMTIuNjE1IFoiPjwvcGF0aD4KICAgIDxwYXRoIGZpbGw9IiNmZmZmZmYiIGQ9Ik0gMzUuMiAxMi41MTUgTCAzMS41IDEyLjUxNSBDIDMxLjIgMTIuNTE1IDMwLjkgMTIuNzE1IDMwLjkgMTMuMDE1IEwgMzAuNyAxNC4wMTUgTCAzMC40IDEzLjYxNSBDIDI5LjYgMTIuNDE1IDI3LjggMTIuMDE1IDI2IDEyLjAxNSBDIDIxLjkgMTIuMDE1IDE4LjQgMTUuMTE1IDE3LjcgMTkuNTE1IEMgMTcuMyAyMS43MTUgMTcuOCAyMy44MTUgMTkuMSAyNS4yMTUgQyAyMC4yIDI2LjUxNSAyMS45IDI3LjExNSAyMy44IDI3LjExNSBDIDI3LjEgMjcuMTE1IDI5IDI1LjAxNSAyOSAyNS4wMTUgTCAyOC44IDI2LjAxNSBDIDI4LjcgMjYuNDE1IDI5IDI2LjgxNSAyOS40IDI2LjgxNSBMIDMyLjggMjYuODE1IEMgMzMuMyAyNi44MTUgMzMuOCAyNi40MTUgMzMuOSAyNS45MTUgTCAzNS45IDEzLjExNSBDIDM2IDEyLjkxNSAzNS42IDEyLjUxNSAzNS4yIDEyLjUxNSBaIE0gMzAuMSAxOS44MTUgQyAyOS43IDIxLjkxNSAyOC4xIDIzLjQxNSAyNS45IDIzLjQxNSBDIDI0LjggMjMuNDE1IDI0IDIzLjExNSAyMy40IDIyLjQxNSBDIDIyLjggMjEuNzE1IDIyLjYgMjAuODE1IDIyLjggMTkuODE1IEMgMjMuMSAxNy43MTUgMjQuOSAxNi4yMTUgMjcgMTYuMjE1IEMgMjguMSAxNi4yMTUgMjguOSAxNi42MTUgMjkuNSAxNy4yMTUgQyAzMCAxNy44MTUgMzAuMiAxOC43MTUgMzAuMSAxOS44MTUgWiI+PC9wYXRoPgogICAgPHBhdGggZmlsbD0iI2ZmZmZmZiIgZD0iTSA1NS4xIDEyLjUxNSBMIDUxLjQgMTIuNTE1IEMgNTEgMTIuNTE1IDUwLjcgMTIuNzE1IDUwLjUgMTMuMDE1IEwgNDUuMyAyMC42MTUgTCA0My4xIDEzLjMxNSBDIDQzIDEyLjgxNSA0Mi41IDEyLjUxNSA0Mi4xIDEyLjUxNSBMIDM4LjQgMTIuNTE1IEMgMzggMTIuNTE1IDM3LjYgMTIuOTE1IDM3LjggMTMuNDE1IEwgNDEuOSAyNS41MTUgTCAzOCAzMC45MTUgQyAzNy43IDMxLjMxNSAzOCAzMS45MTUgMzguNSAzMS45MTUgTCA0Mi4yIDMxLjkxNSBDIDQyLjYgMzEuOTE1IDQyLjkgMzEuNzE1IDQzLjEgMzEuNDE1IEwgNTUuNiAxMy40MTUgQyA1NS45IDEzLjExNSA1NS42IDEyLjUxNSA1NS4xIDEyLjUxNSBaIj48L3BhdGg+CiAgICA8cGF0aCBmaWxsPSIjZmZmZmZmIiBkPSJNIDY3LjUgNS4zMTUgTCA1OS43IDUuMzE1IEMgNTkuMiA1LjMxNSA1OC43IDUuNzE1IDU4LjYgNi4yMTUgTCA1NS41IDI2LjExNSBDIDU1LjQgMjYuNTE1IDU1LjcgMjYuODE1IDU2LjEgMjYuODE1IEwgNjAuMSAyNi44MTUgQyA2MC41IDI2LjgxNSA2MC44IDI2LjUxNSA2MC44IDI2LjIxNSBMIDYxLjcgMjAuNTE1IEMgNjEuOCAyMC4wMTUgNjIuMiAxOS42MTUgNjIuOCAxOS42MTUgTCA2NS4zIDE5LjYxNSBDIDcwLjQgMTkuNjE1IDczLjQgMTcuMTE1IDc0LjIgMTIuMjE1IEMgNzQuNSAxMC4xMTUgNzQuMiA4LjQxNSA3My4yIDcuMjE1IEMgNzIgNi4wMTUgNzAuMSA1LjMxNSA2Ny41IDUuMzE1IFogTSA2OC40IDEyLjYxNSBDIDY4IDE1LjQxNSA2NS44IDE1LjQxNSA2My44IDE1LjQxNSBMIDYyLjYgMTUuNDE1IEwgNjMuNCAxMC4yMTUgQyA2My40IDkuOTE1IDYzLjcgOS43MTUgNjQgOS43MTUgTCA2NC41IDkuNzE1IEMgNjUuOSA5LjcxNSA2Ny4yIDkuNzE1IDY3LjkgMTAuNTE1IEMgNjguNCAxMC45MTUgNjguNSAxMS42MTUgNjguNCAxMi42MTUgWiI+PC9wYXRoPgogICAgPHBhdGggZmlsbD0iI2ZmZmZmZiIgZD0iTSA5MC43IDEyLjUxNSBMIDg3IDEyLjUxNSBDIDg2LjcgMTIuNTE1IDg2LjQgMTIuNzE1IDg2LjQgMTMuMDE1IEwgODYuMiAxNC4wMTUgTCA4NS45IDEzLjYxNSBDIDg1LjEgMTIuNDE1IDgzLjMgMTIuMDE1IDgxLjUgMTIuMDE1IEMgNzcuNCAxMi4wMTUgNzMuOSAxNS4xMTUgNzMuMiAxOS41MTUgQyA3Mi44IDIxLjcxNSA3My4zIDIzLjgxNSA3NC42IDI1LjIxNSBDIDc1LjcgMjYuNTE1IDc3LjQgMjcuMTE1IDc5LjMgMjcuMTE1IEMgODIuNiAyNy4xMTUgODQuNSAyNS4wMTUgODQuNSAyNS4wMTUgTCA4NC4zIDI2LjAxNSBDIDg0LjIgMjYuNDE1IDg0LjUgMjYuODE1IDg0LjkgMjYuODE1IEwgODguMyAyNi44MTUgQyA4OC44IDI2LjgxNSA4OS4zIDI2LjQxNSA4OS40IDI1LjkxNSBMIDkxLjQgMTMuMTE1IEMgOTEuNCAxMi45MTUgOTEuMSAxMi41MTUgOTAuNyAxMi41MTUgWiBNIDg1LjUgMTkuODE1IEMgODUuMSAyMS45MTUgODMuNSAyMy40MTUgODEuMyAyMy40MTUgQyA4MC4yIDIzLjQxNSA3OS40IDIzLjExNSA3OC44IDIyLjQxNSBDIDc4LjIgMjEuNzE1IDc4IDIwLjgxNSA3OC4yIDE5LjgxNSBDIDc4LjUgMTcuNzE1IDgwLjMgMTYuMjE1IDgyLjQgMTYuMjE1IEMgODMuNSAxNi4yMTUgODQuMyAxNi42MTUgODQuOSAxNy4yMTUgQyA4NS41IDE3LjgxNSA4NS43IDE4LjcxNSA4NS41IDE5LjgxNSBaIj48L3BhdGg+CiAgICA8cGF0aCBmaWxsPSIjZmZmZmZmIiBkPSJNIDk1LjEgNS45MTUgTCA5MS45IDI2LjIxNSBDIDkxLjggMjYuNjE1IDkyLjEgMjYuOTE1IDkyLjUgMjYuOTE1IEwgOTUuNyAyNi45MTUgQyA5Ni4yIDI2LjkxNSA5Ni43IDI2LjUxNSA5Ni44IDI2LjAxNSBMIDEwMCA2LjExNSBDIDEwMC4xIDUuNzE1IDk5LjggNS40MTUgOTkuNCA1LjQxNSBMIDk1LjggNS40MTUgQyA5NS40IDUuMzE1IDk1LjIgNS41MTUgOTUuMSA1LjkxNSBaIj48L3BhdGg+Cjwvc3ZnPgo=">
								</div>
								<div class="paypal-checkout-loader">
									<div style="height: 30px; width: 30px; display: inline-block; box-sizing: content-box; opacity: 1; filter: alpha(opacity=100); -webkit-animation: rotation .7s infinite linear; -moz-animation: rotation .7s infinite linear; -o-animation: rotation .7s infinite linear; animation: rotation .7s infinite linear; border-left: 8px solid rgba(0, 0, 0, .2); border-right: 8px solid rgba(0, 0, 0, .2); border-bottom: 8px solid rgba(0, 0, 0, .2); border-top: 8px solid #fff; border-radius: 100%;"></div>
								</div>
							</div>
						</div>
						<?php $cartpage->print_paypal_express_button_code(); ?>
						<?php } ?>
					</div>
					<?php } ?>
					<?php echo $wpec_cart_after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by the hook's own callbacks, as before. ?>
				</div>
				<?php } ?>

				<div class="ec_cart_table_shopping_button">
					<?php do_action( 'wp_easycart_cart_before_continue_shopping' ); ?>
					<a class="ec_cart_table_continue_shopping" href="<?php echo esc_attr( $cartpage->return_to_store_page( $cartpage->store_page ) ); ?>"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_continue_shopping' ); ?></a>
				</div>
			</div>
			<?php if ( $wpec_cart_checkout ) { ?>
			<?php /* 6.0.6: on phones, the grand total and Checkout pinned to the bottom of the screen while the summary's own Checkout is off
			   it ( a long cart ). ec-store.js wpeasycart_cart_bar() shows it, fills the total from #ec_cart_total and presses the summary's
			   button; never in the Elementor Cart widget. Out of the flow: no item of this row. */ ?>
			<div class="ec_cart_modern_bar" id="ec_cart_modern_bar" hidden>
				<div class="ec_cart_modern_bar_total"><span class="ec_cart_modern_bar_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_grand_total' ) ); ?></span><span class="ec_cart_modern_bar_amount"><?php echo esc_html( $cartpage->get_grand_total_shown( 'cart' ) ); ?></span></div>
				<a class="ec_cart_modern_bar_button" href="<?php echo esc_attr( wpeasycart_links()->get_cart_page( 'checkout_info' ) ); ?>"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart', 'cart_checkout' ) ); ?></a>
			</div>
			<script>if ( window.wpeasycart_cart_bar ) { window.wpeasycart_cart_bar(); }</script>
			<?php } ?>
		</div>
	</div>
	<?php } ?>

</section>

<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>

<?php do_action( 'wp_easycart_cart_template_end' ); ?>

<?php } ?>
