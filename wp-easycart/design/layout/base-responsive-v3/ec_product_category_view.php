<?php 
// DISPLAY OPTIONS //
// DISPLAY TYPE SETUP
if( isset( $this->page_options->product_type ) )
	$product_type = $this->page_options->product_type;
else
	$product_type = get_option( 'ec_option_default_product_type' );
	
// DISPLAY QUICK VIEW SETUP
if( isset( $this->page_options->use_quickview ) )
	$quick_view = $this->page_options->use_quickview;
else
	$quick_view = get_option( 'ec_option_default_quick_view' );

// DISPLAY WIDTH SETUP
if( isset( $this->page_options->product_type ) )
	$product_type = $this->page_options->product_type;
else
	$product_type = get_option( 'ec_option_default_product_type' );
	
// DISPLAY QUICK VIEW SETUP
if( isset( $this->page_options->use_quickview ) )
	$quick_view = $this->page_options->use_quickview;
else
	$quick_view = get_option( 'ec_option_default_quick_view' );

// DISPLAY WIDTH SETUP
if( isset( $this->page_options->dynamic_image_sizing ) )  
	$dynamic_sizing = $this->page_options->dynamic_image_sizing;
else
	$dynamic_sizing = get_option( 'ec_option_default_dynamic_sizing' );
		
if( isset( $this->page_options->columns_smartphone ) )  
	$display_width_smartphone = (100/$this->page_options->columns_smartphone) . "%";
else if( get_option( 'ec_option_default_smartphone_columns' ) )
	$display_width_smartphone = (100/get_option( 'ec_option_default_smartphone_columns' ) ) . "%";
else
	$display_width_smartphone = (100/1) . "%";
	
if( isset( $this->page_options->columns_tablet ) )  
	$display_width_tablet = (100/$this->page_options->columns_tablet) . "%";
else if( get_option( 'ec_option_default_tablet_columns' ) )
	$display_width_tablet = (100/get_option( 'ec_option_default_tablet_columns' ) ) . "%";
else
	$display_width_tablet = (100/2) . "%";
	
if( isset( $this->page_options->columns_tablet_wide ) )  
	$display_width_tablet_wide = (100/$this->page_options->columns_tablet_wide) . "%";
else if( get_option( 'ec_option_default_tablet_wide_columns' ) )
	$display_width_tablet_wide = (100/get_option( 'ec_option_default_tablet_wide_columns' ) ) . "%";
else
	$display_width_tablet_wide = (100/2) . "%";
	
if( isset( $this->page_options->columns_laptop ) )  
	$display_width_laptop = (100/$this->page_options->columns_laptop) . "%";
else if( get_option( 'ec_option_default_laptop_columns' ) )
	$display_width_laptop = (100/get_option( 'ec_option_default_laptop_columns' ) ) . "%";
else
	$display_width_laptop = (100/3) . "%";
	
if( isset( $this->page_options->columns_desktop ) )  
	$display_width_desktop = (100/$this->page_options->columns_desktop ) . "%";
else if( get_option( 'ec_option_default_desktop_columns' ) )
	$display_width_desktop = (100/get_option( 'ec_option_default_desktop_columns' ) ) . "%";
else
	$display_width_desktop = (100/3) . "%";
	
// COLUMNS SETUP
if( isset( $this->page_options->columns_smartphone ) )  
	$columns_smartphone = $this->page_options->columns_smartphone;
else if( get_option( 'ec_option_default_smartphone_columns' ) )
	$columns_smartphone = get_option( 'ec_option_default_smartphone_columns' );
else
	$columns_smartphone = 1;
	
if( isset( $this->page_options->columns_tablet ) )  
	$columns_tablet = $this->page_options->columns_tablet;
else if( get_option( 'ec_option_default_tablet_columns' ) )
	$columns_tablet = get_option( 'ec_option_default_tablet_columns' );
else
	$columns_tablet = 2;
	
if( isset( $this->page_options->columns_tablet_wide ) )  
	$columns_tablet_wide = $this->page_options->columns_tablet_wide;
else if( get_option( 'ec_option_default_tablet_wide_columns' ) )
	$columns_tablet_wide = get_option( 'ec_option_default_tablet_wide_columns' );
else
	$columns_tablet_wide = 2;
	
if( isset( $this->page_options->columns_laptop ) )  
	$columns_laptop = $this->page_options->columns_laptop;
else if( get_option( 'ec_option_default_laptop_columns' ) )
	$columns_laptop = get_option( 'ec_option_default_laptop_columns' );
else
	$columns_laptop = 3;
	
if( isset( $this->page_options->columns_desktop ) )  
	$columns_desktop = $this->page_options->columns_desktop;
else if( get_option( 'ec_option_default_desktop_columns' ) )
	$columns_desktop = get_option( 'ec_option_default_desktop_columns' );
else
	$columns_desktop = 3;

// Image Height Setup
if( isset( $this->page_options->image_height_smartphone ) )
	$image_height_smartphone = $this->page_options->image_height_smartphone;
else if( get_option( 'ec_option_default_smartphone_image_height' ) )
	$image_height_smartphone = get_option( 'ec_option_default_smartphone_image_height' );
else
	$image_height_smartphone = '225px';
	
if( isset( $this->page_options->image_height_tablet ) )
	$image_height_tablet = $this->page_options->image_height_tablet;
else if( get_option( 'ec_option_default_tablet_image_height' ) )
	$image_height_tablet = get_option( 'ec_option_default_tablet_image_height' );
else
	$image_height_tablet = '250px';
	
if( isset( $this->page_options->image_height_tablet_wide ) )
	$image_height_tablet_wide = $this->page_options->image_height_tablet_wide;
else if( get_option( 'ec_option_default_tablet_wide_image_height' ) )
	$image_height_tablet_wide = get_option( 'ec_option_default_tablet_wide_image_height' );
else
	$image_height_tablet_wide = '275px';
	
if( isset( $this->page_options->image_height_laptop ) )
	$image_height_laptop = $this->page_options->image_height_laptop;
else if( get_option( 'ec_option_default_laptop_image_height' ) )
	$image_height_laptop = get_option( 'ec_option_default_laptop_image_height' );
else
	$image_height_laptop = '205px';
	
if( isset( $this->page_options->image_height_desktop ) )
	$image_height_desktop = $this->page_options->image_height_desktop;
else if( get_option( 'ec_option_default_desktop_image_height' ) )
	$image_height_desktop = get_option( 'ec_option_default_desktop_image_height' );
else
	$image_height_desktop = '205px';
	
// COLOR SETUP
if( get_option( 'ec_option_details_main_color' ) != '' )
	$color1 = get_option( 'ec_option_details_main_color' );
else
	$color1 = '#222222';
	
if( get_option( 'ec_option_details_second_color' ) != '' )
	$color2 = get_option( 'ec_option_details_second_color' );
else
	$color2 = '#666666';

// DISPLAY OPTIONS //

// Check for iPhone/iPad/Admin
$ipad = (bool) strpos( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 'iPad' );

$is_admin = ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) );

if( isset( $_GET['preview'] ) ){
	$is_preview = true;
}else{
	$is_preview = false;
}

if( isset( $_GET['previewholder'] ) )
	$is_preview_holder = true;
else
	$is_preview_holder = false;

// Show admin if logged in and not using preview
if( $is_admin && !$is_preview && !get_option( 'ec_option_hide_live_editor' ) )
	$admin_access = true;
else
	$admin_access = false;
// END CHECK // 
?>

<?php 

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
			<iframe src="<?php the_permalink( ); ?>?preview=true" width="100%" height="100%" id="ec_admin_preview_iframe"></iframe>
		</div>
	</div>
</div>

<?php }else if( $admin_access && !$is_preview && !isset( $GLOBALS['ec_live_editor_loaded'] ) ){ 

$GLOBALS['ec_live_editor_loaded'] = "loaded";

?>
<div class="ec_admin_successfully_update_container" id="ec_admin_page_updated">
	<div class="ec_admin_successfully_updated">
    	<div>Your Page Settings Have Been Updated Successfully</div>
    </div>
</div>
        
<div class="ec_admin_loader_container" id="ec_admin_page_updated_loader">
	<div class="ec_admin_loader">
    	<div>Updating Your Page Options...</div>
    </div>
</div>

<div class="ec_admin_successfully_update_container" id="ec_admin_product_updated">
	<div class="ec_admin_successfully_updated"><div>Your Product Settings Have Been Updated Successfully</div></div>
</div>
        
<div class="ec_admin_loader_container" id="ec_admin_product_updated_loader">
	<div class="ec_admin_loader"><div>Updating Your Product Options...</div></div>
</div>

<div class="ec_admin_loader_bg" id="ec_admin_loader_bg"></div>

<?php
if ( class_exists( 'wp_easycart_page_editor' ) ) {
	/* 6.0.9: the page design panel ( Page design, at the bottom left ) in place of the old slide-out editor. */
	global $post;
	$wpec_pe_products = array();
	if ( isset( $this->product_list->products ) && is_array( $this->product_list->products ) ) {
		foreach ( $this->product_list->products as $wpec_pe_product ) {
			$wpec_pe_products[] = $wpec_pe_product->model_number;
		}
	}
	wp_easycart_page_editor::print_store(
		array(
			'post_id'      => ( isset( $post ) && isset( $post->ID ) ) ? $post->ID : 0,
			'page_options' => $this->page_options,
			'products'     => $wpec_pe_products,
			'preview_url'  => ( isset( $post ) && isset( $post->ID ) ) ? add_query_arg( 'previewholder', 'true', get_permalink( $post->ID ) ) : '',
			'sortable'     => true,
		)
	);
}
?>

<?php
if ( class_exists( 'wp_easycart_page_editor' ) && method_exists( 'wp_easycart_page_editor', 'print_arrange' ) ) {
	/* 6.0.9: the arrange window ( Arrange products ) in place of the old Manually Arrange Products list. */
	wp_easycart_page_editor::print_arrange(
		array(
			'post_id'      => ( isset( $post ) && isset( $post->ID ) ) ? $post->ID : 0,
			'rows'         => $this->get_products_no_limit(),
			'page_options' => $this->page_options,
		)
	);
}
?>
<div id="ec_current_media_size"></div>

<?php /* SCRIPT FUNCTIONS REQUIRED TO BE RUN ON THE PRODUCT PAGE */ ?>
<script>
function ec_admin_apply_product_options( post_id ){
	var product_list = new Array( <?php for( $i=0; $i<count( $this->product_list->products ); $i++ ){ if( $i > 0 ){ echo ","; } echo "'" . esc_attr( $this->product_list->products[$i]->model_number ) . "'"; } ?> );
	if( jQuery( document.getElementById( 'ec_product_image_hover_type' ) ).val( ) != '0' && jQuery( document.getElementById( 'ec_product_image_effect_type' ) ).val( ) != '0' ){
		jQuery( document.getElementById( "ec_admin_page_updated_loader" ) ).show( );
		jQuery( document.getElementById( "ec_admin_loader_bg" ) ).show( );
		jQuery( document.getElementById( 'ec_admin_mass_change_error' ) ).hide( );
		for( var i=0; i<product_list.length; i++ ){
			jQuery( document.getElementById( 'ec_product_image_hover_type_' + product_list[i] ) ).val( jQuery( document.getElementById( 'ec_product_image_hover_type' ) ).val( ) );
			ec_admin_update_image_hover_effect( product_list[i] );
			jQuery( document.getElementById( 'ec_product_image_effect_type_' + product_list[i] ) ).val( jQuery( document.getElementById( 'ec_product_image_effect_type' ) ).val( ) );
			ec_admin_update_image_effect_type( product_list[i] );
		}
		var data = {
			action: 'ec_ajax_mass_save_product_options',
			image_hover_type: jQuery( document.getElementById( 'ec_product_image_hover_type' ) ).val( ),
			image_effect_type: jQuery( document.getElementById( 'ec_product_image_effect_type' ) ).val( ),
			products: product_list,
			nonce: '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-mass-save-product-options' ) ); ?>'
		}
		jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function(data){ 
			jQuery( document.getElementById( "ec_admin_page_updated_loader" ) ).hide( );
			jQuery( document.getElementById( "ec_admin_page_updated" ) ).show( ).delay( 1500 ).fadeOut( 'slow' );
			jQuery( document.getElementById( "ec_admin_loader_bg" ) ).fadeOut( 'slow' );
		} } );
		jQuery( document.getElementById( 'ec_page_editor' ) ).animate( { left:'-290px' }, {queue:false, duration:220} ).removeClass( 'ec_display_editor_true' ).addClass( 'ec_display_editor_false' );
	}else{
		jQuery( document.getElementById( 'ec_admin_mass_change_error' ) ).show( );
	}
}
function ec_admin_reorder_products( ids ){
	// Column Widths
	var window_width = jQuery( document.getElementById( 'ec_current_media_size' ) ).css( "max-width" ).replace( "px", "" );
	var columns = jQuery( document.getElementById( 'ec_page_options_columns_desktop' ) ).val( );
	if( window_width > 1140 ){
		columns = jQuery( document.getElementById( 'ec_page_options_columns_desktop' ) ).val( );
	}else if( window_width > 990 ){
		columns = jQuery( document.getElementById( 'ec_page_options_columns_laptop' ) ).val( );
	}else if( window_width > 768 ){
		columns = jQuery( document.getElementById( 'ec_page_options_columns_tablet_wide' ) ).val( );
	}else if( window_width > 481 ){
		columns = jQuery( document.getElementById( 'ec_page_options_columns_tablet' ) ).val( );
	}else{
		columns = jQuery( document.getElementById( 'ec_page_options_columns_smartphone' ) ).val( );
	}
	var column_width = ( 100 / columns );
	for( var i=0; i<<?php echo count( $this->product_list->products ); ?>; i++ ){
		if( !document.getElementById( 'ec_product_li_' + ids[i] ) ){
			jQuery( document.getElementById( 'ec_store_product_list' ) ).append( '<li class="ec_product_li empty" style="width:' + column_width + '%" id="ec_product_li_' + ids[i] + '">This item was not initially available on the page. Please reload to view this item.</li>' );
		}
		jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).removeClass( 'first' );
		jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).removeClass( 'not_first' );
		jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).removeClass( 'hidden' );
		
		jQuery( document.getElementById( 'ec_store_product_list' ) ).append( jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ) );
		if( i%columns == 0 ){
			jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).addClass( 'first' );
		}else{
			jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).addClass( 'not_first' );
		}
	}
	for( i; i<ids.length; i++ ){
		jQuery( document.getElementById( 'ec_product_li_' + ids[i] ) ).addClass( 'hidden' );
	}
}
</script>

<?php }?>

<?php // START MAIN CONTENT FOR PRODUCT PAGE // ?>

<section class="ec_product_page" id="ec_product_page">
	
    <ul id="ec_store_product_list"><?php $this->category_list( ); ?></ul>
    
</section>