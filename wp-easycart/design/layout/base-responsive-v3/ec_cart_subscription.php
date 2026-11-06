<?php
$ua = sanitize_text_field( $_SERVER["HTTP_USER_AGENT"] );
$safariorchrome = strpos($ua, 'Safari') ? true : false;
$chrome = strpos($ua, 'Chrome') ? true : false;
if ( $safariorchrome && !$chrome )
	$safari = true;
else
	$safari = false;

$ipad = (bool) strpos( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 'iPad' );
$iphone = (bool) strpos( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 'iPhone' );

$is_admin = ( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) ) && ! get_option( 'ec_option_hide_live_editor' ) );

if ( isset( $_GET['preview'] ) ) {
	$is_preview = true;
} else {
	$is_preview = false;
}

if ( isset( $_GET['previewholder'] ) )
	$is_preview_holder = true;
else
	$is_preview_holder = false;

// END CHECK // 

/* PREVIEW CONTENT */
if ( $is_preview_holder && $is_admin ) { ?>

<div class="ec_admin_preview_container" id="ec_admin_preview_container">
	<div class="ec_admin_preview_content">
		<div class="ec_admin_preview_button_container">
			<div class="ec_admin_preview_ipad_landscape"><input type="button" onclick="ec_admin_ipad_landscape_preview();" value="iPad Landscape"></div>
			<div class="ec_admin_preview_ipad_portrait"><input type="button" onclick="ec_admin_ipad_portrait_preview();" value="iPad Portrait"></div>
			<div class="ec_admin_preview_iphone_landscape"><input type="button" onclick="ec_admin_iphone_landscape_preview();" value="iPhone Landscape"></div>
			<div class="ec_admin_preview_iphone_portrait"><input type="button" onclick="ec_admin_iphone_portrait_preview();" value="iPhone Portrait"></div>
		</div>
		<div id="ec_admin_preview_content" class="ec_admin_preview_wrapper ipad landscape">
			<iframe src="<?php echo esc_attr( $this->cart_page . $this->permalink_divider ); ?>preview=true" width="100%" height="100%" id="ec_admin_preview_iframe"></iframe>
		</div>
	</div>
</div>

<?php } else if ( $is_admin && !$safari && !$is_preview ) { ?>

<div class="ec_admin_successfully_update_container" id="ec_admin_page_updated">
	<div class="ec_admin_successfully_updated">
		<div>Your Page Settings Have Been Updated Successfully. The Page Will Now Reload.</div>
	</div>
</div>

<div class="ec_admin_loader_container" id="ec_admin_page_updated_loader">
	<div class="ec_admin_loader">
		<div>Updating Your Page Options...</div>
	</div>
</div>

<div class="ec_admin_loader_bg" id="ec_admin_loader_bg"></div>

<div id="ec_page_editor" class="ec_slideout_editor ec_display_editor_false ec_cart_editor">
	<div id="ec_page_editor_openclose_button" class="ec_slideout_openclose" data-post-id="<?php global $post; echo ( isset( $post->ID ) ) ? esc_attr( $post->ID ) : 0; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-page-options' ) ); ?>">
		<div class="dashicons dashicons-admin-generic"></div>
	</div>

	<div class="ec_admin_preview_button"><a href="<?php echo esc_attr( $this->cart_page . $this->permalink_divider ); ?>previewholder=true" target="_blank">Show Device Preview</a></div>

	<div class="ec_admin_page_size">Cart Options</div>
	<div><strong>Desktop Columns</strong></div>
	<div><select id="ec_option_cart_columns_desktop">
			<option value="0"<?php if ( get_option( 'ec_option_cart_columns_desktop' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_cart_columns_desktop' ) == "1" ) {?> selected="selected"<?php }?>>1 Column</option>
			<option value="2"<?php if ( get_option( 'ec_option_cart_columns_desktop' ) == "2" ) {?> selected="selected"<?php }?>>2 Columns</option>
	</select></div>
	<div><strong>Tablet Landscape Columns</strong></div>
	<div><select id="ec_option_cart_columns_laptop">
			<option value="0"<?php if ( get_option( 'ec_option_cart_columns_laptop' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_cart_columns_laptop' ) == "1" ) {?> selected="selected"<?php }?>>1 Column</option>
			<option value="2"<?php if ( get_option( 'ec_option_cart_columns_laptop' ) == "2" ) {?> selected="selected"<?php }?>>2 Columns</option>
	</select></div>
	<div><strong>Tablet Portfolio Columns</strong></div>
	<div><select id="ec_option_cart_columns_tablet_wide">
			<option value="0"<?php if ( get_option( 'ec_option_cart_columns_tablet_wide' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_cart_columns_tablet_wide' ) == "1" ) {?> selected="selected"<?php }?>>1 Column</option>
			<option value="2"<?php if ( get_option( 'ec_option_cart_columns_tablet_wide' ) == "2" ) {?> selected="selected"<?php }?>>2 Columns</option>
	</select></div>
	<div><strong>Smartphone Landscape Columns</strong></div>
	<div><select id="ec_option_cart_columns_tablet">
			<option value="0"<?php if ( get_option( 'ec_option_cart_columns_tablet' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_cart_columns_tablet' ) == "1" ) {?> selected="selected"<?php }?>>1 Column</option>
			<option value="2"<?php if ( get_option( 'ec_option_cart_columns_tablet' ) == "2" ) {?> selected="selected"<?php }?>>2 Columns</option>
	</select></div>
	<div><strong>Smartphone Portfolio Columns</strong></div>
	<div><select id="ec_option_cart_columns_smartphone">
			<option value="0"<?php if ( get_option( 'ec_option_cart_columns_smartphone' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_cart_columns_smartphone' ) == "1" ) {?> selected="selected"<?php }?>>1 Column</option>
			<option value="2"<?php if ( get_option( 'ec_option_cart_columns_smartphone' ) == "2" ) {?> selected="selected"<?php }?>>2 Columns</option>
	</select></div>
	<div><strong>Dark/Light Text</strong></div>
	<div><select id="ec_option_use_dark_bg">
			<option value="0"<?php if ( get_option( 'ec_option_use_dark_bg' ) == "" ) {?> selected="selected"<?php }?>>Select One</option>
			<option value="1"<?php if ( get_option( 'ec_option_use_dark_bg' ) == "1" ) {?> selected="selected"<?php }?>>White Text</option>
			<option value="0"<?php if ( get_option( 'ec_option_use_dark_bg' ) == "0" ) {?> selected="selected"<?php }?>>Dark Text</option>
	</select></div>

	<div><input type="button" value="APPLY AND SAVE" onclick="ec_admin_save_cart_options(); return false;" /></div>

	<div class="ec_editor_link_row"><a href="<?php echo esc_attr( get_admin_url() ); ?>admin.php?page=ec_adminv2&ec_page=store-setup&ec_panel=basic-settings#cart-settings" target="_blank">Edit Basic Cart Settings</a></div>

</div>

<script>
function ec_admin_save_cart_options() {
	jQuery( "#ec_admin_page_updated_loader" ).show();
	jQuery( "#ec_admin_loader_bg" ).show();
	var data = {
		action: 'ec_ajax_save_cart_options',
		ec_option_cart_columns_desktop: jQuery( '#ec_option_cart_columns_desktop' ).val(),
		ec_option_cart_columns_laptop: jQuery( '#ec_option_cart_columns_laptop' ).val(),
		ec_option_cart_columns_tablet_wide: jQuery( '#ec_option_cart_columns_tablet_wide' ).val(),
		ec_option_cart_columns_tablet: jQuery( '#ec_option_cart_columns_tablet' ).val(),
		ec_option_cart_columns_smartphone: jQuery( '#ec_option_cart_columns_smartphone' ).val(),
		ec_option_use_dark_bg: jQuery( '#ec_option_use_dark_bg' ).val(),
		nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-cart-options' ) ); ?>'
	}
	jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function(data) { 
		jQuery( "#ec_admin_page_updated_loader" ).hide();
		jQuery( "#ec_admin_page_updated" ).show();
		jQuery( "#ec_admin_loader_bg" ).fadeOut( 'slow' );
		location.reload();
	} } );
	jQuery( '#ec_page_editor' ).animate( { left:'-290px' }, {queue:false, duration:220} ).removeClass( 'ec_display_editor_true' ).addClass( 'ec_display_editor_false' );
}
</script>

<?php }// Close editor content ?>

<?php do_action( 'wp_easycart_subscription_top', $product ); ?>
<?php /* 6.0.3: a WP EasyCart PRO plan group's monthly / yearly choice for this tier ( links to the other interval's page ). */ ?>
<?php do_action( 'wpeasycart_subscription_page_plan_choices', $product ); ?>

<section class="ec_cart_page ec_cart_subscription">

	<?php if ( $product->is_subscription_item && $product->trial_period_days > 0 ) { ?>
	<?php
	/* 6.0.3: the free trial as a notice like My Account's ( when it ends and what the first payment is, with the code taken off when
	   Stripe takes it off that payment: wp_easycart_subscription_trial_text() ), not a grey box. The lines below are for a page drawn
	   without it. */
	$ec_sub_trial_ends = time() + (int) $product->trial_period_days * DAY_IN_SECONDS; /* format_date() shows it in the site's time zone */
	$ec_sub_trial_pays = $GLOBALS['currency']->get_currency_display( ( (float) $product->price + ( isset( $option_total ) ? (float) $option_total : 0 ) ) * max( 1, (int) $subscription_quantity ) );
	?>
	<div class="ec_subscription_trial" role="note">
		<strong class="ec_subscription_trial_title"><?php echo wp_easycart_language()->get_text( 'product_page', 'product_page_start_trial_1' ); ?> <?php echo esc_attr( $product->trial_period_days ); ?> <?php echo wp_easycart_language()->get_text( 'product_page', 'product_page_start_trial_2' ); ?></strong>
		<span class="ec_subscription_trial_text"><?php echo esc_html( ! empty( $subscription_trial_text ) ? $subscription_trial_text : str_replace( array( '[date]', '[price]' ), array( ec_subscription::format_date( $ec_sub_trial_ends ), wp_strip_all_tags( html_entity_decode( (string) $ec_sub_trial_pays, ENT_QUOTES, 'UTF-8' ) ) ), ec_subscription::get_text( 'subscription_details_trial_notice', 'Your free trial ends on [date]. Your first payment of [price] is taken then.' ) ) ); ?></span>
	</div>
	<?php }?>

	<div class="ec_cart_left">

		<div id="ec_cart_payment_one_column">

			<div class="ec_cart_header ec_top" style="color:#999 !important; margin-bottom:0px;">
				<?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_label' )?>
			</div>

			<div class="ec_cart_price_row ec_cart_price_row_subscription_title">
				<div class="ec_cart_price_row_label"><?php echo wp_easycart_escape_html( class_exists( 'wp_easycart_subscription_choices' ) ? wp_easycart_subscription_choices::title( $product ) : $product->title ); ?></div>
				<div class="ec_cart_price_row_total" id="ec_cart_subtotal_mobile"><?php echo esc_attr( $product->get_price_formatted( $subscription_quantity, $product->price ) ); ?></div>
			</div>
			<?php /* 6.0.5: the plan's choices under the item ( billing, the usage level ), each a line that opens a list: wp_easycart_subscription_choices. */ ?>
			<?php do_action( 'wpeasycart_subscription_summary_choices', $product, 'mobile' ); ?>

			<?php if ( $this->subscription_option1 != 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option1">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option1_label ) ); ?></div>
				<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option1_name ) ); ?></div>
			</div>
			<?php if ( $subscription_option1->optionitem_price > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option1">
				<div class="ec_cart_price_row_label"></div>
				<div class="ec_cart_price_row_total" id="ec_cart_option1_total_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option1->optionitem_price, $subscription_quantity ) ); ?></div>
			</div>
			<?php }?>
			<?php }?>

			<?php if ( $this->subscription_option2 != 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option2">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option2_label ) ); ?></div>
				<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option2_name ) ); ?></div>
			</div>
			<?php if ( $subscription_option2->optionitem_price > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option2">
				<div class="ec_cart_price_row_label"></div>
				<div class="ec_cart_price_row_total" id="ec_cart_option2_total_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option2->optionitem_price, $subscription_quantity ) ); ?></div>
			</div>
			<?php }?>
			<?php }?>

			<?php if ( $this->subscription_option3 != 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option3">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option3_label ) ); ?></div>
				<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option3_name ) ); ?></div>
			</div>
			<?php if ( $subscription_option3->optionitem_price > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option3">
				<div class="ec_cart_price_row_label"></div>
				<div class="ec_cart_price_row_total" id="ec_cart_option3_total_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option3->optionitem_price, $subscription_quantity ) ); ?></div>
			</div>
			<?php }?>
			<?php }?>

			<?php if ( $this->subscription_option4 != 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option4">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option4_label ) ); ?></div>
				<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option4_name ) ); ?></div>
			</div>
			<?php if ( $subscription_option4->optionitem_price > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option4">
				<div class="ec_cart_price_row_label"></div>
				<div class="ec_cart_price_row_total" id="ec_cart_option4_total_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option4->optionitem_price, $subscription_quantity ) ); ?></div>
			</div>
			<?php }?>
			<?php }?>

			<?php if ( $this->subscription_option5 != 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option5_label ) ); ?></div>
				<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $this->subscription_option5_name ) ); ?> </div>   
			</div>
			<?php if ( $subscription_option5->optionitem_price > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
				<div class="ec_cart_price_row_label"></div>
				<div class="ec_cart_price_row_total" id="ec_cart_option5_total_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option5->optionitem_price, $subscription_quantity ) ); ?></div>
			</div>
			<?php }?>
			<?php }?>

			<?php
			$subscription_advanced_options_display = apply_filters( 'wp_easycart_subscription_modifiers_display_list', $this->subscription_advanced_options, $product );
			if ( $subscription_advanced_options_display ) {
				foreach( $subscription_advanced_options_display as $option ) { ?>
				<div class="ec_cart_price_row ec_cart_price_row_subscription_adv_option">
					<div class="ec_cart_price_row_label"><?php echo esc_attr( $option['option_label'] ); ?></div>
					<div class="ec_cart_price_row_total"><?php
					if ( 'dimensions1' === $option['option_type'] || 'dimensions2' === $option['option_type'] ) {
						/* 6.0.5: a size is kept as JSON ( 24" x 36" is ["24","36"] ): written as the cart writes it. */
						if ( class_exists( 'wp_easycart_size_option' ) ) {
							echo esc_attr( wp_easycart_size_option::text( $option['optionitem_value'] ) );
						} else {
							$wpeasycart_size_values = is_array( $option['optionitem_value'] ) ? $option['optionitem_value'] : json_decode( (string) $option['optionitem_value'], true );
							$wpeasycart_size_values = is_array( $wpeasycart_size_values ) ? array_values( $wpeasycart_size_values ) : array();
							$wpeasycart_size_mark   = get_option( 'ec_option_enable_metric_unit_display' ) ? '' : '"';
							if ( 2 === count( $wpeasycart_size_values ) ) {
								echo esc_attr( $wpeasycart_size_values[0] . $wpeasycart_size_mark . ' x ' . $wpeasycart_size_values[1] . $wpeasycart_size_mark );
							} elseif ( 4 === count( $wpeasycart_size_values ) ) {
								echo esc_attr( $wpeasycart_size_values[0] . ' ' . $wpeasycart_size_values[1] . $wpeasycart_size_mark . ' x ' . $wpeasycart_size_values[2] . ' ' . $wpeasycart_size_values[3] . $wpeasycart_size_mark );
							}
						}
					} else {
						echo esc_attr( $option['optionitem_value'] ); 
					} 
					?></div>   
				</div>
					<?php 
					$optionitem = $GLOBALS['ec_options']->get_optionitem( $option['optionitem_id'] );
					$optionitem_price = 0;
					if ( $optionitem->optionitem_enable_custom_price_label && ( $optionitem->optionitem_price != 0 || ( isset( $optionitem->optionitem_price ) && $optionitem->optionitem_price != 0 ) || ( isset( $optionitem->optionitem_price_onetime ) && $optionitem->optionitem_price_onetime != 0 ) ) ) { ?>
						<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
							<div class="ec_cart_price_row_label"></div>
							<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $optionitem->optionitem_custom_price_label ) ); ?></div>
						</div>
					<?php } else if ( $optionitem && $optionitem->optionitem_price > 0 ) {
						if ( 'number' == $option['option_type'] ) {
							$optionitem_price = ( $optionitem->optionitem_price * (int) $option['optionitem_value'] );
						} else {
							$optionitem_price = $optionitem->optionitem_price;
						}
						if ( $optionitem_price > 0 ) { ?>
						<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
							<div class="ec_cart_price_row_label"></div>
							<div class="ec_cart_price_row_total"><?php echo esc_attr( $product->get_option_price_formatted( $optionitem_price, $subscription_quantity ) ); ?></div>
						</div>
						<?php }
					} else if ( $optionitem && $optionitem->optionitem_price_onetime > 0 ) {
						if ( 'number' == $option['option_type'] ) {
							$optionitem_price = ( $optionitem->optionitem_price_onetime * (int) $option['optionitem_value'] );
						} else {
							$optionitem_price = $optionitem->optionitem_price_onetime;
						}
						if ( $optionitem_price > 0 ) { ?>
						<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
							<div class="ec_cart_price_row_label"></div>
							<div class="ec_cart_price_row_total"><?php echo esc_attr( $product->get_option_price_formatted( $optionitem_price, 1 ) ); ?></div>
						</div>
						<?php }
					}
				}
			}?>

			<div class="ec_cart_price_row ec_cart_price_row_discount_total<?php if ( $discount_amount == 0 ) { ?> ec_no_discount<?php } else { ?> ec_has_discount<?php }?>">
				<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_discounts' )?></div>
				<div class="ec_cart_price_row_total" id="ec_cart_discount_mobile"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( (-1)*$discount_amount ) ); ?></div>
			</div>

			<?php if ( $product->is_taxable ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_tax_total"<?php if ( $tax_total <= 0 ) { ?> style="display:none;"<?php }?> id="ec_cart_tax_row_mobile">
				<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_tax' )?></div>
				<div class="ec_cart_price_row_total" id="ec_cart_tax_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $tax_total, 1 ) ); ?></div>
			</div>
			<?php }?>

			<?php if ( $product->vat_rate > 0 ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_vat_total"<?php if ( $vat_total <= 0 ) { ?> style="display:none;"<?php }?> id="ec_cart_vat_row_mobile">
				<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_vat' ); ?> <span id="ec_cart_vat_rate_mobile"<?php echo ( $vat_total <= 0 ) ? ' style="display:none;"' : ''; ?>><?php echo esc_attr( $this->get_vat_rate_formatted( $vat_rate ) ); ?></span></div>
				<div class="ec_cart_price_row_total" id="ec_cart_vat_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $vat_total, 1 ) ); ?></div>
			</div>
			<?php }?>

			<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_gst_total" id="ec_cart_gst_row_mobile"<?php if ( $gst_total <= 0 ) { ?> style="display:none"<?php }?>>
				<div class="ec_cart_price_row_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'gst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?> (<span id="ec_cart_gst_rate_mobile"><?php echo esc_attr( $gst_rate ); ?></span>%)</div>
				<div class="ec_cart_price_row_total" id="ec_cart_gst_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $gst_total, 1 ) ); ?></div>
			</div>
			<?php }?>
			<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_pst_total" id="ec_cart_pst_row_mobile"<?php if ( $pst_total <= 0 ) { ?> style="display:none"<?php }?>>
				<div class="ec_cart_price_row_label"><span id="ec_cart_pst_label_mobile"><?php echo esc_html( wp_easycart_canada_tax_label( 'pst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?></span> (<span id="ec_cart_pst_rate_mobile"><?php echo esc_attr( $pst_rate ); ?></span>%)</div>
				<div class="ec_cart_price_row_total" id="ec_cart_pst_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $pst_total, 1 ) ); ?></div>
			</div>
			<?php }?>
			<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_hst_total" id="ec_cart_hst_row_mobile"<?php if ( $hst_total <= 0 ) { ?> style="display:none"<?php }?>>
				<div class="ec_cart_price_row_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'hst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?> (<span id="ec_cart_hst_rate_mobile"><?php echo esc_attr( $hst_rate ); ?></span>%)</div>
				<div class="ec_cart_price_row_total" id="ec_cart_hst_mobile"><?php echo esc_attr( $product->get_option_price_formatted( $hst_total, 1 ) ); ?></div>
			</div>
			<?php }?>
		
			<?php if( get_option( 'ec_option_collect_shipping_for_subscriptions' ) && get_option( 'ec_option_use_shipping' ) && $product->is_shippable ){ ?>
			<div class="ec_cart_price_row ec_cart_price_row_shipping_total" id="ec_cart_shipping_row_mobile"<?php if( ! $this->shipping->has_shipping_rates() ){ ?> style="display:none;"<?php }?>>
				<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' )?></div>
				<div class="ec_cart_price_row_total" id="ec_cart_shipping_mobile"><?php echo esc_attr( ( $product->subscription_shipping_recurring ) ? $product->get_option_price_formatted( $shipping_total, 1 ) : $GLOBALS['currency']->get_currency_display( $shipping_total ) ); ?></div>
			</div>
			<?php }?>

			<div class="ec_cart_price_row ec_cart_price_row_grand_total">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( apply_filters( 'wp_easycart_subscription_grand_total_label', wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_grand_total' ), $product ) ); ?></div>
				<div class="ec_cart_price_row_total" id="ec_cart_total_mobile"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $grand_total ) ); ?></div>
			</div>
			<div class="ec_subscription_renewal" id="ec_cart_renewal_note_mobile" role="note"<?php if ( empty( $subscription_renewal_note ) ) { ?> style="display:none;"<?php } ?>><?php echo esc_html( isset( $subscription_renewal_note ) ? $subscription_renewal_note : '' ); ?></div> <?php /* 6.0.3: what it renews at when the code comes off the first payment only */ ?>

			<?php do_action( 'wp_easycart_cart_subscription_after_grand_total', $product ); ?>

			<?php if ( $product->subscription_signup_fee > 0 ) { ?>
			<div class="ec_cart_price_row_total ec_cart_price_row_fees">
				<?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_signup_fee_notice1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->subscription_signup_fee * $subscription_quantity ) ); ?> <?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_signup_fee_notice2' ); ?>
			</div>
			<?php }?>

			<?php if ( ( function_exists( 'wp_easycart_subscription_quantity_allowed' ) ? wp_easycart_subscription_quantity_allowed( $product ) : ! get_option( 'ec_option_subscription_one_only' ) ) ) { /* 6.0.5: a price per seat is sold by quantity */ ?>
			<form action="<?php echo esc_attr( $this->cart_page ); ?>" method="POST" enctype="multipart/form-data" class="ec_add_to_cart_form">
			<input type="hidden" name="ec_cart_form_action" value="process_update_subscription_quantity" />
			<input type="hidden" name="ec_cart_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-cart-subscription-update-item-' . $product->product_id ) ); ?>" />
			<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->product_id ); ?>" />
			<?php /* 6.0.3: a quantity stepper with Update beside it; the + button stops only at a real limit ( wp_easycart_subscription_quantity_max() ). */ $ec_sub_max = wp_easycart_subscription_quantity_max( $product ); ?>
			<div class="ec_subscription_quantity">
				<div class="ec_subscription_stepper">
					<input type="button" value="&minus;" class="ec_minus" onclick="ec_minus_quantity( '<?php echo esc_attr( $product->product_id ); ?>', <?php echo esc_attr( $product->min_purchase_quantity ); ?> );" />
					<input type="number" value="<?php echo esc_attr( $subscription_quantity ); ?>" id="ec_quantity_<?php echo esc_attr( $product->product_id ); ?>" name="ec_quantity" autocomplete="off" step="1" min="<?php if ( $product->min_purchase_quantity > 0 ) { echo esc_attr( $product->min_purchase_quantity ); } else { echo '1'; } ?>"<?php if ( $ec_sub_max > 0 ) { ?> max="<?php echo esc_attr( $ec_sub_max ); ?>"<?php } ?> class="ec_quantity" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'product_details', 'product_details_quantity' ) ) ); ?>" />
					<input type="button" value="+" class="ec_plus" onclick="ec_plus_quantity( '<?php echo esc_attr( $product->product_id ); ?>', <?php echo ( $ec_sub_max > 0 ) ? '1' : '0'; ?>, <?php echo ( $ec_sub_max > 0 ) ? esc_attr( $ec_sub_max ) : '10000000'; ?> );" />
				</div>
				<input type="submit" class="ec_cartitem_update_button" id="ec_cartitem_update_<?php echo esc_attr( $product->product_id ); ?>" value="<?php echo wp_easycart_language()->get_text( 'cart', 'cart_item_update_button' )?>" />
			</div>
			</form>
			<?php }?>

			<?php if ( get_option( 'ec_option_show_coupons' ) ) { ?>
			<div class="ec_cart_header">
				<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_coupon_title' )?>
			</div>

			<div class="ec_cart_error_message" id="ec_coupon_error_mobile"></div>
			<div class="ec_cart_success_message" id="ec_coupon_success_mobile"<?php if ( isset( $this->coupon ) ) {?> style="display:block;"<?php }?>><?php if ( isset( $this->coupon ) ) { if ( $this->discount->coupon_matches <= 0 ) { echo wp_easycart_language()->get_text( 'cart_coupons', 'coupon_not_applicable' ); } else { echo wp_easycart_language()->convert_text( $this->coupon->message ); } } ?></div>
			<div class="ec_subscription_coupon">
			<div class="ec_cart_input_row">
				<input type="text" name="ec_coupon_code_mobile" id="ec_coupon_code_mobile" value="<?php if ( isset( $this->coupon ) ) { echo esc_attr( $this->coupon_code ); } ?>" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_coupon' )?>" />
			</div>
			<div class="ec_cart_button_row">
				<div class="ec_cart_button" id="ec_apply_coupon_mobile" onclick="ec_apply_subscription_coupon( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->manufacturer_id ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-subscription-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>', true );"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_apply_coupon' ); ?></div>
				<div class="ec_cart_button_working" id="ec_applying_coupon_mobile"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' )?></div>
			</div>
			</div>
			<?php }?>

		</div>

		<?php $this->display_subscription_form_start( $product->model_number ); ?>

		<?php if( wp_easycart_recaptcha_ready() ){ ?>
			<input type="hidden" id="ec_grecaptcha_site_key" value="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" />
		<?php }?>

		<?php if ( '' == $GLOBALS['ec_cart_data']->cart_data->user_id ) { ?>
		<?php
		/* 6.0.5: the email first ( Matt: after Sign up a shopper who is not signed in found an almost empty page ). The email decides what
		   comes next: the password of the account it has ( #ec_user_login_form, the page's own sign in ), a password for a new account
		   ( #ec_user_contact_form, Create account ), or, with "New subscribers choose a password after paying", nothing: the email is locked
		   and the checkout below opens ( #ec_subscription_after_account; the account is made when they pay ). Until then the checkout is
		   drawn blurred and out of reach. Change takes the lock away. Class wp_easycart_subscription_signup, ec-store.js wpeasycart_subscription_*. */
		$wpec_signup       = wp_easycart_subscription_signup::page_state();
		$wpec_signup_email = (string) $wpec_signup['email'];
		$wpec_signup_mark  = ( '' !== $wpec_signup_email ) ? ( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $wpec_signup_email, 0, 1, 'UTF-8' ), 'UTF-8' ) : strtoupper( substr( $wpec_signup_email, 0, 1 ) ) ) : '';
		?>

		<div id="ec_cart_create_account_loader" class="wpec-busy ec_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
			<div class="wpec-busy-card" role="status" aria-live="polite">
				<span class="wpec-busy-spinner" aria-hidden="true"></span>
				<span class="wpec-busy-status"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'create_account_please_wait' ); ?></span>
			</div>
		</div>

		<div class="ec_subscription_account" id="ec_subscription_account" data-state="<?php echo $wpec_signup['locked'] ? 'later' : 'email'; ?>" data-later="<?php echo $wpec_signup['later'] ? '1' : '0'; ?>" data-nonce="<?php echo esc_attr( $wpec_signup['nonce'] ); ?>">
			<div class="ec_cart_header ec_top" id="ec_user_logged_out_header">
				<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_title' ) ); ?>
			</div>

			<div class="ec_cart_input_row ec_subscription_email_entry">
				<label for="ec_contact_email"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_email' ) ); ?>*</label>
				<div class="ec_subscription_email_field">
					<input type="email" name="ec_contact_email" id="ec_contact_email" class="ec_cart_contact_information_input_text" value="<?php echo esc_attr( $wpec_signup_email ); ?>" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" aria-describedby="ec_subscription_email_hint"<?php echo $wpec_signup['locked'] ? ' readonly' : ''; ?> />
					<button type="button" class="ec_cart_button ec_subscription_email_continue" id="ec_subscription_email_continue"><?php echo esc_html( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_continue', 'Continue' ) ) ); ?></button>
				</div>
				<div class="ec_cart_error_row" id="ec_contact_email_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_email' ); ?>
				</div>
				<div class="ec_cart_error_row ec_subscription_email_busy" id="ec_subscription_email_busy" role="alert"></div>
				<p class="ec_subscription_account_hint" id="ec_subscription_email_hint"><?php echo wp_kses_post( wp_easycart_subscription_signup::text( 'subscription_email_hint', 'Start with your email. If you already have an account, we’ll ask for your password.' ) ); ?></p>
			</div>

			<?php /* The email once settled, with Change ( the signed-in card's look, ec-store.css .ec_cart_signed_in_v2 ); the line under it says what comes next. */ ?>
			<div class="ec_cart_input_row ec_cart_signed_in_v2 ec_subscription_email_locked" id="ec_subscription_email_locked">
				<span class="ec_cart_signed_in_avatar ec_subscription_email_mark" aria-hidden="true"><?php echo esc_html( $wpec_signup_mark ); ?></span>
				<span class="ec_cart_signed_in_who">
					<span class="ec_cart_signed_in_name ec_subscription_email_value"><?php echo esc_html( $wpec_signup_email ); ?></span>
					<span class="ec_cart_signed_in_email ec_subscription_account_note" aria-live="polite" data-note-existing="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_existing', 'Welcome back. Enter your password to sign in.' ) ) ); ?>" data-note-new="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_new', 'Create a password for your new account.' ) ) ); ?>" data-note-later="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_later', 'You’ll choose a password for your account after checkout.' ) ) ); ?>"><?php echo $wpec_signup['locked'] ? esc_html( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_later', 'You’ll choose a password for your account after checkout.' ) ) ) : ''; ?></span>
				</span>
				<span class="ec_cart_signed_in_switch"><a href="#" role="button" class="ec_cart_login_header_link ec_subscription_email_change" id="ec_subscription_email_change"><?php echo esc_html( wp_strip_all_tags( wp_easycart_subscription_signup::text( 'subscription_email_change', 'Change' ) ) ); ?></a></span>
			</div>

			<?php /* A new email that needs its password now: the fields Create account always asked for ( the email is the one above ). */ ?>
			<div id="ec_user_contact_form">
				<div class="ec_cart_error" id="ec_subscription_email_exists" style="display:none;">
					<div>
						<?php echo wp_easycart_language( )->get_text( "ec_errors", "register_email_error" ); ?>
					</div>
				</div>

				<?php if ( get_option( 'ec_option_use_contact_name' ) ) { ?>
				<div class="ec_cart_input_row">
					<div class="ec_cart_input_left_half">
						<label for="ec_contact_first_name"><?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_first_name' ); ?>*</label>
						<?php $this->ec_cart_display_contact_first_name_input(); ?>
						<div class="ec_cart_error_row" id="ec_contact_first_name_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_first_name' ); ?>
						</div>
					</div>
					<div class="ec_cart_input_right_half">
						<label for="ec_contact_last_name"><?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_last_name' ); ?>*</label>
						<?php $this->ec_cart_display_contact_last_name_input(); ?>
						<div class="ec_cart_error_row" id="ec_contact_last_name_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_last_name' ); ?>
						</div>
					</div>
				</div>
				<?php }?>

				<div class="ec_cart_input_row">
					<?php do_action( 'wpeasycart_pre_password_display' ); ?>
					<label for="ec_contact_password"><?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_password' ); ?>*</label>
					<?php $this->ec_cart_display_contact_password_input(); ?>
					<div class="ec_cart_error_row" id="ec_contact_password_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_length_error' ); ?>
					</div>
				</div>

				<?php if( wp_easycart_recaptcha_ready() ){ ?>
					<input type="hidden" id="ec_grecaptcha_response_register" name="ec_grecaptcha_response_register" value="" />
					<div class="ec_cart_input_row" data-sitekey="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" id="ec_account_register_recaptcha"></div>
				<?php }?>

				<div class="ec_cart_button_row">
					<div class="ec_cart_button" id="ec_address_save" onclick="return subscription_create_account( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-subscription-create-account-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_contact_information', 'cart_contact_information_create_account' )?></div>
					<div class="ec_cart_button_working" id="ec_address_save_working"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' )?></div>
				</div>

				<?php if( get_option( 'ec_option_cache_prevent' ) && wp_easycart_recaptcha_ready() ){ ?>
					<script type="text/javascript">
						if( jQuery( document.getElementById( 'ec_account_register_recaptcha' ) ).length ){
							var wpeasycart_register_recaptcha = grecaptcha.render( document.getElementById( 'ec_account_register_recaptcha' ), {
								'sitekey' : jQuery( document.getElementById( 'ec_grecaptcha_site_key' ) ).val( ),
								'callback' : wpeasycart_register_recaptcha_callback
							});
						}
					</script>
				<?php }?>
			</div>

			<div id="ec_cart_login_loader" class="wpec-busy ec_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
				<div class="wpec-busy-card" role="status" aria-live="polite">
					<span class="wpec-busy-spinner" aria-hidden="true"></span>
					<span class="wpec-busy-status"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'login_please_wait' ); ?></span>
				</div>
			</div>

			<?php /* An email that has an account: its password, then the page's own sign in ( the form posts with ec_login_selector ticked ). */ ?>
			<div id="ec_user_login_form">
				<input type="checkbox" name="ec_login_selector" id="ec_login_selector" value="1" style="display:none" />
				<input type="hidden" id="ec_cart_login_email" name="ec_cart_login_email" value="<?php echo esc_attr( $wpec_signup_email ); ?>" />
				<div class="ec_cart_error_row" id="ec_cart_login_email_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_login_email_label' ); ?>
				</div>

				<div class="ec_cart_input_row">
					<?php do_action( 'wpeasycart_pre_login_password_display' ); ?>
					<label for="ec_cart_login_password"><?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_login_password_label' ); ?>*</label>
					<input type="password" id="ec_cart_login_password" name="ec_cart_login_password" autocomplete="current-password" />
				</div>
				<div class="ec_cart_error_row" id="ec_cart_login_password_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_login_password_label' ); ?>
				</div>

				<?php if( wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
					<input type="hidden" id="ec_grecaptcha_response_login" name="ec_grecaptcha_response_login" value="" />
					<div class="ec_cart_input_row" data-sitekey="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" id="ec_account_login_recaptcha"></div>
				<?php }?>

				<div class="ec_cart_button_row ec_cart_login_actions_v2">
					<input type="hidden" name="ec_cart_subscription" value="<?php echo esc_attr( $product->model_number ); ?>" />
					<a href="<?php echo esc_attr( wpeasycart_links()->get_account_page( 'forgot_password' ) ); ?>" class="ec_account_login_link"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'account_login', 'account_login_forgot_password_link' ) ); ?></a>
					<input type="submit" value="<?php echo esc_attr( wp_easycart_language()->get_text( 'cart_login', 'cart_login_button' ) ); ?>" class="ec_cart_button" onclick="return ec_validate_cart_login();" />
				</div>

				<?php if( get_option( 'ec_option_cache_prevent' ) && wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
					<script type="text/javascript">
						if( jQuery( document.getElementById( 'ec_account_login_recaptcha' ) ).length ){
							var wpeasycart_login_recaptcha = grecaptcha.render( document.getElementById( 'ec_account_login_recaptcha' ), {
								'sitekey' : jQuery( document.getElementById( 'ec_grecaptcha_site_key' ) ).val( ),
								'callback' : wpeasycart_login_recaptcha_callback
							});
						}
					</script>
				<?php }?>

			</div>
		</div>

		<div id="ec_user_logged_in_form" style="display:none;">
			<div class="ec_cart_header ec_top">
				<?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_login_title' ); ?>
			</div>

			<?php /* 6.0.5: the signed-in card, empty until ec-store.js fills it in once the shopper makes an account here
			   ( wpeasycart_signed_in_card(); the name keeps its id ). */
			wp_easycart_signed_in_card(
				array(
					'logout_url' => $this->cart_page . $this->permalink_divider . 'ec_cart_action=logout&subscription=' . $product->model_number,
					'name_id'    => 'ec_cart_user_logged_in_name',
					'user'       => null,
				)
			); ?>
		</div>

		<?php } else { // close section for NON logged in user ?>

		<div class="ec_cart_header ec_top">
			<?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_login_title' ); ?>
		</div>

		<?php /* 6.0.5: who is signed in as a card ( wp_easycart_signed_in_card() ), as on the one-page checkout. */
		wp_easycart_signed_in_card(
			array(
				'logout_url' => $this->cart_page . $this->permalink_divider . 'ec_cart_action=logout&subscription=' . $product->model_number,
			)
		); ?>

		<?php }?>

		<div id="ec_cart_address_loader" class="wpec-busy ec_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
			<div class="wpec-busy-card" role="status" aria-live="polite">
				<span class="wpec-busy-spinner" aria-hidden="true"></span>
				<span class="wpec-busy-status"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'address_please_wait' ); ?></span>
			</div>
		</div>

		<?php
		/* 6.0.5: an account, or an email locked for a purchase that makes one, has a checkout; a shopper still at the email step sees it
		   blurred, with the billing fields drawn and a sketch of the payment card ( the class wp_easycart_subscription_signup ). */
		$wpec_sub_account = ( '' != $GLOBALS['ec_cart_data']->cart_data->user_id ) || ( class_exists( 'wp_easycart_subscription_signup' ) && '' !== wp_easycart_subscription_signup::locked_email() );
		$wpec_sub_billing = ( '' != $GLOBALS['ec_cart_data']->cart_data->billing_first_name && '' != $GLOBALS['ec_cart_data']->cart_data->billing_address_line_1 && '' != $GLOBALS['ec_cart_data']->cart_data->billing_city );
		$wpec_sub_waits   = ! $wpec_sub_account && class_exists( 'wp_easycart_subscription_signup' );
		$wpec_sub_short   = class_exists( 'wp_easycart_subscription_short' ) && wp_easycart_subscription_short::applies( $product ); /* 6.0.5: the name, the place and the payment on one screen */
		$wpec_sub_guest   = ( '' == $GLOBALS['ec_cart_data']->cart_data->user_id ) && class_exists( 'wp_easycart_subscription_signup' ); /* Change can blur it again: the note and the sketch are there for every guest */
		?>
		<?php if ( class_exists( 'wp_easycart_subscription_short' ) && method_exists( 'wp_easycart_subscription_short', 'print_manager_note' ) ) { wp_easycart_subscription_short::print_manager_note( $product ); } /* 6.0.5: why the short form is not used here, for store managers ( above the blur, which an email step may hold ) */ ?>
		<div class="ec_subscription_after_account" id="ec_subscription_after_account"<?php echo $wpec_sub_waits ? ' data-locked="1"' : ''; ?>>
			<?php if ( $wpec_sub_guest ) { ?>
			<p class="ec_subscription_preview_note" role="note"><?php echo wp_kses_post( wp_easycart_subscription_signup::text( 'subscription_email_preview', 'Enter your email above to continue.' ) ); ?></p>
			<?php } ?>
			<div class="ec_subscription_preview_body"<?php echo $wpec_sub_waits ? ' inert aria-hidden="true"' : ''; ?>>


		<div id="ec_cart_billing_locked" class="ec_cart_address_display ec_cart_address_display_billing"<?php if ( ! $wpec_sub_account || ! $wpec_sub_billing || $wpec_sub_short ) { ?> style="display:none"<?php }?>>
			<div class="ec_cart_address_display_header">
				<?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_title' ); ?>
			</div>
			<div class="ec_cart_address_display_line" id="ec_cart_billing_address_display"><?php echo esc_html( wp_easycart_address::one_line( $GLOBALS['ec_cart_data']->cart_data, 'billing', array( 'phone' => true ) ) ); /* 6.0.5: in the country's order */ ?></div>
			<div class="ec_cart_address_change"><a href="#" onclick="return ec_cart_toggle_address_edit();">Change Address</a></div>
		</div>

		<?php if( get_option( 'ec_option_collect_shipping_for_subscriptions' ) && get_option( 'ec_option_use_shipping' ) && $product->is_shippable ){ ?>
			<?php if ( $GLOBALS['ec_cart_data']->cart_data->shipping_selector != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_selector == "true" ) { ?>
			<div id="ec_cart_shipping_locked" class="ec_cart_address_display"<?php if ( ! $wpec_sub_account || ! $wpec_sub_billing ) { ?> style="display:none"<?php }?>>
				<div class="ec_cart_address_display_header">
					<?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_title' ); ?>
				</div>
				<div class="ec_cart_address_display_line" id="ec_cart_shipping_address_display"><?php echo esc_html( wp_easycart_address::one_line( $GLOBALS['ec_cart_data']->cart_data, 'shipping', array( 'phone' => true ) ) ); /* 6.0.5: in the country's order */ ?></div>
				<div class="ec_cart_address_change"><a href="#" onclick="return ec_cart_toggle_address_edit();">Change Address</a></div>
			</div>
			<?php } else { ?>
			<div id="ec_cart_shipping_locked" class="ec_cart_address_display"<?php if ( ! $wpec_sub_account || ! $wpec_sub_billing ) { ?> style="display:none"<?php }?>>
				<div class="ec_cart_address_display_header">
					<?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_title' ); ?>
				</div>
				<div class="ec_cart_address_display_line" id="ec_cart_shipping_address_display"><?php echo esc_html( wp_easycart_address::one_line( $GLOBALS['ec_cart_data']->cart_data, 'billing', array( 'phone' => true ) ) ); /* 6.0.5: in the country's order */ ?></div>
				<div class="ec_cart_address_change"><a href="#" onclick="return ec_cart_toggle_address_edit();">Change Address</a></div>
			</div>
			<?php }?>
		<?php }?>
		
		<div id="ec_cart_billing_form"<?php if ( $wpec_sub_account && $wpec_sub_billing && ! $wpec_sub_short ) { ?> style="display:none"<?php }?><?php echo $wpec_sub_short ? wp_easycart_subscription_short::form_attributes( $product ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form_attributes() escapes each value. ?>>
			<div class="ec_cart_header">
				<?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_title' ); ?>
			</div>

			<?php if ( $wpec_sub_short ) { ?>
			<?php /* 6.0.5: the short form ( wp_easycart_subscription_short ): the name, then the country, the state or province where the country
			   has a list and the postcode where it uses one; the parts it does not ask for are hidden fields holding what the session or the
			   account has. The payment is below it on the same screen ( no Save & Continue ); the totals follow the place as it is typed. */ ?>
			<div class="ec_cart_input_row">
				<div class="ec_cart_input_left_half">
					<label for="ec_cart_billing_first_name"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ) ); ?>*</label>
					<?php $this->display_billing_input( 'first_name' ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_first_name_error">
						<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) ); ?> <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ) ); ?>
					</div>
				</div>
				<div class="ec_cart_input_right_half">
					<label for="ec_cart_billing_last_name"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ) ); ?>*</label>
					<?php $this->display_billing_input( 'last_name' ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_last_name_error">
						<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) ); ?> <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ) ); ?>
					</div>
				</div>
			</div>
			<div class="ec_cart_input_row ec_subscription_short_place">
				<div class="ec_subscription_short_cell ec_subscription_short_country">
					<label for="ec_cart_billing_country"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ) ); ?>*</label>
					<?php $this->display_billing_input( 'country' ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
						<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ) ); ?> <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ) ); ?>
					</div>
				</div>
				<div class="ec_subscription_short_cell ec_subscription_short_state">
					<label for="ec_cart_billing_state"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_state' ) ); ?><span id="ec_billing_state_required">*</span></label>
					<?php $this->display_billing_input( 'state' ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_state_error">
						<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) ); ?> <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_state' ) ); ?>
					</div>
				</div>
				<div class="ec_subscription_short_cell ec_subscription_short_zip">
					<label for="ec_cart_billing_zip"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_zip' ) ); ?>*</label>
					<?php $this->display_billing_input( 'zip' ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_zip_error">
						<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) ); ?> <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_zip' ) ); ?>
					</div>
				</div>
			</div>
			<script>if ( 'function' === typeof wpeasycart_subscription_short_place ) { wpeasycart_subscription_short_place(); }</script>
			<?php if ( get_option( 'ec_option_collect_vat_registration_number' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_vat_registration_number"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_vat_registration_number' ) ); ?></label>
				<?php $this->display_vat_registration_number_input(); ?>
			</div>
			<?php }?>
			<?php wp_easycart_subscription_short::print_kept_fields(); ?>
			<?php } else { ?>

			<?php if ( get_option( 'ec_option_display_country_top' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_country"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>*</label>
				<?php $this->display_billing_input( "country" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>
				</div>
			</div>
			<?php }?>

			<div class="ec_cart_input_row">
				<div class="ec_cart_input_left_half">
					<label for="ec_cart_billing_first_name"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ); ?>*</label>
					<?php $this->display_billing_input( "first_name" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_first_name_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ); ?>
					</div>
				</div>
				<div class="ec_cart_input_right_half">
					<label for="ec_cart_billing_last_name"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ); ?>*</label>
					<?php $this->display_billing_input( "last_name" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_last_name_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ); ?>
					</div>
				</div>
			</div>

			<?php if ( get_option( 'ec_option_enable_company_name' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_company_name"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_company_name' ); ?></label>
				<?php $this->display_billing_input( "company_name" ); ?>
			</div>
			<?php }?>

			<?php if ( get_option( 'ec_option_collect_vat_registration_number' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_vat_registration_number"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_vat_registration_number' ); ?></label>
				<?php $this->display_vat_registration_number_input(); ?>
			</div>
			<?php }?>

			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_address"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_address' ); ?>*</label>
				<?php $this->display_billing_input( "address" ); ?>
			</div>
			<div class="ec_cart_error_row" id="ec_cart_billing_address_error">
				<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_address' ); ?>
			</div>

			<?php if ( get_option( 'ec_option_use_address2' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_address2"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_address2' ); ?></label>
				<?php $this->display_billing_input( "address2" ); ?>
			</div>
			<?php }?>

			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_city"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_city' ); ?>*</label>
				<?php $this->display_billing_input( "city" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_billing_city_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_city' ); ?>
				</div>
			</div>
			<div class="ec_cart_input_row">
				<div class="ec_cart_input_left_half">
					<label for="ec_cart_billing_state"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_state' ); ?><span id="ec_billing_state_required">*</span></label>
					<?php $this->display_billing_input( "state" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_state_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_state' ); ?>
					</div>
				</div>
				<div class="ec_cart_input_right_half">
					<label for="ec_cart_billing_zip"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_zip' ); ?>*</label>
					<?php $this->display_billing_input( "zip" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_billing_zip_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_zip' ); ?>
					</div>
				</div>
			</div>

			<?php if ( !get_option( 'ec_option_display_country_top' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_country"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>*</label>
				<?php $this->display_billing_input( "country" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>
				</div>
			</div>
			<?php }?>

			<?php if ( get_option( 'ec_option_collect_user_phone' ) ) { ?>
			<div class="ec_cart_input_row">
				<label for="ec_cart_billing_phone"><?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_phone' ); ?>*</label>
				<?php $this->display_billing_input( "phone" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_billing_phone_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_phone' ); ?>
				</div>
			</div>
			<?php }?>

			<?php if( get_option( 'ec_option_collect_shipping_for_subscriptions' ) && get_option( 'ec_option_use_shipping' ) && $product->is_shippable ){ ?>
			<div class="ec_cart_header">
				<input type="checkbox" name="ec_shipping_selector" id="ec_shipping_selector" value="true" onchange="ec_update_shipping_view();"<?php if ( $GLOBALS['ec_cart_data']->cart_data->shipping_selector != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_selector == "true" ) {?> checked="checked"<?php }?> /> <?php echo wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_ship_to_different' ); ?>
			</div>
			<div id="ec_shipping_form"<?php if ( $GLOBALS['ec_cart_data']->cart_data->shipping_selector != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_selector == "true" ) {?> style="display:block;"<?php }?>>
				<?php if ( get_option( 'ec_option_display_country_top' ) ) { ?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_country"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>*</label>
					<?php $this->display_shipping_input( "country" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_shipping_country_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>
					</div>
				</div>
				<?php }?>
				<div class="ec_cart_input_row">
					<div class="ec_cart_input_left_half">
						<label for="ec_cart_shipping_first_name"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_first_name' ); ?>*</label>
						<?php $this->display_shipping_input( "first_name" ); ?>
						<div class="ec_cart_error_row" id="ec_cart_shipping_first_name_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_first_name' ); ?>
						</div>
					</div>
					<div class="ec_cart_input_right_half">
						<label for="ec_cart_shipping_last_name"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_last_name' ); ?>*</label>
						<?php $this->display_shipping_input( "last_name" ); ?>
						<div class="ec_cart_error_row" id="ec_cart_shipping_last_name_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_last_name' ); ?>
						</div>
					</div>
				</div>
				<?php if ( get_option( 'ec_option_enable_company_name' ) ) { ?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_company_name"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_company_name' ); ?></label>
					<?php $this->display_shipping_input( "company_name" ); ?>
				</div>
				<?php }?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_address"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_address' ); ?>*</label>
					<?php $this->display_shipping_input( "address" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_shipping_address_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_address' ); ?>
					</div>
				</div>
				<?php if ( get_option( 'ec_option_use_address2' ) ) { ?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_address2"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_address2' ); ?></label>
					<?php $this->display_shipping_input( "address2" ); ?>
				</div>
				<?php }?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_city"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_city' ); ?>*</label>
					<?php $this->display_shipping_input( "city" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_shipping_city_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_city' ); ?>
					</div>
				</div>
				<div class="ec_cart_input_row">
					<div class="ec_cart_input_left_half">
						<label for="ec_cart_shipping_state"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_state' ); ?><span id="ec_shipping_state_required">*</span></label>
						<?php $this->display_shipping_input( "state" ); ?>
						<div class="ec_cart_error_row" id="ec_cart_shipping_state_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_state' ); ?>
						</div>
					</div>
					<div class="ec_cart_input_right_half">
						<label for="ec_cart_shipping_zip"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_zip' ); ?>*</label>
						<?php $this->display_shipping_input( "zip" ); ?>
						<div class="ec_cart_error_row" id="ec_cart_shipping_zip_error">
							<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_zip' ); ?>
						</div>
					</div>
				</div>
				<?php if ( !get_option( 'ec_option_display_country_top' ) ) { ?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_country"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>*</label>
					<?php $this->display_shipping_input( "country" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_shipping_country_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>
					</div>
				</div>
				<?php }?>
				<?php if ( get_option( 'ec_option_collect_user_phone' ) ) { ?>
				<div class="ec_cart_input_row">
					<label for="ec_cart_shipping_phone"><?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_phone' ); ?>*</label>
					<?php $this->display_shipping_input( "phone" ); ?>
					<div class="ec_cart_error_row" id="ec_cart_shipping_phone_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_shipping_information', 'cart_shipping_information_phone' ); ?>
					</div>
				</div>
				<?php }?>
			</div>

			<?php } // Close if use shipping ?>

			<?php } // Close the full address ( 6.0.5: the short form above in its place ) ?>
				
			<div class="ec_cart_button_row"<?php echo $wpec_sub_short ? ' hidden' : ''; ?>>
				<div class="ec_cart_button" id="ec_address_save" onclick="return update_subscription_totals( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-update-subscription-tax-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_login', 'cart_subscription_addresss_continue' )?></div>
				<div class="ec_cart_button_working" id="ec_address_save_working"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' )?></div>
			</div>
		</div>
		
		<?php if ( $wpec_sub_guest && ! $wpec_sub_short ) { ?>
		<?php /* A sketch of the payment card under the blur ( nothing to fill in yet; the short form draws the real one ). */ ?>
		<div class="ec_subscription_preview_payment" aria-hidden="true">
			<div class="ec_cart_header"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_title' ) ); ?></div>
			<div class="ec_subscription_preview_field"><span></span><span></span><span></span></div>
			<div class="ec_subscription_preview_button"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_submit_order_button' ) ); ?></div>
		</div>
		<?php } ?>

		<div id="ec_cart_subscription_end_form"<?php if ( ! $wpec_sub_short && ( ! $wpec_sub_account || ! $wpec_sub_billing ) ) { ?> style="display:none"<?php }?>>

			<?php if ( get_option( 'ec_option_user_order_notes' ) ) { ?>
			<div class="ec_cart_header">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_title' ); ?>
			</div>
			<div class="ec_cart_input_row">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_message' ); ?>
				<textarea name="ec_order_notes" id="ec_order_notes"><?php if ( $GLOBALS['ec_cart_data']->cart_data->order_notes != "" ) { echo esc_textarea( $GLOBALS['ec_cart_data']->cart_data->order_notes ); } ?></textarea>
			</div>
			<?php }?>

			<?php do_action( 'wpeasycart_checkout_fields', 'subscription', $this, $product ); /* 6.0.2: extensions ( e.g. an age check ); the server asks wpeasycart_subscription_checkout_errors before charging */ ?>

			<?php if( get_option( 'ec_option_collect_shipping_for_subscriptions' ) && get_option( 'ec_option_use_shipping' ) && $product->is_shippable ){ ?>
			<div id="ec_cart_subscription_shipping_methods_loader" class="wpec-busy ec_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
				<div class="wpec-busy-card" role="status" aria-live="polite">
					<span class="wpec-busy-spinner" aria-hidden="true"></span>
					<span class="wpec-busy-status"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'shipping_methods_please_wait' ); ?></span>
				</div>
			</div>
			<div class="ec_cart_header">
				<?php echo wp_easycart_language( )->get_text( 'cart_shipping_method', 'cart_shipping_method_title' ); ?>
			</div>
			<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_shipping_method', 'cart_shipping_method_please_select_one' ); ?>
			</div>
			<div class="ec_cart_input_row" id="ec_cart_subscription_shipping_methods">
				<?php $this->ec_cart_display_shipping_methods( wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ), wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ), "RADIO" ); ?>
			</div>
			<?php } ?>

			<div class="ec_cart_header">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_payment_method' ); ?>
			</div>

			<?php if ( ( get_option( 'ec_option_payment_process_method' ) == 'stripe' && get_option( 'ec_option_stripe_public_api_key' ) != "" ) || ( get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' ) ) { ?>
				<?php if ( class_exists( 'wp_easycart_stripe_mode' ) ) { wp_easycart_stripe_mode::print_notice(); } /* 6.0.4: Stripe test mode for this customer's account, or for the whole store */ ?>
				<div class="form-row" style="margin-top:12px;float:left;width:100%;">
					<div id="ec_stripe_card_row">
					  <!-- a Stripe Element will be inserted here. -->
					</div>

					<!-- Used to display form errors -->
					<div id="ec_card_errors" role="alert" style="color:rgb(181, 41, 41); float:left; width:100%; margin-top:5px; text-align:center; background:rgb(241, 241, 241);"></div>
				</div>

				<?php /* 6.0.3: the payment card's look ( .wpec-busy ); the position stays inline for store copies of ec-store.css from before it. */ ?>
				<div id="stripe-success-cover" class="wpec-busy ec_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
					<div class="wpec-busy-card" role="status" aria-live="polite">
						<span class="wpec-busy-spinner" aria-hidden="true"></span>
						<span class="wpec-busy-status"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_please_wait' ); ?></span>
					</div>
				</div>
				<script><?php
					if ( get_option( 'ec_option_payment_process_method' ) == 'stripe' ) {
						$pkey = get_option( 'ec_option_stripe_public_api_key' );
					} else if ( get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' && get_option( 'ec_option_stripe_connect_use_sandbox' ) ) {
						$pkey = get_option( 'ec_option_stripe_connect_sandbox_publishable_key' );
					} else {
						$pkey = get_option( 'ec_option_stripe_connect_production_publishable_key' );
					}
					$pkey = apply_filters( 'wp_easycart_stripe_connect_publishable_key', $pkey );
					?>
					jQuery( document.getElementById( 'stripe-success-cover' ) ).appendTo( document.body );
					<?php
					if ( class_exists( 'wp_easycart_stripe_unavailable' ) ) {
						echo wp_easycart_stripe_unavailable::js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script with wp_json_encode() settings.
					}
					?>
					<?php
					/* 6.0.3: Stripe's Payment Element, as in the regular checkout ( the store's theme, layout and language ); the card it
					   makes is saved for the subscription. A store whose Stripe class is too old keeps the card field below. */
					$wpec_sub_pe = method_exists( $this, 'subscription_payment_element_ready' ) && $this->subscription_payment_element_ready();
					if ( $wpec_sub_pe ) {
						$this->print_stripe_locale_mapper();
					}
					?>
					try {
						var stripe = Stripe( '<?php echo esc_attr( $pkey ); ?>' );
						<?php if ( $wpec_sub_pe ) { ?>
						var elements = stripe.elements( {
							mode: 'setup',
							currency: '<?php echo esc_attr( strtolower( ( '' !== (string) get_option( 'ec_option_stripe_currency' ) ) ? (string) get_option( 'ec_option_stripe_currency' ) : 'usd' ) ); ?>',
							paymentMethodCreation: 'manual',
							paymentMethodTypes: [ 'card' ],
							appearance: {
								theme: '<?php echo esc_attr( get_option( 'ec_option_stripe_payment_theme' ) ); ?>',
							},
							locale: <?php echo $this->get_stripe_element_locale_js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JS expression built from escaped values. ?>
						} );
						var card = elements.create( 'payment', {
							<?php if ( 'accordion' == get_option( 'ec_option_stripe_payment_layout' ) ) { ?>layout: {
								type: 'accordion',
								defaultCollapsed: false,
								radios: false,
								spacedAccordionItems: false
							},<?php } else { ?>layout: {
								type: 'tabs',
								defaultCollapsed: false
							},<?php } ?>
							wallets: {
								applePay: 'never',
								googlePay: 'never'
							},
							fields: {
								billingDetails: {
									name: 'never',
									address: 'never'
								}
							}
						} );
						<?php } else { ?>
						var elements = stripe.elements();
						var style = {
							base: {
								color: '#32325d',
								fontFamily: '"Helvetica Neue", Helvetica, sans-serif',
								fontSmoothing: 'antialiased',
								fontSize: '16px',
								'::placeholder': {
								  color: '#aab7c4'
								}
							},
							invalid: {
								color: '#fa755a',
								iconColor: '#fa755a'
							}
						};
						var card = elements.create( 'card', {style: style, hidePostalCode: true} );
						<?php } ?>
						card.mount( '#ec_stripe_card_row' );
						card.addEventListener( 'change', function( event ) {
							var displayError = document.getElementById( 'ec_card_errors' );
							if ( event.error ) {
								displayError.textContent = event.error.message;
							} else {
								displayError.textContent = '';
							}<?php do_action( 'wp_easycart_stripe_subscription_onchange', $product ); ?>
						} );
						var form = document.getElementById( 'ec_submit_order_form' );
						form.addEventListener( 'submit', function( event ) {
							if ( jQuery( document.getElementById( 'ec_user_login_form' ) ).is( ':visible' ) ) {
								jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).show();
								jQuery( document.getElementById( 'ec_cart_login_loader' ) ).show();
							} else {
								var payment_method = "credit_card";
								event.preventDefault();
								jQuery( document.getElementById( 'ec_cart_submit_order' ) ).hide();
								jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).show();
								jQuery( document.getElementById( 'stripe-success-cover' ) ).show();
								if ( window.wpeasycart_checkout_busy ) { /* 6.0.3: the checkout's busy card ( ec-checkout-busy.js ) in place of the old cover; it ends when an error shows Submit again */
									window.wpeasycart_checkout_busy.lock( 'payment' );
								}
								jQuery( document.getElementById( 'ec_stripe_dynamic_error' ) ).hide();
								jQuery( document.getElementById( 'ec_card_errors' ) ).hide();
								var first_name = jQuery( document.getElementById( 'ec_cart_billing_first_name' ) ).val();
								var last_name = jQuery( document.getElementById( 'ec_cart_billing_last_name' ) ).val();
								var name = first_name + ' ' + last_name;
								var company_name = '';
								if ( jQuery( document.getElementById( 'ec_cart_billing_company_name' ) ).length ) {
									company_name = jQuery( document.getElementById( 'ec_cart_billing_company_name' ) ).val();
								}
								var vat_registration_number = '';
								if ( jQuery( document.getElementById( 'ec_cart_shipping_vat_registration_number' ) ).length ) {
									vat_registration_number = jQuery( document.getElementById( 'ec_cart_shipping_vat_registration_number' ) ).val();
								}
								var address1 = jQuery( document.getElementById( 'ec_cart_billing_address' ) ).val();
								var address2 = '';
								if ( jQuery( document.getElementById( 'ec_cart_billing_address2' ) ).length ) {
									address2 = jQuery( document.getElementById( 'ec_cart_billing_address2' ) ).val();
								}
								var city = jQuery( document.getElementById( 'ec_cart_billing_city' ) ).val();
								var state = jQuery( document.getElementById( 'ec_cart_billing_state' ) ).val();
								if ( jQuery( document.getElementById( 'ec_cart_billing_state_' + jQuery( document.getElementById( 'ec_cart_billing_country' ) ).val() ) ).length ) {
									state = jQuery( document.getElementById( 'ec_cart_billing_state_' + jQuery( document.getElementById( 'ec_cart_billing_country' ) ).val() ) ).val();
								}
								var zip = jQuery( document.getElementById( 'ec_cart_billing_zip' ) ).val();
								var country = jQuery( document.getElementById( 'ec_cart_billing_country' ) ).val();
								var email = '<?php echo ( $GLOBALS['ec_user']->user_id ) ? esc_attr( $GLOBALS['ec_user']->email ) : ''; ?>';
								if ( jQuery( document.getElementById( 'ec_contact_email' ) ).length ) {
									email = jQuery( document.getElementById( 'ec_contact_email' ) ).val();
								}
								var phone = '';
								if ( jQuery( document.getElementById( 'ec_cart_billing_phone' ) ).length ) {
									phone = jQuery( document.getElementById( 'ec_cart_billing_phone' ) ).val();
								}
								var shipping_first_name = '';
								var shipping_last_name = '';
								var shipping_name = shipping_first_name + ' ' + shipping_last_name;
								var shipping_company_name = '';
								var shipping_address1 = '';
								var shipping_address2 = '';
								var shipping_city = '';
								var shipping_state = '';
								var shipping_zip = '';
								var shipping_country = '';
								var shipping_phone = '';
								if ( jQuery( document.getElementById( 'ec_shipping_selector' ) ).length && jQuery( document.getElementById( 'ec_shipping_selector' ) ).is( ':checked' ) ) {
									if ( jQuery( document.getElementById( 'ec_cart_shipping_first_name' ) ).length ) {
										shipping_first_name = jQuery( document.getElementById( 'ec_cart_shipping_first_name' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_last_name' ) ).length ) {
										shipping_last_name = jQuery( document.getElementById( 'ec_cart_shipping_last_name' ) ).val();
									}
									shipping_name = shipping_first_name + ' ' + shipping_last_name;
									if ( jQuery( document.getElementById( 'ec_cart_shipping_company_name' ) ).length ) {
										shipping_company_name = jQuery( document.getElementById( 'ec_cart_shipping_company_name' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_address' ) ).length ) {
										shipping_address1 = jQuery( document.getElementById( 'ec_cart_shipping_address' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_address2' ) ).length ) {
										shipping_address2 = jQuery( document.getElementById( 'ec_cart_shipping_address2' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_city' ) ).length ) {
										shipping_city = jQuery( document.getElementById( 'ec_cart_shipping_city' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_state' ) ).length ) {
										jQuery( document.getElementById( 'ec_cart_shipping_state' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_state_' + jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).val() ) ).length ) {
										shipping_state = jQuery( document.getElementById( 'ec_cart_shipping_state_' + jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).val() ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_zip' ) ).length ) {
										shipping_zip = jQuery( document.getElementById( 'ec_cart_shipping_zip' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).length ) {
										shipping_country = jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).val();
									}
									if ( jQuery( document.getElementById( 'ec_cart_shipping_phone' ) ).length ) {
										shipping_phone = jQuery( document.getElementById( 'ec_cart_shipping_phone' ) ).val();
									}
								} else {
									shipping_first_name = first_name;
									shipping_last_name = last_name;
									shipping_name = shipping_first_name + ' ' + shipping_last_name;
									shipping_company_name = company_name;
									shipping_address1 = address1;
									shipping_address2 = address2;
									shipping_city = city;
									shipping_state = state;
									shipping_zip = zip;
									shipping_country = country;
									shipping_phone = phone;
								}
								var additionalData = {
									name: name,
									address_line1: address1,
									address_city: city,
									address_state: state,
									address_zip: zip
								};
								var coupon_code = '';
								if ( jQuery( document.getElementById( 'ec_coupon_code' ) ).length ) {
									coupon_code = jQuery( document.getElementById( 'ec_coupon_code' ) ).val();
								}
								var model_number = jQuery( document.getElementById( 'ec_cart_model_number' ) ).val();
								var order_notes = '';
								if ( jQuery( document.getElementById( 'ec_order_notes' ) ).length ) {
									order_notes = jQuery( document.getElementById( 'ec_order_notes' ) ).val();
								}
								var is_subscriber = '';
								if ( jQuery( document.getElementById( 'ec_cart_is_subscriber' ) ).length ) {
									is_subscriber = 0;
									if ( jQuery( document.getElementById( 'ec_cart_is_subscriber' ) ).is( ':checked' ) ) {
										is_subscriber = 1;
									}
								}
								var ec_terms_agree = 0;
								if ( jQuery( document.getElementById( 'ec_terms_agree' ) ).length && jQuery( document.getElementById( 'ec_terms_agree' ) ).is( ':checked' ) ) {
									ec_terms_agree = 1;
								}
								var ec_cart_is_subscriber = 0;
								if ( jQuery( document.getElementById( 'ec_cart_is_subscriber' ) ).length && jQuery( document.getElementById( 'ec_cart_is_subscriber' ) ).is( ':checked' ) ) {
									ec_cart_is_subscriber = 1;
								}
								<?php if ( $wpec_sub_pe ) { ?>
								/* The Payment Element makes a payment method with the billing details on this page; it carries the card's
								   brand, last 4 and expiry the order records, as a token did. */
								var wpec_billing = {
									name: name,
									address: {
										line1: address1 || '',
										line2: address2 || '',
										city: city || '',
										state: state || '',
										postal_code: zip || '',
										country: country || ''
									}
								};
								if ( email ) {
									wpec_billing.email = email;
								}
								if ( phone ) {
									wpec_billing.phone = phone;
								}
								var wpec_card_made = elements.submit().then( function( submitted ) {
									if ( submitted.error ) {
										return { error: submitted.error };
									}
									return stripe.createPaymentMethod( { elements: elements, params: { billing_details: wpec_billing } } ).then( function( made ) {
										if ( made.error ) {
											return { error: made.error };
										}
										var pm_card = made.paymentMethod.card || {};
										return { token: { id: made.paymentMethod.id, card: { name: name, last4: pm_card.last4 || '', exp_month: pm_card.exp_month || '', exp_year: pm_card.exp_year || '', brand: pm_card.brand || '' } } };
									} );
								} );
								<?php } else { ?>
								var wpec_card_made = stripe.createToken( card, additionalData );
								<?php } ?>
								wpec_card_made.then( function( result ) {
									if ( result.error ) {
										var errorElement = document.getElementById( 'ec_card_errors' );
										errorElement.textContent = result.error.message;
										jQuery( document.getElementById( 'ec_submit_order_error' ) ).show();
										jQuery( document.getElementById( 'ec_cart_submit_order' ) ).show();
										jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).hide();
										jQuery( document.getElementById( 'stripe-success-cover' ) ).hide();
									} else {
										var token = result.token;
										var ec_quantity = 1;
										if ( jQuery( document.getElementById( 'ec_quantity_<?php echo esc_attr( $product->product_id ); ?>' ) ).length ) {
											ec_quantity = Number( jQuery( document.getElementById( 'ec_quantity_<?php echo esc_attr( $product->product_id ); ?>' ) ).val() );
										}
										var billing_details = {
											first_name: first_name,
											last_name: last_name,
											company_name: company_name,
											address: {
												city: city,
												country: country,
												line1: address1,
												line2: address2,
												postal_code: zip,
												state: state
											},
											email: email,
											name: name,
											phone: phone
										};
										var shipping_details = {
											first_name: shipping_first_name,
											last_name: shipping_last_name,
											company_name: shipping_company_name,
											address: {
												city: shipping_city,
												country: shipping_country,
												line1: shipping_address1,
												line2: shipping_address2,
												postal_code: shipping_zip,
												state: shipping_state
											},
											email: email,
											name: shipping_name,
											phone: shipping_phone
										};
										var data = {
											action: 'ec_ajax_get_stripe_create_subscription',
											language: wpeasycart_ajax_object.current_language,
											billing_details: billing_details,
											shipping_details: shipping_details,
											coupon_code: coupon_code,
											model_number: model_number,
											order_notes: order_notes,
											ec_quantity: ec_quantity,
											vat_registration_number: vat_registration_number,
											is_subscriber: is_subscriber,
											stripeToken: token.id,
											wpec_renewal_consent_shown: document.getElementById( 'ec_renewal_consent' ) ? 1 : 0, /* 6.0.7: the separate yes to the renewals ( D23 ) */
											wpec_renewal_consent: ( document.getElementById( 'ec_renewal_consent' ) && document.getElementById( 'ec_renewal_consent' ).checked ) ? 1 : 0,
											wpec_renewal_consent_text: jQuery( document.getElementById( 'ec_renewal_consent_words' ) ).val() || '',
											wpec_signup_later: ( 'later' === jQuery( document.getElementById( 'ec_subscription_account' ) ).attr( 'data-state' ) ) ? 1 : 0, /* 6.0.5: the purchase makes the account */
											nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-get-stripe-create-subscription-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>'
										};
										var card_info = {
											'name': result.token.card.name,
											'last4': result.token.card.last4,
											'exp_month': result.token.card.exp_month,
											'exp_year': result.token.card.exp_year,
											'cvv': '',
											'brand': result.token.card.brand
										}
										jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function( result ) {
											subscription_result = JSON.parse( result );
											if ( !result || subscription_result.error ) {
												jQuery( document.getElementById( 'ec_cart_submit_order' ) ).show();
												jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).hide();
												jQuery( document.getElementById( 'stripe-success-cover' ) ).fadeOut();
												jQuery( document.getElementById( 'ec_stripe_dynamic_error' ) ).fadeIn().find( 'div' ).html( subscription_result.error.message );
												jQuery( document.getElementById( 'ec_card_errors' ) ).fadeIn().html( subscription_result.error.message );
											} else {
												if ( subscription_result.status == 'open' ) {
													<?php if ( $wpec_sub_pe ) { ?>
													stripe.confirmCardPayment( subscription_result.clientSecret, { payment_method: token.id } ).then( function( result ) {
													<?php } else { ?>
													stripe.handleCardPayment( subscription_result.clientSecret, card, {
														payment_method_data: {
															billing_details: {
																address: {
																	city: city,
																	country: country,
																	line1: address1,
																	line2: address2,
																	postal_code: zip,
																	state: state
																},
																email: email,
																name: name
															}
														}
													} ).then( function( result ) {
													<?php } ?>
														if ( result.error ) {
															jQuery( document.getElementById( 'ec_cart_submit_order' ) ).show();
															jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).hide();
															jQuery( document.getElementById( 'stripe-success-cover' ) ).fadeOut();
															jQuery( document.getElementById( 'ec_stripe_dynamic_error' ) ).fadeIn().find( 'div' ).html( result.error.message );
															jQuery( document.getElementById( 'ec_card_errors' ) ).fadeIn().html( result.error.message );
														} else {
															if ( window.wpeasycart_checkout_busy ) {
																window.wpeasycart_checkout_busy.status( 'finishing' );
															}
															var data = {
																action: 'ec_ajax_get_stripe_complete_payment_subscription',
																subscription_id: subscription_result.subscription_id,
																stripe_charge_id: subscription_result.stripe_charge_id,
																paymentintent_id: subscription_result.paymentintent_id,
																billing_details: billing_details,
																vat_registration_number: vat_registration_number,
																model_number: model_number,
																coupon_code: coupon_code,
																card: card_info,
																order_notes: order_notes,
																ec_quantity: ec_quantity,
																is_subscriber: is_subscriber,
																ec_terms_agree: ec_terms_agree,
																ec_cart_is_subscriber: ec_cart_is_subscriber,
																language: wpeasycart_ajax_object.current_language,
																nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-get-stripe-complete-payment-subscription-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>'
															};
															jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function( result ) {
																wpeasycart_checkout_goto( result );
															} } );
														}
													} );
												} else if ( subscription_result.status == 'error' ) {
													jQuery( document.getElementById( 'ec_cart_submit_order' ) ).show();
													jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).hide();
													jQuery( document.getElementById( 'stripe-success-cover' ) ).fadeOut();
													jQuery( document.getElementById( 'ec_stripe_dynamic_error' ) ).fadeIn().find( 'div' ).html( result.error.message );
													jQuery( document.getElementById( 'ec_card_errors' ) ).fadeIn().html( result.error.message );
												} else {
													if ( window.wpeasycart_checkout_busy ) {
														window.wpeasycart_checkout_busy.status( 'finishing' );
													}
													var data = {
														action: 'ec_ajax_get_stripe_complete_payment_subscription',
														subscription_id: subscription_result.subscription_id,
														stripe_charge_id: subscription_result.stripe_charge_id,
														paymentintent_id: subscription_result.paymentintent_id,
														billing_details: billing_details,
														model_number: model_number,
														coupon_code: coupon_code,
														card: card_info,
														order_notes: order_notes,
														ec_quantity: ec_quantity,
														ec_terms_agree: ec_terms_agree,
														ec_cart_is_subscriber: ec_cart_is_subscriber,
														language: wpeasycart_ajax_object.current_language,
														nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-get-stripe-complete-payment-subscription-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>'
													};
													jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function( result ) {
														wpeasycart_checkout_goto( result );
													} } );	
												}
											}
										} } );
									}
								} );
							}
						} );
					}catch( err ) {
						<?php echo class_exists( 'wp_easycart_stripe_unavailable' ) ? wp_easycart_stripe_unavailable::call( 'err', '#ec_stripe_card_row', 'null' ) : 'console.error( err );'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script. ?>
					}
				</script>

			<?php } else if ( $this->use_payment_gateway() ) { // Close if Stripe New Form and maybe use old Stripe ?>

			<div class="ec_cart_input_row" style="margin-top:-10px;">
				<img src="<?php echo esc_attr( $this->get_payment_image_source( "visa.png" ) ); ?>" alt="Visa" class="ec_card_active" id="ec_card_visa" />
				<img src="<?php echo esc_attr( $this->get_payment_image_source( "visa_inactive.png" ) ); ?>" alt="Visa" class="ec_card_inactive" id="ec_card_visa_inactive" />

				<img src="<?php echo esc_attr( $this->get_payment_image_source( "discover.png" ) ); ?>" alt="Discover" class="ec_card_active" id="ec_card_discover" />
				<img src="<?php echo esc_attr( $this->get_payment_image_source( "discover_inactive.png" ) ); ?>" alt="Discover" class="ec_card_inactive" id="ec_card_discover_inactive" />

				<img src="<?php echo esc_attr( $this->get_payment_image_source( "mastercard.png") ); ?>" alt="Mastercard" class="ec_card_active" id="ec_card_mastercard" />
				<img src="<?php echo esc_attr( $this->get_payment_image_source( "mastercard_inactive.png") ); ?>" alt="Mastercard" class="ec_card_inactive" id="ec_card_mastercard_inactive" />

				<img src="<?php echo esc_attr( $this->get_payment_image_source( "american_express.png") ); ?>" alt="AMEX" class="ec_card_active" id="ec_card_amex" />
				<img src="<?php echo esc_attr( $this->get_payment_image_source( "american_express_inactive.png") ); ?>" alt="AMEX" class="ec_card_inactive" id="ec_card_amex_inactive" />
			</div>

			<?php if ( get_option( 'ec_option_show_card_holder_name' ) ) { ?>
			<div class="ec_cart_input_row">
				<input name="ec_card_holder_name" id="ec_card_holder_name" type="text" class="input-lg form-control" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_card_holder_name' )?>">
				<div class="ec_cart_error_row" id="ec_card_holder_name_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_card_holder_name' )?>
				</div>
			</div>
			<?php } else { ?>
			<?php $this->ec_cart_display_card_holder_name_hidden_input(); ?>
			<?php } ?>
			<div class="ec_cart_input_row">
				<input name="ec_card_number" id="ec_card_number" type="tel" class="input-lg form-control cc-number" autocomplete="cc-number" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_card_number' )?>">
				<div class="ec_cart_error_row" id="ec_card_number_error">
					<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_card_number' )?>
				</div>
			</div>
			<div class="ec_cart_input_row">
				<div class="ec_cart_input_left_half">
					<input name="ec_cc_expiration" id="ec_cc_expiration" type="tel" class="input-lg form-control cc-exp" autocomplete="cc-exp" placeholder="MM / YYYY">
					<div class="ec_cart_error_row" id="ec_expiration_date_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_expiration_date' )?>
					</div>
				</div>
				<div class="ec_cart_input_right_half">
					<input name="ec_security_code" id="ec_security_code" type="tel" class="input-lg form-control cc-cvc" autocomplete="off" placeholder="CVV">
					<div class="ec_cart_error_row" id="ec_security_code_error">
						<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_security_code' )?>
					</div>
				</div>
			</div>
			<?php } else { //use paypal ?>

			<div class="ec_cart_input_row">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_third_party_first' )?> <?php $this->ec_cart_display_current_third_party_name(); ?> <?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_third_party_second' )?>
			</div>

			<?php } ?>

			<div class="ec_cart_header">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_submit_order_button' )?>
			</div>

			<div class="ec_cart_error" id="ec_stripe_dynamic_error" style="display:none;">
				<div>
					<?php echo wp_easycart_language()->get_text( "ec_errors", "payment_failed" ); ?>
				</div>
			</div>

			<div class="ec_cart_error_row" id="ec_terms_error">
				<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_payment_accept_terms' )?> 
			</div>
			<div class="ec_cart_input_row">
				<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_checkout_text' )?>
			</div>

			<?php if ( get_option( 'ec_option_show_subscriber_feature' ) ) { ?>
			<div class="ec_cart_input_row ec_agreement_section">
				<label class="ec_subscription_choice ec_cart_check_label ec_agree_box" for="ec_cart_is_subscriber"><input type="checkbox" name="ec_cart_is_subscriber" id="ec_cart_is_subscriber" value="1" /> <span class="ec_cart_check_text"><?php echo wp_easycart_language()->get_text( 'account_register', 'account_register_subscribe' )?></span></label>
			</div>
			<?php }?>

			<?php if ( get_option( 'ec_option_require_terms_agreement' ) ) { ?>
			<div class="ec_cart_input_row ec_agreement_section">
				<label class="ec_subscription_choice ec_cart_check_label ec_agree_box" for="ec_terms_agree"><input type="checkbox" name="ec_terms_agree" id="ec_terms_agree" value="1" /> <span class="ec_cart_check_text"><?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_review_agree' )?></span></label>
			</div>
			<?php } else { ?>
				<input type="hidden" name="ec_terms_agree" id="ec_terms_agree" value="2"  />
			<?php }?>
			<?php if ( class_exists( 'wp_easycart_renewal_consent' ) ) { wp_easycart_renewal_consent::print_box( $product, isset( $wpec_sub_plan ) ? $wpec_sub_plan : array( 'quantity' => $subscription_quantity ) ); } /* 6.0.7: a separate yes to the renewals ( D23 ) */ ?>


			<div class="ec_cart_error_row" id="ec_submit_order_error">
				<?php echo wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_payment_correct_errors' )?> 
			</div>

			<div class="ec_cart_button_row">
				<input type="hidden" name="ec_quantity" value="<?php echo esc_attr( $subscription_quantity ); ?>" />
				<input type="submit" value="<?php echo wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_information_submit_order_button' )?>" class="ec_cart_button" id="ec_cart_submit_order" onclick="<?php $ec_subscription_js_function = apply_filters( 'wpeasycart_subscription_js_function', 'return ec_validate_submit_subscription();' ); echo esc_attr( $ec_subscription_js_function ); ?>" />
				<input type="submit" value="<?php echo esc_attr( strtoupper( wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ) ) ); ?>" class="ec_cart_button_working" id="ec_cart_submit_order_working" onclick="return false;" />
			</div>

		</div>

			</div>
		</div>

		<?php $this->display_subscription_form_end(); ?>

	</div>

	<div class="ec_cart_right" id="ec_cart_payment_hide_column">

		<div class="ec_cart_header ec_top" style="color:#999 !important; margin-bottom:0px;">
			<?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_label' )?>
		</div>

		<div class="ec_cart_price_row ec_cart_price_row_subscription_title">
			<div class="ec_cart_price_row_label"><?php echo wp_easycart_escape_html( class_exists( 'wp_easycart_subscription_choices' ) ? wp_easycart_subscription_choices::title( $product ) : $product->title ); ?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_subtotal"><?php echo esc_attr( $product->get_price_formatted( $subscription_quantity, $product->price ) ); ?></div>
		</div>
		<?php /* 6.0.5: the plan's choices under the item: wp_easycart_subscription_choices. */ ?>
		<?php do_action( 'wpeasycart_subscription_summary_choices', $product, 'desktop' ); ?>

		<?php if ( $this->subscription_option1 != 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option1">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $this->subscription_option1_label ); ?></div>
			<div class="ec_cart_price_row_total"><?php echo esc_attr( $this->subscription_option1_name ); ?></div>
		</div>
		<?php if ( $subscription_option1->optionitem_price > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option1">
			<div class="ec_cart_price_row_label"></div>
			<div class="ec_cart_price_row_total" id="ec_cart_option1_total"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option1->optionitem_price, $subscription_quantity ) ); ?></div>
		</div>
		<?php }?>
		<?php }?>

		<?php if ( $this->subscription_option2 != 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option2">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $this->subscription_option2_label ); ?></div>
			<div class="ec_cart_price_row_total"><?php echo esc_attr( $this->subscription_option2_name ); ?></div>
		</div>
		<?php if ( $subscription_option2->optionitem_price > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option2">
			<div class="ec_cart_price_row_label"></div>
			<div class="ec_cart_price_row_total" id="ec_cart_option2_total"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option2->optionitem_price, $subscription_quantity ) ); ?></div>
		</div>
		<?php }?>
		<?php }?>

		<?php if ( $this->subscription_option3 != 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option3">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $this->subscription_option3_label ); ?></div>
			<div class="ec_cart_price_row_total"><?php echo esc_attr( $this->subscription_option3_name ); ?></div>
		</div>
		<?php if ( $subscription_option3->optionitem_price > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option3">
			<div class="ec_cart_price_row_label"></div>
			<div class="ec_cart_price_row_total" id="ec_cart_option3_total"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option3->optionitem_price, $subscription_quantity ) ); ?></div>
		</div>
		<?php }?>
		<?php }?>

		<?php if ( $this->subscription_option4 != 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option4">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $this->subscription_option4_label ); ?></div>
			<div class="ec_cart_price_row_total"><?php echo esc_attr( $this->subscription_option4_name ); ?></div>
		</div>
		<?php if ( $subscription_option4->optionitem_price > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option4">
			<div class="ec_cart_price_row_label"></div>
			<div class="ec_cart_price_row_total" id="ec_cart_option4_total"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option4->optionitem_price, $subscription_quantity ) ); ?></div>
		</div>
		<?php }?>
		<?php }?>

		<?php if ( $this->subscription_option5 != 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( $this->subscription_option5_label ); ?></div>
			<div class="ec_cart_price_row_total"><?php echo esc_attr( $this->subscription_option5_name ); ?> </div>   
		</div>
		<?php if ( $subscription_option5->optionitem_price > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
			<div class="ec_cart_price_row_label"></div>
			<div class="ec_cart_price_row_total" id="ec_cart_option5_total"><?php echo esc_attr( $product->get_option_price_formatted( $subscription_option5->optionitem_price, $subscription_quantity ) ); ?></div>
		</div>
		<?php }?>
		<?php }?>

		<?php 
		if ( $subscription_advanced_options_display ) {
			foreach( $subscription_advanced_options_display as $option ) { ?>
			<div class="ec_cart_price_row ec_cart_price_row_subscription_adv_option">
				<div class="ec_cart_price_row_label"><?php echo esc_attr( $option['option_label'] ); ?></div>
				<div class="ec_cart_price_row_total"><?php
				if ( 'dimensions1' === $option['option_type'] || 'dimensions2' === $option['option_type'] ) {
					/* 6.0.5: a size is kept as JSON ( 24" x 36" is ["24","36"] ): written as the cart writes it. */
					if ( class_exists( 'wp_easycart_size_option' ) ) {
						echo esc_attr( wp_easycart_size_option::text( $option['optionitem_value'] ) );
					} else {
						$wpeasycart_size_values = is_array( $option['optionitem_value'] ) ? $option['optionitem_value'] : json_decode( (string) $option['optionitem_value'], true );
						$wpeasycart_size_values = is_array( $wpeasycart_size_values ) ? array_values( $wpeasycart_size_values ) : array();
						$wpeasycart_size_mark   = get_option( 'ec_option_enable_metric_unit_display' ) ? '' : '"';
						if ( 2 === count( $wpeasycart_size_values ) ) {
							echo esc_attr( $wpeasycart_size_values[0] . $wpeasycart_size_mark . ' x ' . $wpeasycart_size_values[1] . $wpeasycart_size_mark );
						} elseif ( 4 === count( $wpeasycart_size_values ) ) {
							echo esc_attr( $wpeasycart_size_values[0] . ' ' . $wpeasycart_size_values[1] . $wpeasycart_size_mark . ' x ' . $wpeasycart_size_values[2] . ' ' . $wpeasycart_size_values[3] . $wpeasycart_size_mark );
						}
					}
				} else {
					echo esc_attr( $option['optionitem_value'] ); 
				} 
				?></div>   
			</div>
				<?php 
				$optionitem = $GLOBALS['ec_options']->get_optionitem( $option['optionitem_id'] );
				$optionitem_price = 0;
				if ( $optionitem->optionitem_enable_custom_price_label && ( $optionitem->optionitem_price != 0 || ( isset( $optionitem->optionitem_price ) && $optionitem->optionitem_price != 0 ) || ( isset( $optionitem->optionitem_price_onetime ) && $optionitem->optionitem_price_onetime != 0 ) ) ) { ?>
					<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
						<div class="ec_cart_price_row_label"></div>
						<div class="ec_cart_price_row_total"><?php echo esc_attr( wp_easycart_language( )->convert_text( $optionitem->optionitem_custom_price_label ) ); ?></div>
					</div>
				<?php } else if ( $optionitem && $optionitem->optionitem_price > 0 ) {
					if ( 'number' == $option['option_type'] ) {
						$optionitem_price = ( $optionitem->optionitem_price * (int) $option['optionitem_value'] );
					} else {
						$optionitem_price = $optionitem->optionitem_price;
					}
					if ( $optionitem_price > 0 ) { ?>
					<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
						<div class="ec_cart_price_row_label"></div>
						<div class="ec_cart_price_row_total"><?php echo esc_attr( $product->get_option_price_formatted( $optionitem_price, $subscription_quantity ) ); ?></div>
					</div>
					<?php }
				} else if ( $optionitem && $optionitem->optionitem_price_onetime > 0 ) {
					if ( 'number' == $option['option_type'] ) {
						$optionitem_price = ( $optionitem->optionitem_price_onetime * (int) $option['optionitem_value'] );
					} else {
						$optionitem_price = $optionitem->optionitem_price_onetime;
					}
					if ( $optionitem_price > 0 ) { ?>
					<div class="ec_cart_price_row ec_cart_price_row_subscription_option5">
						<div class="ec_cart_price_row_label"></div>
						<div class="ec_cart_price_row_total"><?php echo esc_attr( $product->get_option_price_formatted( $optionitem_price, 1 ) ); ?></div>
					</div>
					<?php }
				}
			}
		}?>

		<div class="ec_cart_price_row ec_cart_price_row_discount_total<?php if ( $discount_amount == 0 ) { ?> ec_no_discount<?php } else { ?> ec_has_discount<?php }?>">
			<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_discounts' )?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_discount"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( (-1)*$discount_amount ) ); ?></div>
		</div>

		<?php if ( $product->is_taxable ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_tax_total"<?php if ( $tax_total <= 0 ) { ?> style="display:none;"<?php }?> id="ec_cart_tax_row">
			<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_tax' )?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_tax"><?php echo esc_attr( $product->get_option_price_formatted( $tax_total, 1 ) ); ?></div>
		</div>
		<?php }?>

		<?php if ( $product->vat_rate > 0 ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_vat_total"<?php if ( $vat_total <= 0 ) { ?> style="display:none;"<?php }?> id="ec_cart_vat_row">
			<div class="ec_cart_price_row_label"><?php echo wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_vat' ); ?> <span id="ec_cart_vat_rate"<?php echo ( $vat_total <= 0 ) ? ' style="display:none;"' : ''; ?>><?php echo esc_attr( $this->get_vat_rate_formatted( $vat_rate ) ); ?></span></div>
			<div class="ec_cart_price_row_total" id="ec_cart_vat"><?php echo esc_attr( $product->get_option_price_formatted( $vat_total, 1 ) ); ?></div>
		</div>
		<?php }?>

		<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_gst_total" id="ec_cart_gst_row"<?php if ( $gst_total <= 0 ) { ?> style="display:none"<?php }?>>
			<div class="ec_cart_price_row_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'gst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?> (<span id="ec_cart_gst_rate"><?php echo esc_attr( $gst_rate ); ?></span>%)</div>
			<div class="ec_cart_price_row_total" id="ec_cart_gst"><?php echo esc_attr( $product->get_option_price_formatted( $gst_total, 1 ) ); ?></div>
		</div>
		<?php }?>
		<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_pst_total" id="ec_cart_pst_row"<?php if ( $pst_total <= 0 ) { ?> style="display:none"<?php }?>>
			<div class="ec_cart_price_row_label"><span id="ec_cart_pst_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'pst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?></span> (<span id="ec_cart_pst_rate"><?php echo esc_attr( $pst_rate ); ?></span>%)</div>
			<div class="ec_cart_price_row_total" id="ec_cart_pst"><?php echo esc_attr( $product->get_option_price_formatted( $pst_total, 1 ) ); ?></div>
		</div>
		<?php }?>
		<?php if ( get_option( 'ec_option_enable_easy_canada_tax' ) ) { ?>
		<div class="ec_cart_price_row ec_cart_price_row_hst_total" id="ec_cart_hst_row"<?php if ( $hst_total <= 0 ) { ?> style="display:none"<?php }?>>
			<div class="ec_cart_price_row_label"><?php echo esc_html( wp_easycart_canada_tax_label( 'hst', ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_state : '' ) ) ); ?> (<span id="ec_cart_hst_rate"><?php echo esc_attr( $hst_rate ); ?></span>%)</div>
			<div class="ec_cart_price_row_total" id="ec_cart_hst"><?php echo esc_attr( $product->get_option_price_formatted( $hst_total, 1 ) ); ?></div>
		</div>
		<?php }?>
		
		<?php if( get_option( 'ec_option_collect_shipping_for_subscriptions' ) && get_option( 'ec_option_use_shipping' ) && $product->is_shippable ){ ?>
		<div class="ec_cart_price_row ec_cart_price_row_shipping_total" id="ec_cart_shipping_row"<?php if( !$this->shipping->has_shipping_rates() ){ ?> style="display:none;"<?php }?>>
			<div class="ec_cart_price_row_label"><?php echo wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' )?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_shipping"><?php echo esc_attr( ( $product->subscription_shipping_recurring ) ? $product->get_option_price_formatted( $shipping_total, 1 ) : $GLOBALS['currency']->get_currency_display( $shipping_total ) ); ?></div>
		</div>
		<?php }?>

		<div class="ec_cart_price_row ec_cart_price_row_grand_total">
			<div class="ec_cart_price_row_label"><?php echo esc_attr( apply_filters( 'wp_easycart_subscription_grand_total_label', wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_grand_total' ), $product ) ); ?></div>
			<div class="ec_cart_price_row_total" id="ec_cart_total"><?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $grand_total ) ); ?></div>
		</div>
		<div class="ec_subscription_renewal" id="ec_cart_renewal_note" role="note"<?php if ( empty( $subscription_renewal_note ) ) { ?> style="display:none;"<?php } ?>><?php echo esc_html( isset( $subscription_renewal_note ) ? $subscription_renewal_note : '' ); ?></div>

		<?php do_action( 'wp_easycart_cart_subscription_after_grand_total', $product ); ?>

		<?php if ( $product->subscription_signup_fee > 0 ) { ?>
		<div class="ec_cart_price_row_total ec_cart_price_row_fees">
			<?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_signup_fee_notice1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->subscription_signup_fee * $subscription_quantity ) ); ?> <?php echo wp_easycart_language()->get_text( 'product_details', 'product_details_signup_fee_notice2' ); ?>
		</div>
		<?php }?>

		<?php if ( ( function_exists( 'wp_easycart_subscription_quantity_allowed' ) ? wp_easycart_subscription_quantity_allowed( $product ) : ! get_option( 'ec_option_subscription_one_only' ) ) ) { /* 6.0.5: a price per seat is sold by quantity */ ?>
		<form action="<?php echo esc_attr( $this->cart_page ); ?>" method="POST" enctype="multipart/form-data" class="ec_add_to_cart_form">
		<input type="hidden" name="ec_cart_form_action" value="process_update_subscription_quantity" />
		<input type="hidden" name="ec_cart_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-cart-subscription-update-item-' . $product->product_id ) ); ?>" />
		<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->product_id ); ?>" />
		<?php /* 6.0.3: as the phone summary above ( the stepper, + stops only at a real limit ). */ $ec_sub_max = wp_easycart_subscription_quantity_max( $product ); ?>
		<div class="ec_subscription_quantity">
			<div class="ec_subscription_stepper">
				<input type="button" value="&minus;" class="ec_minus" onclick="ec_minus_quantity( '<?php echo esc_attr( $product->product_id ); ?>-2', <?php echo esc_attr( $product->min_purchase_quantity ); ?> );" />
				<input type="number" value="<?php echo esc_attr( $subscription_quantity ); ?>" id="ec_quantity_<?php echo esc_attr( $product->product_id ); ?>-2" name="ec_quantity" autocomplete="off" step="1" min="<?php if ( $product->min_purchase_quantity > 0 ) { echo esc_attr( $product->min_purchase_quantity ); } else { echo '1'; } ?>"<?php if ( $ec_sub_max > 0 ) { ?> max="<?php echo esc_attr( $ec_sub_max ); ?>"<?php } ?> class="ec_quantity" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'product_details', 'product_details_quantity' ) ) ); ?>" />
				<input type="button" value="+" class="ec_plus" onclick="ec_plus_quantity( '<?php echo esc_attr( $product->product_id ); ?>-2', <?php echo ( $ec_sub_max > 0 ) ? '1' : '0'; ?>, <?php echo ( $ec_sub_max > 0 ) ? esc_attr( $ec_sub_max ) : '10000000'; ?> );" />
			</div>
			<input type="submit" class="ec_cartitem_update_button" id="ec_cartitem_update_<?php echo esc_attr( $product->product_id ); ?>-2" value="<?php echo wp_easycart_language()->get_text( 'cart', 'cart_item_update_button' )?>" />
		</div>
		</form>
		<?php } ?>

		<?php if ( get_option( 'ec_option_show_coupons' ) ) { ?>
		<div class="ec_cart_header">
			<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_coupon_title' )?>
		</div>

		<div class="ec_cart_error_message" id="ec_coupon_error"></div>
		<div class="ec_cart_success_message" id="ec_coupon_success"<?php if ( isset( $this->coupon ) ) {?> style="display:block;"<?php }?>><?php if ( isset( $this->coupon ) ) { if ( $this->discount->coupon_matches <= 0 ) { echo wp_easycart_language()->get_text( 'cart_coupons', 'coupon_not_applicable' ); } else { echo wp_easycart_language()->convert_text( $this->coupon->message ); } } ?></div>
		<div class="ec_subscription_coupon">
		<div class="ec_cart_input_row">
			<input type="text" name="ec_coupon_code" id="ec_coupon_code" value="<?php if ( isset( $this->coupon ) ) { echo esc_attr( $this->coupon_code ); } ?>" placeholder="<?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_coupon' )?>" />
		</div>
		<div class="ec_cart_button_row">
			<div class="ec_cart_button" id="ec_apply_coupon" onclick="ec_apply_subscription_coupon( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->manufacturer_id ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-subscription-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_easycart_language()->get_text( 'cart_coupons', 'cart_apply_coupon' ); ?></div>
			<div class="ec_cart_button_working" id="ec_applying_coupon"><?php echo wp_easycart_language()->get_text( 'cart', 'cart_please_wait' )?></div>
		</div>
		</div>
		<?php }?>

		<input type="hidden" id="product_id" value="<?php echo esc_attr( $product->product_id ); ?>" />

	</div>

	<div style="clear:both;"></div>
	<?php if ( function_exists( 'wp_easycart_checkout_policy_links' ) ) { wp_easycart_checkout_policy_links(); } /* 6.0.7: the store's policy pages ( D22 ) */ ?>
	<div id="ec_current_media_size"></div>

</section>
<?php if ( get_option( 'ec_option_cache_prevent' ) ) { ?>
<script type="text/javascript">
	wpeasycart_cart_billing_country_update();
	wpeasycart_cart_shipping_country_update();
	jQuery( document.getElementById( 'ec_cart_billing_country' ) ).change( wpeasycart_cart_billing_country_update );
	jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).change( wpeasycart_cart_shipping_country_update );
</script>
<?php }?>
