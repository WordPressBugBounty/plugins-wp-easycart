<?php
// Check for iPhone/iPad/Admin
$ipad = (bool) strpos( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 'iPad' );
$iphone = (bool) strpos( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 'iPhone' );

$is_admin = ( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) ) && ! get_option( 'ec_option_hide_live_editor' ) );

if( isset( $_GET['preview'] ) ){
	$is_preview = true;
}else{
	$is_preview = false;
}

if( isset( $_GET['previewholder'] ) )
	$is_preview_holder = true;
else
	$is_preview_holder = false;
	
// END CHECK // 

/* PREVIEW CONTENT */
if( $is_preview_holder && $is_admin ){ ?>

<div class="ec_admin_preview_container" id="ec_admin_preview_container">
	<div class="ec_admin_preview_content">
    	<div class="ec_admin_preview_button_container">
            <div class="ec_admin_preview_ipad_landscape"><input type="button" onclick="ec_admin_ipad_landscape_preview( );" value="iPad Landscape"></div>
            <div class="ec_admin_preview_ipad_portrait"><input type="button" onclick="ec_admin_ipad_portrait_preview( );" value="iPad Portrait"></div>
            <div class="ec_admin_preview_iphone_landscape"><input type="button" onclick="ec_admin_iphone_landscape_preview( );" value="iPhone Landscape"></div>
            <div class="ec_admin_preview_iphone_portrait"><input type="button" onclick="ec_admin_iphone_portrait_preview( );" value="iPhone Portrait"></div>
        </div>
		<div id="ec_admin_preview_content" class="ec_admin_preview_wrapper ipad landscape">
			<iframe src="<?php echo esc_attr( $this->cart_page . $this->permalink_divider ); ?>preview=true" width="100%" height="100%" id="ec_admin_preview_iframe"></iframe>
		</div>
	</div>
</div>

<?php }else if( $is_admin && !$is_preview && !isset( $GLOBALS['ec_live_editor_loaded'] ) ){ 

$GLOBALS['ec_live_editor_loaded'] = true;

?>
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

<?php
if ( class_exists( 'wp_easycart_page_editor' ) ) {
	/* 6.0.9: the page design panel ( Page design, at the bottom left ) in place of the old slide-out editor. */
	wp_easycart_page_editor::print_cart( array( 'preview_url' => $this->cart_page . $this->permalink_divider . 'previewholder=true' ) );
}
?>

<script>function ec_admin_save_cart_options( ){
	jQuery( "#ec_admin_page_updated_loader" ).show( );
	jQuery( "#ec_admin_loader_bg" ).show( );
	var data = {
		action: 'ec_ajax_save_cart_options',
		ec_option_cart_columns_desktop: jQuery( '#ec_option_cart_columns_desktop' ).val( ),
		ec_option_cart_columns_laptop: jQuery( '#ec_option_cart_columns_laptop' ).val( ),
		ec_option_cart_columns_tablet_wide: jQuery( '#ec_option_cart_columns_tablet_wide' ).val( ),
		ec_option_cart_columns_tablet: jQuery( '#ec_option_cart_columns_tablet' ).val( ),
		ec_option_cart_columns_smartphone: jQuery( '#ec_option_cart_columns_smartphone' ).val( ),
		ec_option_use_dark_bg: jQuery( '#ec_option_use_dark_bg' ).val( ),
		nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-cart-options' ) ); ?>'
	}
	jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function(data){ 
		jQuery( "#ec_admin_page_updated_loader" ).hide( );
		jQuery( "#ec_admin_page_updated" ).show( );
		jQuery( "#ec_admin_loader_bg" ).fadeOut( 'slow' );
		location.reload( );
	} } );
	jQuery( '#ec_page_editor' ).animate( { left:'-290px' }, {queue:false, duration:220} ).removeClass( 'ec_display_editor_true' ).addClass( 'ec_display_editor_false' );
}</script>

<?php }// Close editor content ?>

<?php $this->display_cart_success( ); ?>

<?php $this->display_cart_error( ); ?>

<?php if( $this->cart->total_items > 0 && (float) apply_filters( 'wpeasycart_minimum_order_total', get_option( 'ec_option_minimum_order_total' ) ) > 0 ){ /* 6.0.2: never for an empty cart ( as display_cart_contents() ) */ ?>
<div class="ec_minimum_purchase_box" data-min-cart="<?php echo esc_attr( (float) apply_filters( 'wpeasycart_minimum_order_total', get_option( 'ec_option_minimum_order_total' ) ) ); ?>"<?php if( (float) apply_filters( 'wpeasycart_minimum_order_total', get_option( 'ec_option_minimum_order_total' ) ) <= $this->cart->subtotal ){ ?> style="display:none;"<?php }?>><p><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_minimum_purchase_amount1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( apply_filters( 'wpeasycart_minimum_order_total', get_option( 'ec_option_minimum_order_total' ) ) ) ); ?> <?php echo wp_easycart_language( )->get_text( 'cart', 'cart_minimum_purchase_amount2' ); ?></p></div>
<?php }?>

<?php $this->display_cart( "" ); ?>

<?php if( $this->cart->total_items > 0 ){ ?>
    

    <?php   // START CHECKOUT_INFO PAGE

    if( $this->should_display_page_one( ) ){ ?>

        <?php $this->display_checkout_details( ); ?>

    <?php } // END CHECKOUT_INFO PAGE ?>

    <?php   // START CHECKOUT_SHIPPING PAGE
	
	if( $this->should_display_page_two( ) ){ ?>

            <?php $this->display_shipping_method(); ?>

    <?php } // END CHECKOUT_SHIPPING PAGE ?>

    <?php   // START PAYMENT PAGE
	
	if( $this->should_display_page_three( ) ){ ?>

        <?php $this->display_payment( ); ?>

    <?php } // END CHECKOUT_PAYMENT PAGE ?>

<?php }else{ ?>

<div class="ec_cart_empty">
	<?php echo wp_easycart_language( )->get_text( 'cart', 'cart_empty_cart' ); ?>
</div>

<div class="ec_cart_empty_button_row">
	<a href="<?php echo esc_attr( $this->return_to_store_page( $this->store_page ) ); ?>" class="ec_cart_empty_button"><?php echo wp_easycart_language( )->get_text( 'cart', 'cart_return_to_store' ); ?></a>
</div>

<?php }?>