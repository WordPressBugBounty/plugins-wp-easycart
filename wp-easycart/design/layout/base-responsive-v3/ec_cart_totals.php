<div class="ec_cart_price_row ec_cart_price_row_subtotal">
	<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_subtotal' )?></div>
	<div class="ec_cart_price_row_total" id="ec_cart_subtotal"><?php echo esc_attr( $this->get_subtotal( ) ); ?></div>
</div>
<?php if( get_option( 'ec_option_enable_tips' ) ){ ?>
<?php
	$default_tips = explode( ',', get_option( 'ec_option_default_tips' ) );
	if ( ! is_array( $default_tips ) || count( $default_tips ) == 0 || '' == $default_tips[0] ) {
		$default_tips = array( floatval( 10.00 ), floatval( 15.00 ), floatval( 20.00 ) );
	}
?>
<div class="ec_cart_price_row ec_cart_tips">

	<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tip' ); ?></div>
	<div class="ec_cart_price_row_total" id="ec_cart_tip"><?php echo esc_attr( $this->get_tip_total( ) ); ?></div>
	<ul class="ec_cart_tip_items">
		<?php foreach( $default_tips as $tip_rate ){ ?>
		<li class="ec_cart_tip_item<?php echo ( (float) $GLOBALS['ec_cart_data']->cart_data->tip_rate == (float) $tip_rate ) ? ' ec_tip_selected' : ''; ?>">
			<a href="" onclick="wpeasycart_update_tip( '<?php echo esc_attr( $tip_rate ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-update-tip-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' ); jQuery( this ).parent( ).addClass( 'ec_tip_selected' ); jQuery( document.getElementById( 'ec_cart_tip' ) ).html( jQuery( this ).find( 'span' ).html( ) ); jQuery( document.getElementById( 'ec_cart_tip_custom' ) ).val( '' ); return false;"><strong><?php echo esc_attr( number_format( (float) $tip_rate, 0, '', '' ) ); ?>%</strong><br /><span><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $tip_rate / 100 * $this->order_totals->get_converted_sub_total( ), false ) ); ?></span></a>
		</li>
		<?php }?>
	</ul>
	<div class="ec_cart_tip_item ec_cart_tip_custom_item ec_cart_button_row">
		<label><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tip_custom' ); ?></label>
		<input type="number" id="ec_cart_tip_custom" value="<?php echo ( $GLOBALS['ec_cart_data']->cart_data->tip_rate == 'custom' ) ? number_format( $GLOBALS['ec_cart_data']->cart_data->tip_amount, 2, '.', '' ) : ''; ?>" />
		<input type="button" value="<?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_apply_tip_custom' ); ?>" id="ec_apply_tip_button" class="ec_cart_button" onclick="wpeasycart_update_tip( 'custom', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-update-tip-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' ); return false;" />
		<div class="ec_cart_button_working" id="ec_applying_tip"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_please_wait' )?></div>
	</div>
</div>
<?php }?>
<?php /* 6.0.5: every tax row the store can charge is on the page ( hidden while it is zero with Canada's taxes on ), so ec_update_cart() shows the
   ones an address change brings ( PST from Alberta to Manitoba, HST to Ontario, a US state's tax ) without a reload. */ ?>
<?php if( $this->tax->is_tax_enabled( ) || ( get_option( 'ec_option_enable_easy_canada_tax' ) && $this->order_totals->tax_total > 0 ) ){ ?>
<div class="ec_cart_price_row ec_cart_price_row_tax_total"<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) && $this->order_totals->tax_total <= 0 ) { ?> style="display:none;"<?php }?>>
	<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' )?></div>
	<div class="ec_cart_price_row_total" id="ec_cart_tax"><?php echo esc_attr( $this->get_tax_total( ) ); ?></div>
</div>
<?php }?>
<?php if ( get_option( 'ec_option_use_shipping' ) && ( ( $this->cart->shippable_total_items > 0 && $this->shipping->has_shipping_rates() ) || $this->order_totals->shipping_total > 0 ) && ( ! $is_page_1 || ! get_option( 'ec_option_hide_shipping_rate_page1' ) ) ) { ?>
<div class="ec_cart_price_row ec_cart_price_row_shipping_total">
	<div class="ec_cart_price_row_label">
		<?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' )?>
		<?php if ( get_option( 'ec_option_show_promotion_discount_total' ) ) { ?>
			<?php $cart_shipping_promotion_only = $this->get_cart_shipping_promotion(); ?>
			<?php if ( false !== $cart_shipping_promotion_only ) { ?>
				<div class="ec_cart_promotions_list ec_cart_shipping_discount">
					<div class="ec_details_price_promo_discount"><span class="dashicons dashicons-tag"></span><span class="ec_details_price_promo_discount_label"> <?php echo esc_attr( $GLOBALS['language']->convert_text( $cart_shipping_promotion_only->promotion_name ) ); ?></span><?php if ( $cart_shipping_promotion_only->discount > 0 ) { ?><span class="ec_details_price_promo_discount_minus"> -</span><span class="ec_details_price_promo_discount_total"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $cart_shipping_promotion_only->discount ) ); ?></span><?php }?></div>
				</div>
			<?php }?>
		<?php }?>
		<?php if ( class_exists( 'wp_easycart_shipping_groups' ) ) { wp_easycart_shipping_groups::print_totals_note( $this->shipping ); /* 6.0.2: what fulfillment partners add */ } ?>
	</div>
	<div class="ec_cart_price_row_total" id="ec_cart_shipping"><?php echo esc_attr( $this->get_shipping_total( ) ); ?></div>
	<div class="ec_cart_price_row_loader">
		<div class="ec_cart_price_animate_pulse">
			<div class="ec_cart_price_animate_line_container">
				<div class="ec_cart_price_animate_line_top"></div>
				<div class="ec_cart_price_animate_line_bottom"></div>
			</div>
		</div>
	</div>
</div>
<?php }?>
<?php wp_easycart_offers_template( 'ec_offer_totals_rows.php', array( 'offer_result' => ( isset( $this->offer_result ) ) ? $this->offer_result : null ) ); ?>
<div class="ec_cart_price_row ec_cart_price_row_discount_total<?php if( $this->order_totals->discount_total == 0 ){ ?> ec_no_discount<?php }else{ ?> ec_has_discount<?php }?>">
	<div class="ec_cart_price_row_label">
		<?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_discounts' )?>
		<?php if ( get_option( 'ec_option_show_promotion_discount_total' ) ) { ?>
			<?php $cart_promotion_only = $this->get_cart_promotion(); ?>
			<?php if ( false !== $cart_promotion_only ) { ?>
				<div class="ec_cart_promotions_list ec_cart_promotions_discount">
					<div class="ec_details_price_promo_discount"><span class="dashicons dashicons-tag"></span><span class="ec_details_price_promo_discount_label"> <?php echo esc_attr( $GLOBALS['language']->convert_text( $cart_promotion_only->promotion_name ) ); ?></span></div>
				</div>
			<?php }?>
		<?php }?>
	</div>
	<div class="ec_cart_price_row_total" id="ec_cart_discount"><?php echo esc_attr( $this->get_discount_total( ) ); ?></div>
</div>
<?php if( $this->tax->is_duty_enabled( ) ){ ?>
<div class="ec_cart_price_row ec_cart_price_row_duty_total">
	<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_duty' )?></div>
	<div class="ec_cart_price_row_total" id="ec_cart_duty"><?php echo esc_attr( $this->get_duty_total( ) ); ?></div>
</div>
<?php }?>
<?php $ec_vat_service_row = method_exists( $this, 'vat_row_service' ) && $this->vat_row_service(); /* 6.0.9: VAT from the tax service, the store's own VAT off */ ?>
<?php if( $this->tax->is_vat_enabled( ) || $ec_vat_service_row ){ ?>
<div class="ec_cart_price_row ec_cart_price_row_vat_total"<?php if ( $ec_vat_service_row ) { echo ' data-wpec-vat-service="1"'; echo ( $this->order_totals->vat_total <= 0 ) ? ' style="display:none;"' : ''; } ?>>
	<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' )?> <span id="ec_cart_vat_rate"<?php echo ( $this->order_totals->vat_total <= 0 ) ? ' style="display:none;"' : ''; ?>><?php echo esc_attr( $this->get_vat_rate_formatted( ) ); ?></span></div>
	<div class="ec_cart_price_row_total" id="ec_cart_vat"><?php echo esc_attr( $this->get_vat_total_formatted( ) ); ?></div>
</div>
<?php }?>
<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
<div class="ec_cart_price_row ec_cart_price_row_gst_total"<?php if ( $this->order_totals->gst_total <= 0 ) { ?> style="display:none;"<?php }?>>
	<div class="ec_cart_price_row_label"><span class="ec_cart_gst_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'gst', $this->tax->shipping_state ) ); ?></span> (<span class="ec_cart_gst_rate"><?php echo esc_attr( $this->tax->gst_rate ); ?></span>%)</div>
	<div class="ec_cart_price_row_total" id="ec_cart_gst"><?php echo esc_attr( $this->get_gst_total( ) ); ?></div>
</div>
<?php }?>
<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
<div class="ec_cart_price_row ec_cart_price_row_pst_total"<?php if ( $this->order_totals->pst_total <= 0 ) { ?> style="display:none;"<?php }?>>
	<div class="ec_cart_price_row_label"><span class="ec_cart_pst_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'pst', $this->tax->shipping_state ) ); ?></span> (<span class="ec_cart_pst_rate"><?php echo esc_attr( $this->tax->pst_rate ); ?></span>%)</div>
	<div class="ec_cart_price_row_total" id="ec_cart_pst"><?php echo esc_attr( $this->get_pst_total( ) ); ?></div>
</div>
<?php }?>
<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
<div class="ec_cart_price_row ec_cart_price_row_hst_total"<?php if ( $this->order_totals->hst_total <= 0 ) { ?> style="display:none;"<?php }?>>
	<div class="ec_cart_price_row_label"><span class="ec_cart_hst_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'hst', $this->tax->shipping_state ) ); ?></span> (<span class="ec_cart_hst_rate"><?php echo esc_attr( $this->tax->hst_rate ); ?></span>%)</div>
	<div class="ec_cart_price_row_total" id="ec_cart_hst"><?php echo esc_attr( $this->get_hst_total( ) ); ?></div>
</div>
<?php }?>
<?php if ( count( $this->tax->fees ) > 0 ) { ?>
	<?php foreach ( $this->tax->fees as $fee ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_fee">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $fee->label ); ?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_fee_<?php echo esc_attr( $fee->fee_id ); ?>"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $fee->amount, false ) ); ?></div>
		</div>
	<?php }?>
<?php }?>
<?php if ( class_exists( 'wp_easycart_booking_deposits' ) ) { wp_easycart_booking_deposits::print_totals_rows( $this ); /* 6.0.8: a booking's deposit, the rest paid later */ } ?>
<div class="ec_cart_price_row ec_order_total">
	<div class="ec_cart_price_row_label"><?php echo ( class_exists( 'wp_easycart_booking_deposits' ) && ! empty( $this->order_totals->due_later_total ) ) ? wp_kses_post( wp_easycart_booking_cart::text( 'deposit_due_today' ) ) : wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_grand_total' ); ?></div>
	<div class="ec_cart_price_row_total" id="ec_cart_total"><?php echo esc_attr( $this->get_grand_total( ) ); ?></div>
	<div class="ec_cart_price_row_loader">
		<div class="ec_cart_price_animate_pulse">
			<div class="ec_cart_price_animate_line_container">
				<div class="ec_cart_price_animate_line_top"></div>
				<div class="ec_cart_price_animate_line_bottom"></div>
			</div>
		</div>
	</div>
</div>
