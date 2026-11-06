<?php $this->display_page_two_form_start( ); ?>
<?php /* 6.0.6: the step and its summary share a wrapper ( .ec_checkout_step ), as the details step: where the page shows one column the
   summary is a bar above the form, and Continue to payment ends the form at every width ( it was the summary's, under the cart and totals ). */
$wpec_step_one_column = ( class_exists( 'wp_easycart_cart_fit' ) && method_exists( 'wp_easycart_cart_fit', 'one_column_sizes' ) ) ? wp_easycart_cart_fit::one_column_sizes() : 'tablet_wide tablet smartphone'; ?>
<div class="ec_checkout_step ec_checkout_step_shipping" data-wpec-one-column="<?php echo esc_attr( $wpec_step_one_column ); ?>">
<div class="ec_cart_left">
	<div class="ec_cart_header ec_top">
		<?php echo wp_easycart_language( )->get_text( 'cart_shipping_method', 'cart_shipping_method_title' ); ?>
	</div>
	<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
		<?php echo wp_easycart_language( )->get_text( 'cart_shipping_method', 'cart_shipping_method_please_select_one' ); ?>
	</div>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_country"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_title' ); ?></label>
		<?php $this->ec_cart_display_shipping_methods( wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ),wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ), "RADIO" ); ?>
	</div>
	<?php do_action( 'wp_easycart_cart_shipping_post_methods' ); ?>
	<?php do_action( 'wpeasycart_checkout_fields', 'delivery', $this ); /* 6.0.2: checkout fields ( WP EasyCart PRO ) */ ?>

	<div class="ec_cart_error_row" id="ec_checkout_error">
		<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_checkout_details_errors' )?>
	</div>

	<?php if( $this->shipping->shipping_method != "live" || $this->shipping->has_live_rates ){ ?>
	<div class="ec_cart_button_row ec_checkout_continue_row">
		<input type="submit" value="<?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_continue_payment' ); ?>" class="ec_cart_button ec_cart_button_shipping_next" onclick="wp_easycart_cart_shipping_next();" />
		<div class="wp-easycart-ld-ring wp-easycart-ld-spin" style="color:#fff"></div>
	</div>
	<?php } ?>
</div>

<?php /* 6.0.6: the order summary ( D2–D5 ), shared with the details step. */
$this->display_checkout_summary( 'checkout_shipping' ); ?>

</div><?php /* .ec_checkout_step */ ?>
<?php $this->display_page_two_form_end( ); ?>

<div style="clear:both;"></div>
<?php if ( function_exists( 'wp_easycart_checkout_policy_links' ) ) { wp_easycart_checkout_policy_links(); } /* 6.0.7: the store's policy pages ( D22 ) */ ?>
<div id="ec_current_media_size"></div>
