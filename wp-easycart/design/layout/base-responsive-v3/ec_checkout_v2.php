<?php if ( ( get_option( 'ec_option_payment_process_method' ) == 'stripe' || get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' ) ) {
	if ( get_option( 'ec_option_payment_process_method' ) == 'stripe' ) {
		$pkey = get_option( 'ec_option_stripe_public_api_key' );
	} else if ( get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' && get_option( 'ec_option_stripe_connect_use_sandbox' ) ) {
		$pkey = get_option( 'ec_option_stripe_connect_sandbox_publishable_key' );
	} else {
		$pkey = get_option( 'ec_option_stripe_connect_production_publishable_key' );
	}
	$pkey = apply_filters( 'wp_easycart_stripe_connect_publishable_key', $pkey );
?>
<script>
	const stripe = Stripe( '<?php echo esc_attr( $pkey ); ?>' );
</script>
<?php } ?>
<?php
if ( ! isset( $cartpage ) ) {
	$cartpage = $this; /* 6.0.2: the sub-templates and the guest check below use $cartpage */
}
?>
<?php if ( $this->cart->total_items > 0 ) { ?>
<?php if( wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
<input type="hidden" id="ec_grecaptcha_site_key" value="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" />
<?php } ?>

<?php if ( get_option( 'ec_option_onepage_checkout_tabbed' ) ) { ?>
<div class="ec_cart_breadcrumbs_v2">
	<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=cart' ); ?>" class="ec_cart_breadcrumb_item_v2" onclick="return wp_easycart_goto_page_v2( 'cart', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_cart_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'breadcrumb_cart' ) ); ?></a>

	<span class="dashicons dashicons-arrow-right-alt2"></span>
	<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=information' ); ?>" class="ec_cart_breadcrumb_item_v2" onclick="return wp_easycart_goto_page_v2( 'information', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_information_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'breadcrumb_information' ) ); ?></a>

	<?php if ( get_option( 'ec_option_use_shipping' ) && $this->shipping_address_allowed && ( $this->cart->shippable_total_items > 0 || $this->order_totals->handling_total > 0 || $this->cart->excluded_shippable_total_items > 0 ) ) { ?>
	<span class="dashicons dashicons-arrow-right-alt2"></span>
	<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=shipping' ); ?>" class="ec_cart_breadcrumb_item_v2<?php echo ( ! $this->page_allowed( 'shipping' ) ) ? ' wpeasycart-deactivated-link' : ''; ?>" onclick="return wp_easycart_goto_page_v2( 'shipping', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_shipping_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'breadcrumb_shipping' ) ); ?></a>
	<?php }?>

	<span class="dashicons dashicons-arrow-right-alt2"></span>
	<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=payment' ); ?>" class="ec_cart_breadcrumb_item_v2<?php echo ( ! $this->page_allowed( 'payment' ) ) ? ' wpeasycart-deactivated-link' : ''; ?>" onclick="return wp_easycart_goto_page_v2( 'payment', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_payment_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'breadcrumb_payment' ) ); ?></a>
</div>
<?php }?>

<?php /* 6.0.4: not on the cart screen, which is the summary itself ( wp_easycart_goto_page_v2() shows it again for the checkout ). */ ?>
<div class="ec_cart_mobile_summary"<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' style="display:none;"' : ''; ?>>
	<div class="ec_cart_mobile_summary_header" onclick="wpeasycart_mobile_summary();">
		<div class="ec_cart_mobile_summary_header_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'show_order_summary' ) ); ?> <span class="dashicons dashicons-arrow-down-alt2"></span><span class="dashicons dashicons-arrow-up-alt2"></span></div>
		<div class="ec_cart_mobile_summary_header_total" id="ec_cart_mobile_total"><?php echo esc_attr( $this->get_grand_total() ); ?></div>
	</div>
	<div class="ec_cart_mobile_summary_content">
		<div class="ec_cart_summary_lines" data-wpec-summary="mobile" data-updated="<?php echo esc_attr( wp_easycart_summary_text( 'cart_updated', 'Your cart was updated.' ) ); ?>" data-shape="<?php echo esc_attr( wp_easycart_summary_shape( $this ) ); ?>">
			<?php wp_easycart_summary_lines( $this->cart, 'mobile' ); ?>
		</div>

		<?php if ( ! get_option( 'ec_option_onepage_checkout_tabbed' ) ) { ?>
			<div class="ec_cart_show_cart">
				<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=cart' ); ?>" class="ec_cart_show_link" onclick="return true; jQuery( '.ec_cart_mobile_summary_content' ).hide(); return wp_easycart_goto_page_v2( 'cart', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_cart_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'edit_cart' ) ); ?></a>
			</div>
		<?php } ?>
	</div>

	<?php if ( wp_easycart_offers_active() ) { ?>
	<?php wp_easycart_offers_template( 'ec_offer_codes.php', array( 'cartpage' => $this, 'offer_result' => ( isset( $this->offer_result ) ) ? $this->offer_result : null, 'id_suffix' => '_mobile' ) ); ?>
	<?php } else { ?>
	<?php if( get_option( 'ec_option_show_coupons' ) ){ ?>
	<div class="ec_cart_error_message ec_cart_coupon_part" id="ec_coupon_error_mobile"<?php if( $this->is_coupon_expired( ) ){ ?> style="display:block;"<?php }?>><?php echo esc_attr( $this->get_coupon_expiration_note( ) ); ?></div>
	<div class="ec_cart_success_message ec_cart_coupon_part" id="ec_coupon_success_mobile"<?php if( isset( $this->coupon ) && !$this->is_coupon_expired( ) ){?> style="display:block;"<?php }?>><?php if( isset( $this->coupon ) ){ if( $this->discount->coupon_matches <= 0 ){ echo wp_easycart_language( )->get_text( 'cart_coupons', 'coupon_not_applicable' ); }else{ echo wp_easycart_language( )->convert_text( $this->coupon->message ); } } ?></div>
	<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_coupon_part">
		<div class="ec_cart_input_column">
			<input type="text" name="ec_coupon_code_mobile" id="ec_coupon_code_mobile" value="<?php if( isset( $this->coupon ) ){ echo esc_attr( $this->coupon_code ); } ?>" placeholder="<?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_enter_coupon' )?>" />
		</div>
		<div class="ec_cart_button_column">
			<div class="ec_cart_button" id="ec_apply_coupon_mobile" onclick="ec_apply_coupon( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>', true );"><?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
			<div class="ec_cart_button_working" id="ec_applying_coupon_v2_mobile"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_please_wait' )?></div>
		</div>
	</div>
	<?php }?>
	<?php } ?>

	<?php if( get_option( 'ec_option_show_giftcards' ) ){ ?>
	<div class="ec_cart_error_message ec_cart_giftcard_part" id="ec_gift_card_error_mobile"></div>
	<div class="ec_cart_success_message ec_cart_giftcard_part" id="ec_gift_card_success_mobile"<?php if( $this->gift_card != "" ){?> style="display:block;"<?php }?>><?php if( $this->gift_card != "" ){ echo esc_attr( $this->giftcard->message ); } ?></div>
	<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_giftcard_part">
		<div class="ec_cart_input_column">
			<input type="text" name="ec_gift_card_mobile" id="ec_gift_card_mobile" value="<?php echo esc_attr( $this->gift_card ); ?>" placeholder="<?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_enter_gift_code' ); ?>" />
		</div>
		<div class="ec_cart_button_column">
			<div class="ec_cart_button" id="ec_apply_gift_card_mobile" onclick="ec_apply_gift_card( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-gift-card-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>', true );"><?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
			<div class="ec_cart_button_working" id="ec_applying_gift_card_v2_mobile"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_please_wait' )?></div>
		</div>
	</div>
	<?php }?>
</div>

<div class="ec_cart_left<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' ec_cart_full' : ''; ?>">
	
	<?php
	if ( get_option( 'ec_option_onepage_checkout_tabbed' ) ) {
		if ( isset( $current_screen ) && 'cart' == $current_screen ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_v2.php' );
			}
		} else if ( isset( $current_screen ) && 'information' == $current_screen ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_information_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_information_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_information_v2.php' );
			}
		} else if ( isset( $current_screen ) && 'shipping' == $current_screen ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_shipping_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_shipping_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_shipping_v2.php' );
			}
		} else if ( isset( $current_screen ) && 'payment' == $current_screen ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_payment_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_payment_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_payment_v2.php' );
			}
		}
	} else {
		$this->display_page_one_form_start( );
		?>
		<div class="ec_cart_onepage" id="ec_cart_onepage_cart">
		<?php if ( isset( $current_screen ) && 'cart' == $current_screen ) {
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_v2.php' );
			}
		} ?>
		</div>
		<div class="ec_cart_information" id="ec_cart_onepage_info"<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' style="display:none;"' : ''; ?>>
			<?php
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_information_v2.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_information_v2.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_information_v2.php' );
			}
			?>
		</div>
		<?php if ( method_exists( $cartpage, 'account_waits' ) ? ! $cartpage->account_waits() : ( ( ! $cartpage->has_downloads && get_option( 'ec_option_allow_guest' ) ) || '' != $GLOBALS['ec_cart_data']->cart_data->user_id ) ) { /* 6.0.5: or an email locked for a purchase that makes the account */ ?>
			<?php if( get_option( 'ec_option_use_shipping' ) && $this->shipping_address_allowed && ( $this->cart->shippable_total_items > 0 || $this->order_totals->handling_total > 0 || $this->cart->excluded_shippable_total_items > 0 ) ) { ?>
				<div class="ec_cart_shipping" id="ec_cart_onepage_shipping"<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' style="display:none;"' : ''; ?>>
					<?php
					if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_shipping_v2.php' ) ) {
						include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_shipping_v2.php' );
					} else {
						include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_shipping_v2.php' );
					}
					?>
				</div>
			<?php } ?>
			<div class="ec_cart_payment" id="ec_cart_onepage_payment"<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' style="display:none;"' : ''; ?>>
				<?php
				if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_payment_v2.php' ) ) {
					include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_payment_v2.php' );
				} else {
					include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_payment_v2.php' );
				}
				?>
			</div>
			<?php
		} /* No guest checkout allowed */
		$this->display_page_three_form_end( );
	}
	?>

</div>

<div class="ec_cart_right ec_cart_right_v2"<?php echo ( isset( $current_screen ) && 'cart' == $current_screen ) ? ' style="display:none;"' : ''; ?>>
	<div class="ec_cart_header ec_cart_header_no_border">
		<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'order_summary' ) ); ?>
	</div>
	<?php /* 6.0.4: one template draws each line ( ec_cart_summary_line_v2.php ): a quantity stepper and a remove button when quantities can be changed here. */ ?>
	<div class="ec_cart_summary_lines" data-wpec-summary="desktop" data-updated="<?php echo esc_attr( wp_easycart_summary_text( 'cart_updated', 'Your cart was updated.' ) ); ?>" data-shape="<?php echo esc_attr( wp_easycart_summary_shape( $this ) ); ?>">
		<?php wp_easycart_summary_lines( $this->cart, 'desktop' ); ?>
	</div>
	
	<?php if ( ! get_option( 'ec_option_onepage_checkout_tabbed' ) ) { ?>
		<div class="ec_cart_show_cart">
			<a href="<?php echo esc_url_raw( $this->cart_page . $this->permalink_divider . 'eccheckout=cart' ); ?>" class="ec_cart_show_link" onclick="return wp_easycart_goto_page_v2( 'cart', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );" id="wpeasycart_cart_page_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'edit_cart' ) ); ?></a>
		</div>
	<?php } ?>

	<?php if ( wp_easycart_offers_active() ) { ?>
	<?php wp_easycart_offers_template( 'ec_offer_codes.php', array( 'cartpage' => $this, 'offer_result' => ( isset( $this->offer_result ) ) ? $this->offer_result : null, 'id_suffix' => '_v2' ) ); ?>
	<?php } else { ?>
	<?php if( get_option( 'ec_option_show_coupons' ) ){ ?>
	<div class="ec_cart_error_message ec_cart_coupon_part" id="ec_coupon_error"<?php if( $this->is_coupon_expired( ) ){ ?> style="display:block;"<?php }?>><?php echo esc_attr( $this->get_coupon_expiration_note( ) ); ?></div>
	<div class="ec_cart_success_message ec_cart_coupon_part" id="ec_coupon_success"<?php if( isset( $this->coupon ) && !$this->is_coupon_expired( ) ){?> style="display:block;"<?php }?>><?php if( isset( $this->coupon ) ){ if( $this->discount->coupon_matches <= 0 ){ echo wp_easycart_language( )->get_text( 'cart_coupons', 'coupon_not_applicable' ); }else{ echo wp_easycart_language( )->convert_text( $this->coupon->message ); } } ?></div>
	<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_coupon_part">
		<div class="ec_cart_input_column">
			<input type="text" name="ec_coupon_code" id="ec_coupon_code" value="<?php if( isset( $this->coupon ) ){ echo esc_attr( $this->coupon_code ); } ?>" placeholder="<?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_enter_coupon' )?>" />
		</div>
		<div class="ec_cart_button_column">
			<div class="ec_cart_button" id="ec_apply_coupon" onclick="ec_apply_coupon( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
			<div class="ec_cart_button_working" id="ec_applying_coupon_v2"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_please_wait' )?></div>
		</div>
	</div>
	<?php }?>
	<?php } ?>
	<?php if( get_option( 'ec_option_show_giftcards' ) ){ ?>
	<div class="ec_cart_error_message ec_cart_giftcard_part" id="ec_gift_card_error"></div>
	<div class="ec_cart_success_message ec_cart_giftcard_part" id="ec_gift_card_success"<?php if( $this->gift_card != "" ){?> style="display:block;"<?php }?>><?php if( $this->gift_card != "" ){ echo esc_attr( $this->giftcard->message ); } ?></div>
	<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_giftcard_part">
		<div class="ec_cart_input_column">
			<input type="text" name="ec_gift_card" id="ec_gift_card" value="<?php echo esc_attr( $this->gift_card ); ?>" placeholder="<?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_enter_gift_code' ); ?>" />
		</div>
		<div class="ec_cart_button_column">
			<div class="ec_cart_button" id="ec_apply_gift_card" onclick="ec_apply_gift_card( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-gift-card-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language( )->get_text( 'cart_coupons', 'cart_simple_apply' ); ?></div>
			<div class="ec_cart_button_working" id="ec_applying_gift_card_v2"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_please_wait' )?></div>
		</div>
	</div>
	<?php }?>
	
	<div style="width:100%; float:left; height:20px;" class="ec_cart_v2_spacer"></div>

	<?php $this->load_cart_total_lines(); ?>

	<?php do_action( 'wp_easycart_checkout_details_right_end', $this ); ?>

</div>

<?php do_action( 'wpeasycart_checkout_details_after' ); ?>

<?php if( wp_easycart_cart_is_dynamic() ){ ?>
<script type="text/javascript">
	wpeasycart_cart_billing_country_update( );
	wpeasycart_cart_shipping_country_update( );
	jQuery( document.getElementById( 'ec_cart_billing_country' ) ).change( wpeasycart_cart_billing_country_update );
	jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).change( wpeasycart_cart_shipping_country_update );
</script>
<?php }?>
<script>
	window.onpopstate = function( event ){
		var valid_pages = [ 'cart', 'information', 'shipping', 'payment' ];
		if ( null == event.state || undefined == event.state || null == event.state.eccheckout || undefined == event.state.eccheckout ) {
			wp_easycart_goto_page_v2( '<?php echo ( get_option( 'ec_option_onepage_checkout_cart_first' ) ) ? 'cart' : 'information'; ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>', false );
		} else if ( valid_pages.includes( event.state.eccheckout ) ) {
			wp_easycart_goto_page_v2( event.state.eccheckout, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-goto-cart-page-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>', false );
		}
	};
</script>
<?php /* 6.0.2: the order summary stays in view through position: sticky ( ec-checkout-onepage.js ), in both layouts. The script that
   stood here pushed it down with padding on every scroll, without limit, so the page could be scrolled far past the checkout. */ ?>

<div style="clear:both;"></div>
<?php if ( function_exists( 'wp_easycart_checkout_policy_links' ) ) { wp_easycart_checkout_policy_links(); } /* 6.0.7: the store's policy pages ( D22 ) */ ?>
<div id="ec_current_media_size"></div>
<?php }?>
