<?php 
$visible_options = array( 'title', 'category', 'price', 'rating', 'cart', 'quickview', 'desc' );
if( isset( $product_visible_options ) ){
	$visible_options = explode( ',', $product_visible_options );
}
if ( isset( $product->page_options->dynamic_image_sizing ) ) {
	$dynamic_image_sizing = $product->page_options->dynamic_image_sizing;
} else {
	$dynamic_image_sizing = get_option( 'ec_option_default_dynamic_sizing' );
}
if ( isset( $product->page_options->product_type ) && ( ! isset( $elementor ) || ! $elementor ) ) {
	$product_type = $product->page_options->product_type;
} else if ( isset( $product_style ) && $product_style != 'default' ) {
	$product_type = $product_style;
} else if ( isset( $product->page_options->product_type ) ) {
	$product_type = $product->page_options->product_type;
} else {
	$product_type = get_option( 'ec_option_default_product_type' );
}
if ( isset( $product_visible_options ) && isset( $elementor ) && $elementor ) {
	$use_quickview = ( in_array( 'quickview', $visible_options ) ) ? true : false;
} else if ( isset( $product->page_options->use_quickview ) ) {
	$use_quickview = $product->page_options->use_quickview;
} else {
	$use_quickview = get_option( 'ec_option_default_quick_view' );
}
if ( isset( $product->page_options->image_height_desktop ) ) {
	$image_height_desktop = $product->page_options->image_height_desktop;
} else {
	$image_height_desktop = get_option( 'ec_option_default_desktop_image_height' );
}
$show_rating = $product->use_customer_reviews;

// Check for iPad or iPhone
$wpec_user_agent = ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; /* 6.0.2: a request without a User-Agent raised a warning */
$ipad = (bool) strpos( $wpec_user_agent, 'iPad' );
$iphone = (bool) strpos( $wpec_user_agent, 'iPhone' );

if ( isset( $_GET['preview'] ) ) {
	$is_preview = true;
} else {
	$is_preview = false;
}

if ( $ipad || $iphone || $is_preview ) {
	$use_quickview = false;
}

// Show admin if logged in and not using preview
// 6.0.2: not in an Elementor widget's grid ( its page-level live editor is already off there, see ec_product_page.php ).
if ( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) ) && ! $is_preview && ! get_option( 'ec_option_hide_live_editor' ) && ( !isset( $layout_mode ) || $layout_mode != 'slider' ) && ! ( isset( $elementor ) && $elementor ) ) {
	$admin_access = true;
} else {
	$admin_access = false;
}
// DISPLAY OPTIONS //
if ( ! $product->tag_bg_color ) {
	$product->tag_bg_color = "#000000";
}

if ( ! $product->tag_text_color ) {
	$product->tag_text_color = "#FFFFFF";
}
/* 6.0.6: the price the card shows: an offer the shopper is sure to get takes its price off, as on the product page ( offer, price,
   strike: wp_easycart_offers_listing_price() ); else the price and the compare-at price as always. */
$wpec_card_price = wp_easycart_offers_listing_price( $product );
$wpec_card_offer = false;
$wpec_card_save  = ''; /* 6.0.6: "You save …" under a reduced price ( types 1–5: never beside "As low as" ) */
$ec_db = new ec_db();
$product_cats = $ec_db->get_category_values( $product->product_id );

$first_optionitem_id = false;
if ( $product->use_advanced_optionset ) {
	if( count( $product->advanced_optionsets ) > 0 ) {
		$valid_optionset = false;
		foreach( $product->advanced_optionsets as $adv_optionset ) {
			if( ! $valid_optionset && ( $adv_optionset->option_type == 'combo' || $adv_optionset->option_type == 'swatch' || $adv_optionset->option_type == 'radio' ) ) {
				$valid_optionset = $adv_optionset;
			}
		}
		if ( $valid_optionset ) {
			$optionitems = $product->get_advanced_optionitems( $valid_optionset->option_id );
			if ( count( $optionitems ) > 0 ) {
				$first_optionitem_id = $optionitems[0]->optionitem_id;
			}
		}
	}
} else {
	if( count( $product->options->optionset1->optionset ) > 0 ){
		for ( $j = 0; $j < count( $product->options->optionset1->optionset ) && ! $first_optionitem_id; $j++ ) {
			if ( $product->options->verify_optionitem( 1, $product->options->optionset1->optionset[ $j ]->optionitem_id ) ) {
				for ( $k = 0; $k < count( $product->images->imageset ) && ! $first_optionitem_id; $k++ ) {
					if ( $product->images->imageset[ $k ]->optionitem_id == $product->options->optionset1->optionset[ $j ]->optionitem_id ) {
						$first_optionitem_id = $product->options->optionset1->optionset[ $j ]->optionitem_id;
					}
				}
			}
		}
	}
}
?>

<<?php echo ( isset( $layout_mode ) && $layout_mode == 'slider' ) ? 'div' : 'li'; ?> class="<?php echo ( isset( $layout_mode ) && $layout_mode == 'slider' ) ? 'wp-easycart-carousel-item' : 'ec_product_li'; ?>" id="ec_product_li_<?php echo esc_attr( $product->model_number ); ?>" data-wpec-cats="<?php for( $pc_ix = 0; $pc_ix < count( $product_cats ); $pc_ix++ ) { echo ( $pc_ix > 0 ) ? ',' : ''; echo esc_attr( $product_cats[ $pc_ix ]->category_id ); } ?>">

<?php 
/////////// QUICK VIEW ////////////////

if( $admin_access || $use_quickview ){ ?>
<div id="ec_product_quickview_container_<?php echo esc_attr( $product->model_number ); ?>" class="ec_product_quickview_container">
	<div class="ec_product_quickview_content">
		<div class="ec_product_quickview_content_padding">
			<div class="ec_product_quickview_content_holder">
				<div class="ec_product_quickview_content_images" data-image-list="<?php if( $product->images->use_optionitem_images ){ 
						$optionitem_id_array = array( );
						if( $product->use_advanced_optionset ) {
							if( count( $product->advanced_optionsets ) > 0 ) {
								$optionitems = $product->get_advanced_optionitems( $product->advanced_optionsets[0]->option_id );
								foreach( $optionitems as $optionitem ) {
									$optionitem_id_array[] = $optionitem->optionitem_id;
								}
							}
						} else {
							foreach( $product->options->optionset1->optionset as $optionitem ){
								$optionitem_id_array[] = $optionitem->optionitem_id;
							}
						}
						$image_count = 0;
						for( $i=0; $i<count( $product->images->imageset ); $i++ ){
							if( $product->images->imageset[$i]->optionitem_id == 0 || in_array( $product->images->imageset[$i]->optionitem_id, $optionitem_id_array ) ){
								if( $image_count > 0 ){ 
									echo ",";
								}
								if( is_array( $product->images->imageset[$i]->product_images ) && count( $product->images->imageset[$i]->product_images ) > 0 ) {
									if( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image1, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image1, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image1 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics1/" . $product->images->imageset[$i]->image1, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image2, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image2, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image2 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics2/" . $product->images->imageset[$i]->image2, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image3, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image3, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image3 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics3/" . $product->images->imageset[$i]->image3, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image4, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image4, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image4 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics4/" . $product->images->imageset[$i]->image4, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image5, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image5, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image5 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics5/" . $product->images->imageset[$i]->image5, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										echo esc_attr( substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) );
									} else if( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
										$video_arr = explode( ':::', $video_str );
										if ( count( $video_arr ) >= 2 ) {
											echo esc_attr( $video_arr[1] );
										}
									} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
										$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
										$youtube_video_arr = explode( ':::', $youtube_video_str );
										if ( count( $youtube_video_arr ) >= 2 ) {
											echo esc_attr( $youtube_video_arr[1] );
										}
									} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
										$vimeo_video_arr = explode( ':::', $vimeo_video_str );
										if ( count( $vimeo_video_arr ) >= 2 ) {
											echo esc_attr( $vimeo_video_arr[1] );
										}
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], 'large' );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
									$image_count++;
								} else if ( '' != $product->images->imageset[$i]->image1 ) {
									if( substr( $product->images->imageset[$i]->image1, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image1, 0, 8 ) == 'https://' ){
										echo esc_attr( $product->images->imageset[$i]->image1 );
									}else{
										echo esc_attr( plugins_url( "/wp-easycart-data/products/pics1/" . $product->images->imageset[$i]->image1, EC_PLUGIN_DATA_DIRECTORY ) );
									}
									$image_count++;
								}
							}
						}
					}else{ 
						if( count( $product->images->product_images ) > 0 ) {
							for( $i=0; $i<count( $product->images->product_images ); $i++ ) {
								if( $i > 0 ) {
									echo ',';
								}
								if ( 'image1' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_first_image_url( ) );
								} else if( 'image2' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_second_image_url( ) );
								} else if( 'image3' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_third_image_url( ) );
								} else if( 'image4' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_fourth_image_url( ) );
								} else if( 'image5' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_fifth_image_url( ) );
								} else if( 'image:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									echo esc_attr( substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 ) );
								} else if( 'video:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									$video_str = substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 );
									$video_arr = explode( ':::', $video_str );
									if ( count( $video_arr ) >= 2 ) {
										echo esc_attr( $video_arr[1] );
									}
								} else if( 'youtube:' == substr( $product->images->product_images[$i], 0, 8 ) ) {
									$youtube_video_str = substr( $product->images->product_images[$i], 8, strlen( $product->images->product_images[$i] ) - 8 );
									$youtube_video_arr = explode( ':::', $youtube_video_str );
									if ( count( $youtube_video_arr ) >= 2 ) {
										echo esc_attr( $youtube_video_arr[1] );
									}
								} else if( 'vimeo:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									$vimeo_video_str = substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 );
									$vimeo_video_arr = explode( ':::', $vimeo_video_str );
									if ( count( $vimeo_video_arr ) >= 2 ) {
										echo esc_attr( $vimeo_video_arr[1] );
									}
								} else {
									$product_image_media = wp_get_attachment_image_src( $product->images->product_images[$i], 'large' );
									if ( isset( $product_image_media[0] ) ) {
										echo esc_attr( $product_image_media[0] );
									}
								}
							}
						} else {
							echo esc_attr( $product->get_first_image_url( ) );
							if( trim( $product->images->image2 ) != "" ){ 
								if( substr( $product->images->image2, 0, 7 ) == 'http://' || substr( $product->images->image2, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image2 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics2/" . $product->images->image2, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							} 
							if( trim( $product->images->image3 ) != "" ){ 
								if( substr( $product->images->image3, 0, 7 ) == 'http://' || substr( $product->images->image3, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image3 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics3/" . $product->images->image3, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							}
							if( trim( $product->images->image4 ) != "" ){ 
								if( substr( $product->images->image4, 0, 7 ) == 'http://' || substr( $product->images->image4, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image4 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics4/" . $product->images->image4, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							} 
							if( trim( $product->images->image5 ) != "" ){ 
								if( substr( $product->images->image5, 0, 7 ) == 'http://' || substr( $product->images->image5, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image5 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics5/" . $product->images->image5, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							}
						}
					} ?>">
					<?php if( ( $product->images->use_optionitem_images && count( $product->images->imageset ) > 1 ) || '' != trim( $product->images->image2 ) || count( $product->images->product_images ) > 1 ){ ?>
					<div class="ec_flipbook_left">&#65513;</div>
					<div class="ec_flipbook_right">&#65515;</div>
					<?php }?>
					<img src="<?php 
						if ( $product->use_optionitem_images ) {
							$first_image_found = false;
							if ( $first_optionitem_id ) {
								for ( $i = 0; $i < count( $product->images->imageset ); $i++ ) {
									if ( ! $first_image_found && ( (int) $product->images->imageset[$i]->optionitem_id == 0 || $product->images->imageset[$i]->optionitem_id == (int) $first_optionitem_id ) ) {
										if ( count( $product->images->imageset[$i]->product_images ) > 0 ) {
											if( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$video_arr = explode( ':::', $video_str );
												if ( count( $video_arr ) >= 2 ) {
													echo esc_attr( $video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
												$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
												$youtube_video_arr = explode( ':::', $youtube_video_str );
												if ( count( $youtube_video_arr ) >= 2 ) {
													echo esc_attr( $youtube_video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$vimeo_video_arr = explode( ':::', $vimeo_video_str );
												if ( count( $vimeo_video_arr ) >= 2 ) {
													echo esc_attr( $vimeo_video_arr[1] );
													$first_image_found = true;
												}
											} else { 
												if ( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_first_image_url( ) );
													$first_image_found = true;
												} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_second_image_url( ) );
													$first_image_found = true;
												} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_third_image_url( ) );
													$first_image_found = true;
												} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fourth_image_url( ) );
													$first_image_found = true;
												} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fifth_image_url( ) );
													$first_image_found = true;
												} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
													echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) ) );
													$first_image_found = true;
												} else {
													$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
													if( $product_image_media && isset( $product_image_media[0] ) ) {
														echo esc_attr( $product_image_media[0] );
														$first_image_found = true;
													}
												}
											}
										} else {
											if ( (int) $product->images->imageset[$i]->optionitem_id != 0 ) {
												echo esc_attr( $product->get_first_image_url( ) );
												$first_image_found = true;
											}
										}
									}
								}
							}
							if ( ! $first_image_found ) {
								echo esc_attr( $product->get_first_image_url( ) );
							}
						} else { // Close check for option item images
							if( count( $product->images->product_images ) > 0  && 'video:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$video_arr = explode( ':::', $video_str );
								if ( count( $video_arr ) >= 2 ) {
									echo esc_attr( $video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'youtube:' == substr( $product->images->product_images[0], 0, 8 ) ) {
								$youtube_video_str = substr( $product->images->product_images[0], 8, strlen( $product->images->product_images[0] ) - 8 );
								$youtube_video_arr = explode( ':::', $youtube_video_str );
								if ( count( $youtube_video_arr ) >= 2 ) {
									echo esc_attr( $youtube_video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'vimeo:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$vimeo_video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$vimeo_video_arr = explode( ':::', $vimeo_video_str );
								if ( count( $vimeo_video_arr ) >= 2 ) {
									echo esc_attr( $vimeo_video_arr[1] );
								}
							} else {
								if( count( $product->images->product_images ) > 0 ) { 
									if ( 'image1' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_first_image_url( ) );
									} else if( 'image2' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_second_image_url( ) );
									} else if( 'image3' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_third_image_url( ) );
									} else if( 'image4' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fourth_image_url( ) );
									} else if( 'image5' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fifth_image_url( ) );
									} else if( 'image:' == substr( $product->images->product_images[0], 0, 6 ) ) {
										echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 ) ) );
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
								} else { 
									echo esc_attr( $product->get_first_image_url( ) );
								}
							} // close check for video
						} // close check for option item images ?>" alt="<?php echo esc_attr( strip_tags( $product->title ) ); ?>" class="ec_flipbook_image skip-lazy" />
				</div>
				<div class="ec_product_quickview_content_data">

					<?php if( $product->is_subscription_item && $product->trial_period_days > 0 ){ ?>
					<div class="ec_product_quickview_trial_notice"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_start_trial_1' ); ?> <?php echo esc_attr( $product->trial_period_days ); ?> <?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_start_trial_2' ); ?></div>
					<?php }?>

					<h2 class="ec_product_quickview_content_title"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>"><?php echo wp_easycart_escape_html( $product->title ); ?></a></h2>
					<div class="ec_product_quickview_content_divider"></div>
					<?php if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){
							  // No Pricing

						  }else if( ( $product->is_catalog_mode && get_option( 'ec_option_hide_price_seasonal' ) ) || 
							  ( $product->is_inquiry_mode && get_option( 'ec_option_hide_price_inquiry' ) ) ){  // don't show price

						  }else if( $product->show_custom_price_range ){ ?>
							 <div class="ec_product_quickview_content_price">
								<?php if( $product->list_price > 0 ){ ?>
								<span class="ec_list_price"><?php 

										$list_price = $GLOBALS['currency']->get_currency_display( $product->list_price );
										$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $product->list_price );
										echo esc_attr( $list_price );

									?></span>
								<?php }?>
								<span class="ec_price">
								<?php if ( $product->price_range_high > 0 ) {
									echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->price_range_low ) . ' - ' . $GLOBALS['currency']->get_currency_display( $product->price_range_high ) );
								} else {
									echo esc_attr( wp_easycart_language( )->get_text( 'product_details', 'product_details_starting_at' ) . ' ' . ( ( $product->is_subscription_item ) ? $product->get_option_price_formatted( $product->price_range_low, 1 ) : $GLOBALS['currency']->get_currency_display( $product->price_range_low ) ) );
								} ?>
								</span>
							 </div>

						  <?php }else{ ?>
					<div class="ec_product_quickview_content_price"><?php if( $wpec_card_price['strike'] > 0 ){ ?><span class="ec_list_price"><?php 

							$list_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['strike'] );
							$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $wpec_card_price['strike'] );
							echo esc_attr( $list_price );

						?></span><?php }?><span class="ec_price<?php echo ( $wpec_card_price['offer'] ) ? ' ec_offer_price_preview' : ''; ?>"><?php 

						$display_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['price'] );
						if( $product->pricing_per_sq_foot && !get_option( 'ec_option_enable_metric_unit_display' ) ){ 
							$display_price .= "/sq ft";
						}else if( $product->pricing_per_sq_foot && get_option( 'ec_option_enable_metric_unit_display' ) ){ 
							$display_price .= "/sq m";
						}

						if ( $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
							echo wp_easycart_escape_html( $product->custom_price_label );
						} else {
							$display_price = apply_filters( 'wp_easycart_product_price_display', $display_price, $wpec_card_price['price'], $product->product_id );
							echo esc_attr( $display_price );
							if ( ! $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
								echo '<span class="ec_details_price_label">' . wp_easycart_escape_html( $product->custom_price_label ) . '</span>';
							}
						}

					?><?php if( $GLOBALS['ec_vat_included'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_inc_vat_text' ); ?></span><?php }else if( $GLOBALS['ec_vat_added'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_excluding_vat_text' ); ?></span><?php }?></span></div>
					<?php echo wp_kses_post( wp_easycart_card_savings_html( $product, $wpec_card_price, array( 'class' => 'ec_product_you_save_quickview' ) ) ); /* 6.0.6: what the shopper saves under a reduced price */ }?>

					<div class="ec_product_quickview_content_description"><?php echo ( isset( $product->short_description ) && '' != $product->short_description ) ? wp_easycart_language( )->convert_text( nl2br( stripslashes( $product->short_description ) ) ) : ''; ?></div>
					<?php if( isset( $product->pricetiers[0] ) && count( $product->pricetiers[0] ) > 1 ){ ?>

					<ul class="ec_product_quickview_price_tier">
						<?php 
						foreach( $product->pricetiers as $pricetier ){
							$tier_price = $GLOBALS['currency']->get_currency_display( $pricetier[0] );
							$tier_quantity = $pricetier[1];
							?>

						<li><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_tier_buy' ); ?> <?php echo esc_attr( $tier_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_tier_buy_at' ); ?> <?php echo esc_attr( $tier_price ); ?></li>

						<?php } ?>
					</ul>
					<?php }?>
					<?php if( $product->handling_price > 0 ){ ?>
					<div class="ec_product_quickview_shipping_notice"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->handling_price ) ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice2' ); ?></div>
					<?php } ?>
					<div class="ec_product_quickview_content_add_to_cart_container">
						<?php if( apply_filters( 'wp_easycart_catalog_display', get_option( 'ec_option_display_as_catalog' ) ) ){
						// Show nothing

						}else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) && $GLOBALS['ec_user']->user_id != 0 ){ ?>
						<div class="ec_seasonal_mode ec_call_for_pricing"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price_no_access' ); ?></div>

						<?php }else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){ ?>
							<div class="ec_product_quickview_content_add_to_cart"><a href="<?php echo esc_attr( $product->account_page ); ?>"><?php echo ( esc_attr( $product->login_for_pricing_label ) != '' ) ? esc_attr( $product->login_for_pricing_label ) : wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price' ); ?></a></div>

						<?php }else if( $product->is_catalog_mode ){ ?>
						<div class="ec_seasonal_mode"><?php echo esc_attr( $product->catalog_mode_phrase ); ?></div>	

						<?php }else if( '' !== $product->sold_out_here( ) ){ /* 6.0.8: sold out where the shopper picks up */ ?>
						<div class="ec_out_of_stock ec_sold_out_here"><?php echo esc_html( $product->sold_out_here( ) ); ?></div>

						<?php }else if( $product->is_deconetwork ){ ?>
						<div class="ec_product_quickview_content_add_to_cart"><a href="<?php echo esc_attr( $product->get_deconetwork_link( ) ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_design_now' ); ?></a></div>

						<?php }else if( ( $product->in_stock( ) || $product->allow_backorders ) && ( $product->has_options( ) || $product->is_giftcard || $product->is_inquiry_mode || $product->is_donation || apply_filters( 'wp_easycart_product_force_select_options', false, $product->product_id ) ) ){ ?>
						<div class="ec_product_quickview_content_add_to_cart"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>"><?php echo ( function_exists( 'wp_easycart_booking_button_text' ) ? wp_easycart_booking_button_text( $product, wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ) : wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ); ?></a></div>

						<?php }else if( $product->in_stock( ) && $product->is_subscription_item ){ // && !class_exists( "ec_stripe" ) ){ ?>
						<div class="ec_product_quickview_content_add_to_cart"><a href="<?php echo esc_attr( $product->get_subscription_link( ) ); ?>"<?php do_action( 'wp_easycart_product_subscription_qv_button', $product ); ?>><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_sign_up_now' ); ?></a></div>

						<?php }else if( $product->in_stock( ) ){ ?>

						<div class="ec_details_option_row_error" id="ec_addtocart_quantity_exceeded_error_<?php echo esc_attr( $product->model_number ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity' ); ?></div>
						<div class="ec_details_option_row_error" id="ec_addtocart_quantity_minimum_error_<?php echo esc_attr( $product->model_number ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text1' ); ?> <?php echo esc_attr( $product->min_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text2' ); ?></div>

						<?php

						$show_add_to_cart_button = true;
						$show_add_to_cart_button = apply_filters( 'wp_easycart_product_show_add_to_cart_button', $show_add_to_cart_button, $product );

						if( $show_add_to_cart_button ){
						?>
						<table class="ec_product_quickview_content_quantity">
							<tr>
								<td>
									<input type="button" value="-" class="ec_minus" onclick="ec_minus_quantity( '<?php echo esc_attr( $product->model_number ); ?>', <?php echo esc_attr( $product->min_purchase_quantity ); ?> );" />
								</td>
								<td>
									<input type="number" value="<?php if( $product->min_purchase_quantity > 0 ){ echo esc_attr( $product->min_purchase_quantity ); }else{ echo '1'; } ?>" name="quantity" id="ec_quantity_<?php echo esc_attr( $product->model_number ); ?>" autocomplete="off" step="1" min="<?php if( $product->min_purchase_quantity > 0 ){ echo esc_attr( $product->min_purchase_quantity ); }else{ echo '1'; } ?>"<?php if( $product->show_stock_quantity || $product->max_purchase_quantity){ ?> max="<?php if( $product->max_purchase_quantity > 0 ){ echo esc_attr( $product->max_purchase_quantity ); }else{ echo esc_attr( $product->stock_quantity ); } ?>"<?php }?> class="ec_quantity" />
								</td>
								<td>
									<input type="button" value="+" class="ec_plus" onclick="ec_plus_quantity( '<?php echo esc_attr( $product->model_number ); ?>', <?php echo esc_attr( $product->show_stock_quantity ); ?>, <?php if( $product->max_purchase_quantity > 0 ){ echo esc_attr( $product->max_purchase_quantity ); }else if( $product->show_stock_quantity && ! $product->allow_backorders ){ echo esc_attr( $product->stock_quantity ); }else{ echo 1000000; } ?> );" />
								</td>
							</tr>
							<tr>
								<td colspan="3">
									<input type="button" value="<?php echo esc_attr( apply_filters( 'wp_easycart_product_details_add_to_cart_value', wp_easycart_language( )->get_text( 'product_details', 'product_details_add_to_cart' ), $product->product_id ) ); ?>" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
										echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, 'ec_quantity_' . $product->model_number ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
									}?> <?php do_action( 'wp_easycart_add_to_cart_click_before', $product->product_id ); ?> <?php
										if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
											echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( ucwords( strtolower( strip_tags( $product->title ) ) ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
										} ?> ec_add_to_cart( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', jQuery( document.getElementById( 'ec_quantity_<?php echo esc_attr( $product->model_number ); ?>' ) ).val( ), <?php echo esc_attr( $product->show_stock_quantity ); ?>, <?php echo esc_attr( $product->min_purchase_quantity ); ?>, <?php if( $product->max_purchase_quantity > 0 ){ echo esc_attr( $product->max_purchase_quantity ); } else if( $product->show_stock_quantity && ! $product->allow_backorders ){ echo esc_attr( $product->stock_quantity ); }else{ echo 1000000; } ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>' );" />

									 <?php if( ( $product->show_stock_quantity || $product->use_optionitem_quantity_tracking ) && get_option( 'ec_option_show_stock_quantity' ) ){ ?><div class="ec_details_stock_total"><span class="ec_details_stock_quantity" id="ec_quickview_stock_quantity_<?php echo esc_attr( $product->model_number ); ?>"><?php echo esc_attr( $product->stock_quantity ); ?></span> <?php echo wp_kses_post( wp_easycart_language( )->get_text( 'product_details', 'product_details_left_in_stock' ) ); ?></div><?php }?>

									<?php if( $product->min_purchase_quantity > 1 ){ ?><div class="ec_details_min_purchase_quantity"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text1' ); ?> <?php echo esc_attr( $product->min_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text2' ); ?></div><?php }?>

									<?php if( $product->max_purchase_quantity > 0 ){ ?><div class="ec_details_min_purchase_quantity"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity_text1' ); ?> <?php echo esc_attr( $product->max_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity_text2' ); ?></div><?php }?>

									<?php if( $product->handling_price > 0 ){ ?><div class="ec_details_handling_fee"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->handling_price ) ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice2' ); ?></div><?php }?>

								</td>
							 </tr>
						</table>
						<?php }?>

						<?php }else if( $product->allow_backorders ){ ?>
						<div class="ec_details_option_row_error" id="ec_addtocart_quantity_exceeded_error_<?php echo esc_attr( $product->model_number ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity' ); ?></div>
						<div class="ec_details_option_row_error" id="ec_addtocart_quantity_minimum_error_<?php echo esc_attr( $product->model_number ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text1' ); ?> <?php echo esc_attr( $product->min_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text2' ); ?></div>

						<?php

						$show_add_to_cart_button = true;
						$show_add_to_cart_button = apply_filters( 'wp_easycart_product_show_add_to_cart_button', $show_add_to_cart_button, $product );

						if( $show_add_to_cart_button ){
						?>
						<table class="ec_product_quickview_content_quantity">
							<tr>
								<td>
									<input type="button" value="-" class="ec_minus" onclick="ec_minus_quantity( '<?php echo esc_attr( $product->model_number ); ?>', <?php echo esc_attr( $product->min_purchase_quantity ); ?> );" />
								</td>
								<td>
									<input type="number" value="<?php if( $product->min_purchase_quantity > 0 ){ echo esc_attr( $product->min_purchase_quantity ); }else{ echo '1'; } ?>" name="quantity" id="ec_quantity_<?php echo esc_attr( $product->model_number ); ?>" autocomplete="off" step="1" min="<?php if( $product->min_purchase_quantity > 0 ){ echo esc_attr( $product->min_purchase_quantity ); }else{ echo '1'; } ?>"<?php if( $product->show_stock_quantity ){ ?> max="1000000"<?php }?> class="ec_quantity" />
								</td>
								<td>
									<input type="button" value="+" class="ec_plus" onclick="ec_plus_quantity( '<?php echo esc_attr( $product->model_number ); ?>', <?php echo esc_attr( $product->show_stock_quantity ); ?>, <?php if( $product->max_purchase_quantity > 0 ){ echo esc_attr( $product->max_purchase_quantity ); }else if(  $product->show_stock_quantity && ! $product->allow_backorders ){ echo esc_attr( $product->stock_quantity ); }else{ echo 1000000; } ?> );" />
								</td>
							</tr>
							<tr>
								<td colspan="3">
									<input type="button" value="BACKORDER" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
										echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, 'ec_quantity_' . $product->model_number ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
									}?> <?php
										if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
											echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( ucwords( strtolower( strip_tags( $product->title ) ) ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
										} ?> <?php echo ( get_option( 'ec_option_redirect_add_to_cart' ) ) ? 'return ec_add_to_cart_redirect' : 'ec_add_to_cart'; ?>( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', jQuery( document.getElementById( 'ec_quantity_<?php echo esc_attr( $product->model_number ); ?>' ) ).val( ), <?php echo esc_attr( $product->show_stock_quantity ); ?>, <?php echo esc_attr( $product->min_purchase_quantity ); ?>, <?php if( $product->max_purchase_quantity > 0 ){ echo esc_attr( $product->max_purchase_quantity ); } else if( $product->show_stock_quantity && ! $product->allow_backorders ) { echo esc_attr( $product->stock_quantity ); } else { echo 1000000; } ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>' );" />

									 <?php if( $product->show_stock_quantity || $product->use_optionitem_quantity_tracking ){ ?><div class="ec_details_stock_total"><span class="ec_details_stock_quantity" id="ec_quickview_stock_quantity_<?php echo esc_attr( $product->model_number ); ?>">Out of Stock<?php if( $product->backorder_fill_date != "" ){ ?> <?php echo wp_kses_post( wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_until' ) ); ?> <?php echo wp_easycart_escape_html( $product->backorder_fill_date ); ?><?php }?></span></div><?php }?>

									<?php if( $product->min_purchase_quantity > 1 ){ ?><div class="ec_details_min_purchase_quantity"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text1' ); ?> <?php echo esc_attr( $product->min_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_minimum_quantity_text2' ); ?></div><?php }?>

									<?php if( $product->max_purchase_quantity > 0 ){ ?><div class="ec_details_min_purchase_quantity"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity_text1' ); ?> <?php echo esc_attr( $product->max_purchase_quantity ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_maximum_quantity_text2' ); ?></div><?php }?>

									<?php if( $product->handling_price > 0 ){ ?><div class="ec_details_handling_fee"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice1' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->handling_price ) ); ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_handling_fee_notice2' ); ?></div><?php }?>

								</td>
							 </tr>
						</table>
						<?php }?>

						<?php }else{ ?>
						<div class="ec_out_of_stock"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?></div>
						<?php }?>

						<?php do_action( 'wp_easycart_after_quick_add_to_cart_button', $product ); ?>

					</div>
				</div>
				<div class="ec_product_quickview_close"><input type="button" onclick="ec_product_hide_quick_view_link( '<?php echo esc_attr( $product->model_number ); ?>' );" value="x"></div>
			</div>
		</div>
	</div>
</div>
<?php }  ?>

<?php ///// Admin editor /// ?>
<?php if( $admin_access ){ ?>
<div id="ec_product_editor_<?php echo esc_attr( $product->model_number ); ?>" class="ec_product_editor" data-changes-made="0" data-model-number="<?php echo esc_attr( $product->model_number ); ?>">
	<div>
		<div><strong>Image Hover Effect</strong></div><div><select class="no_wrap" name="ec_product_image_hover_type" id="ec_product_image_hover_type_<?php echo esc_attr( $product->model_number ); ?>" onchange="ec_admin_update_image_hover_effect( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->image_hover_type ); ?>"><option value="1"<?php if( $product->image_hover_type == '1' ){ echo ' selected="selected"'; }?>>Image Flip</option><option value="2"<?php if( $product->image_hover_type == '2' ){ echo ' selected="selected"'; }?>>Image Crossfade</option><option value="3"<?php if( $product->image_hover_type == '3' ){ echo ' selected="selected"'; }?>>Lighten</option><option value="5"<?php if( $product->image_hover_type == '5' ){ echo ' selected="selected"'; }?>>Image Grow</option><option value="6"<?php if( $product->image_hover_type == '6' ){ echo ' selected="selected"'; }?>>Image Shrink</option><option value="7"<?php if( $product->image_hover_type == '7' ){ echo ' selected="selected"'; }?>>Grey-Color</option><option value="8"<?php if( $product->image_hover_type == '8' ){ echo ' selected="selected"'; }?>>Brighten</option><option value="9"<?php if( $product->image_hover_type == '9' ){ echo ' selected="selected"'; }?>>Image Slide</option><option value="10"<?php if( $product->image_hover_type == '10' ){ echo ' selected="selected"'; }?>>FlipBook</option><option value="4"<?php if( $product->image_hover_type == '4' ){ echo ' selected="selected"'; }?>>No Effect</option></select></div>

		<div><strong>Image Effect</strong></div><div><select class="no_wrap" name="ec_product_image_effect_type" id="ec_product_image_effect_type_<?php echo esc_attr( $product->model_number ); ?>" onchange="ec_admin_update_image_effect_type( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->image_effect_type ); ?>"><option value="none"<?php if( $product->image_effect_type == "none" ){ echo ' selected="selected"'; }?>>None</option><option value="border"<?php if( $product->image_effect_type == "border" ){ echo ' selected="selected"'; }?>>Border</option><option value="shadow"<?php if( $product->image_effect_type == "shadow" ){ echo ' selected="selected"'; }?>>Shadow</option></select></div>

		<div><strong>Tag Type</strong></div><div><select class="no_wrap" name="ec_product_tag_type" id="ec_product_tag_type_<?php echo esc_attr( $product->model_number ); ?>" value="<?php echo esc_attr( $product->tag_type ); ?>" onchange="ec_admin_update_tag_type( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->tag_type ); ?>"><option value="0"<?php if( $product->tag_type == "0" ){ echo ' selected="selected"'; }?>>No Tag</option><option value="1"<?php if( $product->tag_type == "1" ){ echo ' selected="selected"'; }?>>Round Tag</option><option value="2"<?php if( $product->tag_type == "2" ){ echo ' selected="selected"'; }?>>Square Tag</option><option value="3"<?php if( $product->tag_type == "3" ){ echo ' selected="selected"'; }?>>Diagonal Tag</option><option value="4"<?php if( $product->tag_type == "4" ){ echo ' selected="selected"'; }?>>Classy Tag</option></select></div>

		<div><strong>Tag Text</strong></div><div><input type="text" name="ec_product_tag_text" id="ec_product_tag_text_<?php echo esc_attr( $product->model_number ); ?>" value="<?php echo esc_attr( $product->tag_text ); ?>" onkeypress="ec_admin_update_tag_text( '<?php echo esc_attr( $product->model_number ); ?>' );" onchange="ec_admin_update_tag_text( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->tag_text ); ?>" /></div>

		<div><span style="float:left; width:50%;"><strong>Tag Color</strong></span><span style="float:right; width:50%;"><strong>Tag Text Color</strong></span></div>

		<div class="ec_admin_product_color_selection"><span style="float:left; width:50%;"><input type="color" name="ec_product_tag_color" id="ec_product_tag_color_<?php echo esc_attr( $product->model_number ); ?>" value="<?php echo esc_attr( $product->tag_bg_color ); ?>" onchange="ec_admin_update_tag_color( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->tag_bg_color ); ?>" /></span><span style="float:right; width:50%;"><input type="color" name="ec_product_tag_text_color" id="ec_product_tag_text_color_<?php echo esc_attr( $product->model_number ); ?>" value="<?php echo esc_attr( $product->tag_text_color ); ?>" onchange="ec_admin_update_tag_color( '<?php echo esc_attr( $product->model_number ); ?>' );" data-default="<?php echo esc_attr( $product->tag_text_color ); ?>" /></span></div>

		<div><input type="submit" value="SAVE" onclick="ec_admin_save_product_display( '<?php echo esc_attr( $product->model_number ); ?>', '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-save-product-options' ) ); ?>' ); return false;" style="float:left; width:45%;" /><input type="submit" value="CANCEL" onclick="ec_admin_cancel_product_display( '<?php echo esc_attr( $product->model_number ); ?>' ); return false;" style="float:right; width:45%;" /></div>
	</div>
</div>

<a href="#" target="_blank" id="ec_product_editor_openclose_button_<?php echo esc_attr( $product->model_number ); ?>" class="ec_product_openclose" onclick="ec_product_editor_openclose( '<?php echo esc_attr( $product->model_number ); ?>' ); return false;"><div class="dashicons dashicons-admin-generic"></div></a>

<?php } // Close Admin Editor /// ?>

<?php ///////TAGS CODE//////// ?>
<?php if( $admin_access || $product->tag_type == 1 ){ ?>
	<span class="ec_tag1" style="color:<?php echo esc_attr( $product->tag_text_color ); ?>; background: <?php echo esc_attr( $product->tag_bg_color ); ?> !important;<?php if( $product->tag_type != 1 ){ ?> display:none;<?php }?>"><?php echo wp_easycart_language( )->convert_text( $product->tag_text ); ?></span>
<?php }?>

<?php if( $admin_access || $product->tag_type == 2 ){ ?>
	<div class="ec_tag2"<?php if( $product->tag_type != 2 ){ ?> style="display:none;"<?php }?>><span style="background: none repeat scroll 0 0 <?php echo esc_attr( $product->tag_bg_color ); ?>; color: <?php echo esc_attr( $product->tag_text_color ); ?>;"><?php echo wp_easycart_language( )->convert_text( $product->tag_text ); ?></span></div>
<?php }?>

<?php if( $admin_access || $product->tag_type == 3 ){ ?>
	<div class="ec_tag3" style="border-bottom-color:<?php echo esc_attr( $product->tag_bg_color ); ?>; color:<?php echo esc_attr( $product->tag_text_color ); ?>;<?php if( $product->tag_type != 3 ){ ?> display:none;<?php }?>"><span style="background-color:<?php echo esc_attr( $product->tag_bg_color ); ?>;"><?php echo wp_easycart_language( )->convert_text( $product->tag_text ); ?></span></div>
<?php }?>

<?php if( $admin_access || $product->tag_type == 4 ){ ?>
	<div class="ec_tag4"<?php if( $product->tag_type != 4 ){ ?> style="display:none;"<?php }?>><span style="color: <?php echo esc_attr( $product->tag_text_color ); ?>;"><?php echo wp_easycart_language( )->convert_text( $product->tag_text ); ?></span></div>
<?php }?>

	<div style="padding:0px; margin:auto; vertical-align:middle;<?php if( $product_type == 0 ){ ?> display:none;<?php }?><?php if( isset( $product_rounded_corners ) && $product_rounded_corners ){ 
					echo 'border-top-left-radius:' . esc_attr( ( isset( $product_rounded_corners_tl ) ) ? ( (int) $product_rounded_corners_tl ) . 'px' : '0px' ) . ' !important;';
					echo 'border-top-right-radius:' . esc_attr( ( isset( $product_rounded_corners_tr ) ) ? ( (int) $product_rounded_corners_tr ) . 'px' : '0px' ) . ' !important;';
				}?>" class="ec_product_type<?php echo esc_attr( $product_type ); ?><?php echo esc_attr( ( get_option( 'ec_option_pickup_enable_locations' ) && get_option( 'ec_option_pickup_location_select_enabled' ) && 3 == get_option( 'ec_option_pickup_location_unavailable' ) && ! $product->at_current_location() ) ? ' ec_product_unavailable' : '' ); ?><?php echo ( '' !== $product->sold_out_here( ) ) ? ' ec_product_sold_out_here' : ''; ?>" id="ec_product_image_<?php echo esc_attr( $product->model_number ); ?>">

		<?php ///////////////// IMAGE HOLDER///////////// ?>
		<div id="ec_product_image_effect_<?php echo esc_attr( $product->model_number ); ?>" class="ec_image_container_<?php echo esc_attr( $product->image_effect_type ); ?> ec_dynamic_image_height<?php if( $dynamic_image_sizing ){ ?> dynamic_height_rule<?php }?>"<?php echo ( isset( $product_rounded_corners ) && $product_rounded_corners ) ? ' style="border-radius:0px;"' : ''; ?>>
			<?php do_action( 'wp_easycart_product_image_holder_pre', $product ); ?>
			<a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>" class="ec_image_link_cover"><span class="wpec-visually-hide"><?php echo esc_attr( strip_tags( $product->title ) ); ?></span></a>

			<?php ///////////////// IMAGE OPTIONS /////////////////////// ?>
			<?php
			$image_types = array( '', 'ec_flip_container', 'ec_fade_container', 'ec_single_fade_container', 'ec_single_none_container', 'ec_single_grow_container', 'ec_single_shrink_container', 'ec_single_btw_container', 'ec_single_brighten_container', 'ec_slide_container', 'ec_flipbook' );
			?>
			<div class="ec_product_image_display_type <?php if( $product->image_hover_type > 0 && $product->image_hover_type < 11 ){ echo esc_attr( $image_types[ $product->image_hover_type ] ); }else{ echo esc_attr( $image_types[4] ); } ?> ec_dynamic_image_height<?php if( $dynamic_image_sizing ){ ?> dynamic_height_rule<?php }?>"<?php if( $admin_access || $product->image_hover_type == 10 ){ ?> data-image-list="<?php if( $product->images->use_optionitem_images ){ 
						$optionitem_id_array = array( );
						if( $product->use_advanced_optionset ) {
							if( count( $product->advanced_optionsets ) > 0 ) {
								$optionitems = $product->get_advanced_optionitems( $product->advanced_optionsets[0]->option_id );
								foreach( $optionitems as $optionitem ) {
									$optionitem_id_array[] = $optionitem->optionitem_id;
								}
							}
						} else {
							foreach( $product->options->optionset1->optionset as $optionitem ){
								$optionitem_id_array[] = $optionitem->optionitem_id;
							}
						}
						$image_count = 0;
						for( $i=0; $i<count( $product->images->imageset ); $i++ ){
							if( $product->images->imageset[$i]->optionitem_id == 0 || in_array( $product->images->imageset[$i]->optionitem_id, $optionitem_id_array ) ){
								if( $image_count > 0 ){ 
									echo ",";
								}
								if( is_array( $product->images->imageset[$i]->product_images ) && count( $product->images->imageset[$i]->product_images ) > 0 ) {
									if( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image1, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image1, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image1 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics1/" . $product->images->imageset[$i]->image1, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image2, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image2, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image2 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics2/" . $product->images->imageset[$i]->image2, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image3, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image3, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image3 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics3/" . $product->images->imageset[$i]->image3, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image4, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image4, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image4 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics4/" . $product->images->imageset[$i]->image4, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
										if ( substr( $product->images->imageset[$i]->image5, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image5, 0, 8 ) == 'https://' ){
											echo esc_attr( $product->images->imageset[$i]->image5 );
										} else {
											echo esc_attr( plugins_url( "/wp-easycart-data/products/pics5/" . $product->images->imageset[$i]->image5, EC_PLUGIN_DATA_DIRECTORY ) );
										}
									} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										echo esc_attr( substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) );
									} else if( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
										$video_arr = explode( ':::', $video_str );
										if ( count( $video_arr ) >= 2 ) {
											echo esc_attr( $video_arr[1] );
										} else {
											if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
												echo esc_attr( get_option( 'ec_option_product_image_default' ) );
											} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
												echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
											} else {
												echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
											}
										}
									} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
										$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
										$youtube_video_arr = explode( ':::', $youtube_video_str );
										if ( count( $youtube_video_arr ) >= 2 ) {
											echo esc_attr( $youtube_video_arr[1] );
										} else {
											if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
												echo esc_attr( get_option( 'ec_option_product_image_default' ) );
											} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
												echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
											} else {
												echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
											}
										}
									} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
										$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
										$vimeo_video_arr = explode( ':::', $vimeo_video_str );
										if ( count( $vimeo_video_arr ) >= 2 ) {
											echo esc_attr( $vimeo_video_arr[1] );
										} else {
											if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
												echo esc_attr( get_option( 'ec_option_product_image_default' ) );
											} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
												echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
											} else {
												echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
											}
										}
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], 'large' );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
									$image_count++;
								} else if ( '' != $product->images->imageset[$i]->image1 ) {
									if( substr( $product->images->imageset[$i]->image1, 0, 7 ) == 'http://' || substr( $product->images->imageset[$i]->image1, 0, 8 ) == 'https://' ){
										echo esc_attr( $product->images->imageset[$i]->image1 );
									}else{
										echo esc_attr( plugins_url( "/wp-easycart-data/products/pics1/" . $product->images->imageset[$i]->image1, EC_PLUGIN_DATA_DIRECTORY ) );
									}
									$image_count++;
								}
							}
						}
						if ( 0 == $image_count ) {
							echo esc_attr( $product->get_first_image_url( ) );
						}
					}else{ 
						if( count( $product->images->product_images ) > 0 ) {
							for( $i=0; $i<count( $product->images->product_images ); $i++ ) {
								if( $i > 0 ) {
									echo ',';
								}
								if ( 'image1' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_first_image_url( ) );
								} else if( 'image2' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_second_image_url( ) );
								} else if( 'image3' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_third_image_url( ) );
								} else if( 'image4' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_fourth_image_url( ) );
								} else if( 'image5' == $product->images->product_images[$i] ) {
									echo esc_attr( $product->get_fifth_image_url( ) );
								} else if( 'image:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									echo esc_attr( substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 ) );
								} else if( 'video:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									$video_str = substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 );
									$video_arr = explode( ':::', $video_str );
									if ( count( $video_arr ) >= 2 ) {
										echo esc_attr( $video_arr[1] );
									} else {
										if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
											echo esc_attr( get_option( 'ec_option_product_image_default' ) );
										} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
											echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
										} else {
											echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
										}
									}
								} else if( 'youtube:' == substr( $product->images->product_images[$i], 0, 8 ) ) {
									$youtube_video_str = substr( $product->images->product_images[$i], 8, strlen( $product->images->product_images[$i] ) - 8 );
									$youtube_video_arr = explode( ':::', $youtube_video_str );
									if ( count( $youtube_video_arr ) >= 2 ) {
										echo esc_attr( $youtube_video_arr[1] );
									} else {
										if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
											echo esc_attr( get_option( 'ec_option_product_image_default' ) );
										} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
											echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
										} else {
											echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
										}
									}
								} else if( 'vimeo:' == substr( $product->images->product_images[$i], 0, 6 ) ) {
									$vimeo_video_str = substr( $product->images->product_images[$i], 6, strlen( $product->images->product_images[$i] ) - 6 );
									$vimeo_video_arr = explode( ':::', $vimeo_video_str );
									if ( count( $vimeo_video_arr ) >= 2 ) {
										echo esc_attr( $vimeo_video_arr[1] );
									} else {
										if ( get_option( 'ec_option_product_image_default' ) && '' != get_option( 'ec_option_product_image_default' ) ) {
											echo esc_attr( get_option( 'ec_option_product_image_default' ) );
										} else if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) && !is_dir( EC_PLUGIN_DATA_DIRECTORY . '/design/themes/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
											echo esc_attr( plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY ) );
										} else {
											echo esc_attr( plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY ) );
										}
									}
								} else {
									$product_image_media = wp_get_attachment_image_src( $product->images->product_images[$i], 'large' );
									if ( isset( $product_image_media[0] ) ) {
										echo esc_attr( $product_image_media[0] );
									}
								}
							}
						} else { 
							echo esc_attr( $product->get_first_image_url( ) );
							if( trim( $product->images->image2 ) != "" ){ 
								if( substr( $product->images->image2, 0, 7 ) == 'http://' || substr( $product->images->image2, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image2 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics2/" . $product->images->image2, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							} 
							if( trim( $product->images->image3 ) != "" ){ 
								if( substr( $product->images->image3, 0, 7 ) == 'http://' || substr( $product->images->image3, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image3 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics3/" . $product->images->image3, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							}
							if( trim( $product->images->image4 ) != "" ){ 
								if( substr( $product->images->image4, 0, 7 ) == 'http://' || substr( $product->images->image4, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image4 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics4/" . $product->images->image4, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							} 
							if( trim( $product->images->image5 ) != "" ){ 
								if( substr( $product->images->image5, 0, 7 ) == 'http://' || substr( $product->images->image5, 0, 8 ) == 'https://' ){
									echo "," . esc_attr( $product->images->image5 );
								}else{
									echo "," . esc_attr( plugins_url( "/wp-easycart-data/products/pics5/" . $product->images->image5, EC_PLUGIN_DATA_DIRECTORY ) ); 
								}
							}
						}
					} ?>"<?php }?>>

				<?php if( $admin_access || $product->image_hover_type == 10 ){ ?>
				<div class="ec_flipbook_left">&#65513;</div>
				<div class="ec_flipbook_right">&#65515;</div>
				<img src="<?php 
					if ( $product->use_optionitem_images ) {
						$first_image_found = false;
						if ( $first_optionitem_id ) {
							for ( $i = 0; $i < count( $product->images->imageset ); $i++ ) {
								if ( ! $first_image_found && ( (int) $product->images->imageset[$i]->optionitem_id == 0 || (int) $product->images->imageset[$i]->optionitem_id == (int) $first_optionitem_id ) ) {
									if ( count( $product->images->imageset[$i]->product_images ) > 0 ) {
										if ( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
											$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
											$video_arr = explode( ':::', $video_str );
											if ( count( $video_arr ) >= 2 ) {
												echo esc_attr( $video_arr[1] );
												$first_image_found = true;
											}
										} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
											$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
											$youtube_video_arr = explode( ':::', $youtube_video_str );
											if ( count( $youtube_video_arr ) >= 2 ) {
												echo esc_attr( $youtube_video_arr[1] );
												$first_image_found = true;
											}
										} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
											$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
											$vimeo_video_arr = explode( ':::', $vimeo_video_str );
											if ( count( $vimeo_video_arr ) >= 2 ) {
												echo esc_attr( $vimeo_video_arr[1] );
												$first_image_found = true;
											}
										} else { 
											if ( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
												echo esc_attr( $product->get_first_image_url( ) );
												$first_image_found = true;
											} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
												echo esc_attr( $product->get_second_image_url( ) );
												$first_image_found = true;
											} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
												echo esc_attr( $product->get_third_image_url( ) );
												$first_image_found = true;
											} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
												echo esc_attr( $product->get_fourth_image_url( ) );
												$first_image_found = true;
											} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
												echo esc_attr( $product->get_fifth_image_url( ) );
												$first_image_found = true;
											} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) ) );
												$first_image_found = true;
											} else {
												$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
												if( $product_image_media && isset( $product_image_media[0] ) ) {
													echo esc_attr( $product_image_media[0] );
													$first_image_found = true;
												}
											}
										}
									} else {
										if ( (int) $product->images->imageset[$i]->optionitem_id != 0 ) {
											echo esc_attr( $product->get_first_image_url( ) );
											$first_image_found = true;
										}
									}
								}
							}
						}
						if ( ! $first_image_found ) {
							echo esc_attr( $product->get_first_image_url( ) );
						}
					} else { // Close check for option item images
						if( count( $product->images->product_images ) > 0  && 'video:' == substr( $product->images->product_images[0], 0, 6 ) ) {
							$video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
							$video_arr = explode( ':::', $video_str );
							if ( count( $video_arr ) >= 2 ) {
								echo esc_attr( $video_arr[1] );
							}
						} else if( count( $product->images->product_images ) > 0  && 'youtube:' == substr( $product->images->product_images[0], 0, 8 ) ) {
							$youtube_video_str = substr( $product->images->product_images[0], 8, strlen( $product->images->product_images[0] ) - 8 );
							$youtube_video_arr = explode( ':::', $youtube_video_str );
							if ( count( $youtube_video_arr ) >= 2 ) {
								echo esc_attr( $youtube_video_arr[1] );
							}
						} else if( count( $product->images->product_images ) > 0  && 'vimeo:' == substr( $product->images->product_images[0], 0, 6 ) ) {
							$vimeo_video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
							$vimeo_video_arr = explode( ':::', $vimeo_video_str );
							if ( count( $vimeo_video_arr ) >= 2 ) {
								echo esc_attr( $vimeo_video_arr[1] );
							}
						} else {
							if( count( $product->images->product_images ) > 0 ) { 
								if ( 'image1' == $product->images->product_images[0] ) {
									echo esc_attr( $product->get_first_image_url( ) );
								} else if( 'image2' == $product->images->product_images[0] ) {
									echo esc_attr( $product->get_second_image_url( ) );
								} else if( 'image3' == $product->images->product_images[0] ) {
									echo esc_attr( $product->get_third_image_url( ) );
								} else if( 'image4' == $product->images->product_images[0] ) {
									echo esc_attr( $product->get_fourth_image_url( ) );
								} else if( 'image5' == $product->images->product_images[0] ) {
									echo esc_attr( $product->get_fifth_image_url( ) );
								} else if( 'image:' == substr( $product->images->product_images[0], 0, 6 ) ) {
									echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 ) ) );
								} else {
									$product_image_media = wp_get_attachment_image_src( $product->images->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
									if( $product_image_media && isset( $product_image_media[0] ) ) {
										echo esc_attr( $product_image_media[0] );
									}
								}
							} else { 
								echo esc_attr( $product->get_first_image_url( ) );
							}
						} // close check for video
					} // close check for option item images ?>" alt="<?php echo esc_attr( strip_tags( $product->title ) ); ?>" class="ec_flipbook_image skip-lazy" />
				<?php }?>

				<?php if( $admin_access || $product->image_hover_type != 10 ){ ?>
				<div class="ec_dynamic_image_height ec_product_image_container <?php if( $dynamic_image_sizing ){ ?> dynamic_height_rule<?php }?>"<?php if( isset( $product_rounded_corners ) && $product_rounded_corners ){ 
					echo 'style="';
					echo 'border-top-left-radius:' . esc_attr( ( isset( $product_rounded_corners_tl ) ) ? ( (int) $product_rounded_corners_tl ) . 'px' : '0px' ) . ' !important;';
					echo 'border-top-right-radius:' . esc_attr( ( isset( $product_rounded_corners_tr ) ) ? ( (int) $product_rounded_corners_tr ) . 'px' : '0px' ) . ' !important;';
					echo 'border-bottom-left-radius:' . esc_attr( ( isset( $product_rounded_corners_bl ) ) ? ( (int) $product_rounded_corners_bl ) . 'px' : '0px' ) . ' !important;';
					echo 'border-bottom-right-radius:' . esc_attr( ( isset( $product_rounded_corners_br ) ) ? ( (int) $product_rounded_corners_br ) . 'px' : '0px' ) . ' !important;';
					echo '"';
				}?>>

					<?php if( $admin_access || $product->image_hover_type == 9 ){ ?>
					<?php ob_start(); 
						if ( $product->use_optionitem_images ) {
							$first_image_found = false;
							if ( $first_optionitem_id ) {
								for ( $i = 0; $i < count( $product->images->imageset ); $i++ ) {
									if ( ! $first_image_found && ( (int) $product->images->imageset[$i]->optionitem_id == 0 || (int) $product->images->imageset[$i]->optionitem_id == (int) $first_optionitem_id ) ) {
										if( count( $product->images->imageset[$i]->product_images ) > 0 ) {
											if ( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$video_arr = explode( ':::', $video_str );
												if ( count( $video_arr ) >= 2 ) {
													echo esc_attr( $video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
												$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
												$youtube_video_arr = explode( ':::', $youtube_video_str );
												if ( count( $youtube_video_arr ) >= 2 ) {
													echo esc_attr( $youtube_video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$vimeo_video_arr = explode( ':::', $vimeo_video_str );
												if ( count( $vimeo_video_arr ) >= 2 ) {
													echo esc_attr( $vimeo_video_arr[1] );
													$first_image_found = true;
												}
											} else { 
												if ( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_first_image_url( ) );
													$first_image_found = true;
												} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_second_image_url( ) );
													$first_image_found = true;
												} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_third_image_url( ) );
													$first_image_found = true;
												} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fourth_image_url( ) );
													$first_image_found = true;
												} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fifth_image_url( ) );
													$first_image_found = true;
												} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
													echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) ) );
													$first_image_found = true;
												} else {
													$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
													if( $product_image_media && isset( $product_image_media[0] ) ) {
														echo esc_attr( $product_image_media[0] );
														$first_image_found = true;
													}
												}
											}
										} else {
											if ( (int) $product->images->imageset[$i]->optionitem_id != 0 ) {
												echo esc_attr( $product->get_first_image_url( ) );
												$first_image_found = true;
											}
										}
									}
								}
							}
							if ( ! $first_image_found ) {
								echo esc_attr( $product->get_first_image_url( ) );
							}
						} else { // Close check for option item images
							if( count( $product->images->product_images ) > 0  && 'video:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$video_arr = explode( ':::', $video_str );
								if ( count( $video_arr ) >= 2 ) {
									echo esc_attr( $video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'youtube:' == substr( $product->images->product_images[0], 0, 8 ) ) {
								$youtube_video_str = substr( $product->images->product_images[0], 8, strlen( $product->images->product_images[0] ) - 8 );
								$youtube_video_arr = explode( ':::', $youtube_video_str );
								if ( count( $youtube_video_arr ) >= 2 ) {
									echo esc_attr( $youtube_video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'vimeo:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$vimeo_video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$vimeo_video_arr = explode( ':::', $vimeo_video_str );
								if ( count( $vimeo_video_arr ) >= 2 ) {
									echo esc_attr( $vimeo_video_arr[1] );
								}
							} else {
								if( count( $product->images->product_images ) > 0 ) { 
									if ( 'image1' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_first_image_url( ) );
									} else if( 'image2' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_second_image_url( ) );
									} else if( 'image3' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_third_image_url( ) );
									} else if( 'image4' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fourth_image_url( ) );
									} else if( 'image5' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fifth_image_url( ) );
									} else if( 'image:' == substr( $product->images->product_images[0], 0, 6 ) ) {
										echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 ) ) );
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
								} else { 
									echo esc_attr( $product->get_first_image_url( ) );
								}
							} // close check for video
						} // close check for option item images
						$wpec_card_photo = ob_get_clean(); ?><img<?php wp_easycart_product_photos::print_card( $wpec_card_photo, false ); ?> class="ec_image_auto_sizer skip-lazy" alt="<?php echo esc_attr( strip_tags( $product->title ) ); ?>" />
					<?php }?>

					<div class="ec_dynamic_image_height ec_product_image_1 <?php if( $dynamic_image_sizing ){ ?> dynamic_height_rule<?php }?>"><?php ob_start(); 
						if ( $product->use_optionitem_images ) {
							$first_image_found = false;
							if ( $first_optionitem_id ) {
								for ( $i = 0; $i < count( $product->images->imageset ); $i++ ) {
									if ( ! $first_image_found && ( (int) $product->images->imageset[$i]->optionitem_id == 0 || (int) $product->images->imageset[$i]->optionitem_id == (int) $first_optionitem_id ) ) {
										if( count( $product->images->imageset[$i]->product_images ) > 0 ) {
											if( 'video:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$video_arr = explode( ':::', $video_str );
												if ( count( $video_arr ) >= 2 ) {
													echo esc_attr( $video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[0], 0, 8 ) ) {
												$youtube_video_str = substr( $product->images->imageset[$i]->product_images[0], 8, strlen( $product->images->imageset[$i]->product_images[0] ) - 8 );
												$youtube_video_arr = explode( ':::', $youtube_video_str );
												if ( count( $youtube_video_arr ) >= 2 ) {
													echo esc_attr( $youtube_video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
												$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 );
												$vimeo_video_arr = explode( ':::', $vimeo_video_str );
												if ( count( $vimeo_video_arr ) >= 2 ) {
													echo esc_attr( $vimeo_video_arr[1] );
													$first_image_found = true;
												}
											} else { 
												if ( 'image1' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_first_image_url( ) );
													$first_image_found = true;
												} else if( 'image2' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_second_image_url( ) );
													$first_image_found = true;
												} else if( 'image3' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_third_image_url( ) );
													$first_image_found = true;
												} else if( 'image4' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fourth_image_url( ) );
													$first_image_found = true;
												} else if( 'image5' == $product->images->imageset[$i]->product_images[0] ) {
													echo esc_attr( $product->get_fifth_image_url( ) );
													$first_image_found = true;
												} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[0], 0, 6 ) ) {
													echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->imageset[$i]->product_images[0], 6, strlen( $product->images->imageset[$i]->product_images[0] ) - 6 ) ) );
													$first_image_found = true;
												} else {
													$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
													if( $product_image_media && isset( $product_image_media[0] ) ) {
														echo esc_attr( $product_image_media[0] );
														$first_image_found = true;
													}
												}
											}
										} else {
											if ( (int) $product->images->imageset[$i]->optionitem_id != 0 ) {
												echo esc_attr( $product->get_first_image_url( ) );
												$first_image_found = true;
											}
										}
									}
								}
							}
							if ( ! $first_image_found ) {
								echo esc_attr( $product->get_first_image_url( ) );
							}
						} else { // Close check for option item images
							if( count( $product->images->product_images ) > 0  && 'video:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$video_arr = explode( ':::', $video_str );
								if ( count( $video_arr ) >= 2 ) {
									echo esc_attr( $video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'youtube:' == substr( $product->images->product_images[0], 0, 8 ) ) {
								$youtube_video_str = substr( $product->images->product_images[0], 8, strlen( $product->images->product_images[0] ) - 8 );
								$youtube_video_arr = explode( ':::', $youtube_video_str );
								if ( count( $youtube_video_arr ) >= 2 ) {
									echo esc_attr( $youtube_video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 0  && 'vimeo:' == substr( $product->images->product_images[0], 0, 6 ) ) {
								$vimeo_video_str = substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 );
								$vimeo_video_arr = explode( ':::', $vimeo_video_str );
								if ( count( $vimeo_video_arr ) >= 2 ) {
									echo esc_attr( $vimeo_video_arr[1] );
								}
							} else {
								if( count( $product->images->product_images ) > 0 ) { 
									if ( 'image1' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_first_image_url( ) );
									} else if( 'image2' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_second_image_url( ) );
									} else if( 'image3' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_third_image_url( ) );
									} else if( 'image4' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fourth_image_url( ) );
									} else if( 'image5' == $product->images->product_images[0] ) {
										echo esc_attr( $product->get_fifth_image_url( ) );
									} else if( 'image:' == substr( $product->images->product_images[0], 0, 6 ) ) {
										echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->product_images[0], 6, strlen( $product->images->product_images[0] ) - 6 ) ) );
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->product_images[0], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
								} else { 
									echo esc_attr( $product->get_first_image_url( ) );
								}
							} // close check for video
						} // close check for option item images
						$wpec_card_photo = ob_get_clean(); ?><img<?php wp_easycart_product_photos::print_card( $wpec_card_photo, true ); ?> alt="<?php echo esc_attr( strip_tags( $product->title ) ); ?>" class="skip-lazy" /></div>

					<?php if( $admin_access || $product->image_hover_type == 1 || $product->image_hover_type == 2 || $product->image_hover_type == 9 ){ ?>
					<div class="ec_dynamic_image_height ec_product_image_2 <?php if( $dynamic_image_sizing ){ ?> dynamic_height_rule<?php }?>"><?php ob_start(); 
						if( $product->use_optionitem_images ){
							$first_image_found = false;
							if( $first_optionitem_id ) {
								for( $i=0; $i<count( $product->images->imageset ); $i++ ){
									if( ! $first_image_found && ( (int) $product->images->imageset[$i]->optionitem_id == 0 || (int) $product->images->imageset[$i]->optionitem_id == (int) $first_optionitem_id ) ){
										if( count( $product->images->imageset[$i]->product_images ) > 1 ) {
											if( 'video:' == substr( $product->images->imageset[$i]->product_images[1], 0, 6 ) ) {
												$video_str = substr( $product->images->imageset[$i]->product_images[1], 6, strlen( $product->images->imageset[$i]->product_images[1] ) - 6 );
												$video_arr = explode( ':::', $video_str );
												if ( count( $video_arr ) >= 2 ) {
													echo esc_attr( $video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'youtube:' == substr( $product->images->imageset[$i]->product_images[1], 0, 8 ) ) {
												$youtube_video_str = substr( $product->images->imageset[$i]->product_images[1], 8, strlen( $product->images->imageset[$i]->product_images[1] ) - 8 );
												$youtube_video_arr = explode( ':::', $youtube_video_str );
												if ( count( $youtube_video_arr ) >= 2 ) {
													echo esc_attr( $youtube_video_arr[1] );
													$first_image_found = true;
												}
											} else if( 'vimeo:' == substr( $product->images->imageset[$i]->product_images[1], 0, 6 ) ) {
												$vimeo_video_str = substr( $product->images->imageset[$i]->product_images[1], 6, strlen( $product->images->imageset[$i]->product_images[1] ) - 6 );
												$vimeo_video_arr = explode( ':::', $vimeo_video_str );
												if ( count( $vimeo_video_arr ) >= 2 ) {
													echo esc_attr( $vimeo_video_arr[1] );
													$first_image_found = true;
												}
											} else { 
												if ( 'image1' == $product->images->imageset[$i]->product_images[1] ) {
													echo esc_attr( $product->get_first_image_url( ) );
													$first_image_found = true;
												} else if( 'image2' == $product->images->imageset[$i]->product_images[1] ) {
													echo esc_attr( $product->get_second_image_url( ) );
													$first_image_found = true;
												} else if( 'image3' == $product->images->imageset[$i]->product_images[1] ) {
													echo esc_attr( $product->get_third_image_url( ) );
													$first_image_found = true;
												} else if( 'image4' == $product->images->imageset[$i]->product_images[1] ) {
													echo esc_attr( $product->get_fourth_image_url( ) );
													$first_image_found = true;
												} else if( 'image5' == $product->images->imageset[$i]->product_images[1] ) {
													echo esc_attr( $product->get_fifth_image_url( ) );
													$first_image_found = true;
												} else if( 'image:' == substr( $product->images->imageset[$i]->product_images[1], 0, 6 ) ) {
													echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->imageset[$i]->product_images[1], 6, strlen( $product->images->imageset[$i]->product_images[1] ) - 6 ) ) );
													$first_image_found = true;
												} else {
													$product_image_media = wp_get_attachment_image_src( $product->images->imageset[$i]->product_images[1], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
													if( $product_image_media && isset( $product_image_media[0] ) ) {
														echo esc_attr( $product_image_media[0] );
														$first_image_found = true;
													}
												}
											}
										} else {
											if ( (int) $product->images->imageset[$i]->optionitem_id != 0 ) {
												echo esc_attr( $product->get_second_image_url( ) );
												$first_image_found = true;
											}
										}
									}
								}
							}
							if ( ! $first_image_found ) {
								echo esc_attr( $product->get_first_image_url( ) );
							}
						} else { // Close check for option item images
							if( count( $product->images->product_images ) > 1  && 'video:' == substr( $product->images->product_images[1], 0, 6 ) ) {
								$video_str = substr( $product->images->product_images[1], 6, strlen( $product->images->product_images[1] ) - 6 );
								$video_arr = explode( ':::', $video_str );
								if ( count( $video_arr ) >= 2 ) {
									echo esc_attr( $video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 1  && 'youtube:' == substr( $product->images->product_images[1], 0, 8 ) ) {
								$youtube_video_str = substr( $product->images->product_images[1], 8, strlen( $product->images->product_images[1] ) - 8 );
								$youtube_video_arr = explode( ':::', $youtube_video_str );
								if ( count( $youtube_video_arr ) >= 2 ) {
									echo esc_attr( $youtube_video_arr[1] );
								}
							} else if( count( $product->images->product_images ) > 1  && 'vimeo:' == substr( $product->images->product_images[1], 0, 6 ) ) {
								$vimeo_video_str = substr( $product->images->product_images[1], 6, strlen( $product->images->product_images[1] ) - 6 );
								$vimeo_video_arr = explode( ':::', $vimeo_video_str );
								if ( count( $vimeo_video_arr ) >= 2 ) {
									echo esc_attr( $vimeo_video_arr[1] );
								}
							} else {
								if( count( $product->images->product_images ) > 1 ) { 
									if ( 'image1' == $product->images->product_images[1] ) {
										echo esc_attr( $product->get_first_image_url( ) );
									} else if( 'image2' == $product->images->product_images[1] ) {
										echo esc_attr( $product->get_second_image_url( ) );
									} else if( 'image3' == $product->images->product_images[1] ) {
										echo esc_attr( $product->get_third_image_url( ) );
									} else if( 'image4' == $product->images->product_images[1] ) {
										echo esc_attr( $product->get_fourth_image_url( ) );
									} else if( 'image5' == $product->images->product_images[1] ) {
										echo esc_attr( $product->get_fifth_image_url( ) );
									} else if( 'image:' == substr( $product->images->product_images[1], 0, 6 ) ) {
										echo esc_attr( apply_filters('wp_easycart_product_details_image_url_type', substr( $product->images->product_images[1], 6, strlen( $product->images->product_images[1] ) - 6 ) ) );
									} else {
										$product_image_media = wp_get_attachment_image_src( $product->images->product_images[1], apply_filters( 'wp_easycart_product_details_full_size', 'large' ) );
										if( $product_image_media && isset( $product_image_media[0] ) ) {
											echo esc_attr( $product_image_media[0] );
										}
									}
								} else { 
									echo esc_attr( $product->get_second_image_url( ) );
								}
							} // close check for video
						} // close check for option item images
						$wpec_card_photo = ob_get_clean(); ?><img<?php wp_easycart_product_photos::print_card( $wpec_card_photo, false ); ?> alt="<?php echo esc_attr( strip_tags( $product->title ) ); ?>" class="skip-lazy" /></div>
					<?php }?>

				</div>
				<?php }?>
			</div>
			<?php do_action( 'wp_easycart_product_image_holder_post', $product ); ?>
		</div>

		<?php /////// START CONTENT AREA //// ?>
		<div class="ec_product_meta_type6">
			<?php if( in_array( 'title', $visible_options ) ){ ?>
			<h3 class="ec_product_title<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_title_align_' . esc_attr( $product_align ) : ''; ?>"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>" class="ec_image_link_cover"><?php echo wp_easycart_escape_html( $product->title ); ?></a></h3>
			<?php } ?>
			<?php do_action( 'wpeasycart_after_product_title', $product ); ?>
			<?php if( $show_rating && $product->get_rating( ) > 0 ){ 
				$average = $product->get_rating( );
			?>
				<?php if( in_array( 'rating', $visible_options ) ){ ?>
				<div class="ec_product_stars<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_rating_align_' . esc_attr( $product_align ) : ''; ?>" title="Rated <?php echo number_format( floatval( $average ), 2 ); ?> out of 5"><span><?php $product->display_product_stars( ); ?></span></div>
				<?php }?>
			<?php }?>
			<?php if( in_array( 'price', $visible_options ) ){ ?>
				<?php if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){
					  // No Pricing

				  }else if( ( $product->is_catalog_mode && get_option( 'ec_option_hide_price_seasonal' ) ) || 
					  ( $product->is_inquiry_mode && get_option( 'ec_option_hide_price_inquiry' ) ) ){ // don't show price

				  }else if( $product->show_custom_price_range ){ ?>
					<div class="ec_price_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_price_align_' . esc_attr( $product_align ) : ''; ?>">
						<?php if( $product->list_price > 0 ){ ?>
							<span class="ec_list_price"><?php 

									$list_price = $GLOBALS['currency']->get_currency_display( $product->list_price );
									$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $product->list_price );
									echo esc_attr( $list_price );

								?></span>
						<?php }?>
						<?php if ( $product->price_range_high > 0 ) {
							echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->price_range_low ) . ' - ' . $GLOBALS['currency']->get_currency_display( $product->price_range_high ) );
						} else {
							echo esc_attr( wp_easycart_language( )->get_text( 'product_details', 'product_details_starting_at' ) . ' ' . ( ( $product->is_subscription_item ) ? $product->get_option_price_formatted( $product->price_range_low, 1 ) : $GLOBALS['currency']->get_currency_display( $product->price_range_low ) ) );
						} ?>
					</div>

				  <?php }else{ ?>
					<div class="ec_price_container<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_price_align_' . esc_attr( $product_align ) : ''; ?>">
						<?php if( $wpec_card_price['strike'] > 0 ){ ?>
							<span class="ec_list_price"><?php 

									$list_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['strike'] );
									$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $wpec_card_price['strike'] );
									echo esc_attr( $list_price );

								?></span>
						<?php }?>
						<span class="ec_price<?php echo ( $wpec_card_price['offer'] ) ? ' ec_offer_price_preview' : ''; ?>"><?php 

							$display_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['price'] );
							if( $product->pricing_per_sq_foot && !get_option( 'ec_option_enable_metric_unit_display' ) ){ 
								$display_price .= "/sq ft";
							}else if( $product->pricing_per_sq_foot && get_option( 'ec_option_enable_metric_unit_display' ) ){ 
								$display_price .= "/sq m";
							}

							if ( $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
								echo wp_easycart_escape_html( $product->custom_price_label );
							} else {
								$display_price = apply_filters( 'wp_easycart_product_price_display', $display_price, $wpec_card_price['price'], $product->product_id );
								echo esc_attr( $display_price );
								if ( ! $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
									echo '<span class="ec_details_price_label">' . wp_easycart_escape_html( $product->custom_price_label ) . '</span>';
								}
							}

						?><?php if( $GLOBALS['ec_vat_included'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_inc_vat_text' ); ?></span><?php }else if( $GLOBALS['ec_vat_added'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_excluding_vat_text' ); ?></span><?php }?></span>
					</div>
					<?php echo wp_kses_post( wp_easycart_card_savings_html( $product, $wpec_card_price, array( 'class' => 'ec_product_you_save_listing ec_product_you_save_type6' . ( ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . $product_align : '' ) ) ) ); /* 6.0.6: what the shopper saves under a reduced price */ if ( class_exists( 'wp_easycart_unit_price' ) ) { echo wp_kses_post( wp_easycart_unit_price::note_html( $product, 'listing', ( $wpec_card_price['offer'] ) ? $wpec_card_price['price'] : null ) ); /* 6.0.5: the price per kg, litre, metre or item ( admin review M16 ); 6.0.6: of the offer price shown */ } ?>
					<?php if ( class_exists( 'wp_easycart_price_history' ) ) { echo wp_kses_post( wp_easycart_price_history::note_html( $product, $wpec_card_price['offer'], 'listing' ) ); /* 6.0.5: the lowest price of the last 30 days under a reduction; 6.0.6: an offer's counts from today, as on the product page */ } ?>
				<?php }?>
			<?php }?>
			<?php if( isset( $product_visible_options ) && in_array( 'category', $visible_options ) ){ ?>
			<div class="ec_product_categories <?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_cat_align_' . esc_attr( $product_align ) : ''; ?>"><?php $first_cat = true; foreach( $product_cats as $product_cat ){
				if( !$first_cat ){
					echo ', ';
				}
				echo '<a href="' . esc_attr( $product->get_category_link( $product_cat->post_id, $product_cat->category_id ) ) . '">' . esc_attr( ucwords( $product_cat->category_name ) ) . '</a>';
				$first_cat = false;
			}?></div>
			<?php }?>
			<?php if( in_array( 'desc', $visible_options ) ){ ?>
			<div class="ec_product_description<?php echo esc_attr( ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_desc_align_' . esc_attr( $product_align ) : '' ); ?>"><?php echo ( isset( $product->short_description ) ) ?wp_easycart_language( )->convert_text( nl2br( stripslashes( $product->short_description ) ) ) : ''; ?></div>
			<?php }?>

			<?php if( $admin_access || $use_quickview ){ ?>
			<div class="ec_product_quickview_container"><span class="ec_product_quickview"<?php if( !$use_quickview ){ echo " style='display:none;'"; } ?>><input type="button" onclick="ec_product_show_quick_view_link( '<?php echo esc_attr( $product->model_number ); ?>' );" value="<?php echo wp_easycart_language( )->get_text( 'product_page', 'product_quick_view' ); ?>" /> </span></div>
			<?php }?>

			<?php if( apply_filters( 'wp_easycart_catalog_display', get_option( 'ec_option_display_as_catalog' ) ) ){
			// Show nothing

			}else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) && $GLOBALS['ec_user']->user_id != 0 ){ ?>
			<div class="ec_seasonal_mode ec_call_for_pricing"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price_no_access' ); ?></div>

			<?php }else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){ ?>
				<?php if( in_array( 'cart', $visible_options ) ){ ?>
				<div class="ec_product_addtocart_container<?php echo esc_attr( ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : '' ); ?>"><span class="ec_product_addtocart"><a href="<?php echo esc_attr( $product->account_page ); ?>"><?php echo ( esc_attr( $product->login_for_pricing_label ) != '' ) ? esc_attr( $product->login_for_pricing_label ) : wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price' ); ?></a></span></div>
				<?php }?>    

			<?php }else if( $product->is_catalog_mode ){ ?>
			<div class="ec_seasonal_mode"><?php echo esc_attr( $product->catalog_mode_phrase ); ?></div>	

			<?php }else if( '' !== $product->sold_out_here( ) ){ /* 6.0.8: sold out where the shopper picks up */ ?>
			<div class="ec_out_of_stock ec_oos_type_6 ec_sold_out_here"<?php echo ( isset( $product_align ) && $product_type != 5 && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? 'style="text-align:' . esc_attr( $product_align ) . '"' : ''; ?>><?php echo esc_html( $product->sold_out_here( ) ); ?></div>

			<?php }else if( $product->is_deconetwork ){ ?>
			<div class="ec_product_quickview_content_add_to_cart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_deconetwork_link( ) ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_design_now' ); ?></a></div>

			<?php }else if( ( $product->in_stock( ) || $product->allow_backorders ) && ( $product->has_options( ) || $product->is_giftcard || $product->is_inquiry_mode || $product->is_donation || $product->min_purchase_quantity > 1 || apply_filters( 'wp_easycart_product_force_select_options', false, $product->product_id ) ) ){ ?>
			<?php if( in_array( 'cart', $visible_options ) ){ ?>
			<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>"><span class="ec_product_addtocart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>" target="_self"><?php echo ( function_exists( 'wp_easycart_booking_button_text' ) ? wp_easycart_booking_button_text( $product, wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ) : wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ); ?></a></span></div>
			<?php }?>

			<?php }else if( $product->in_stock( ) && $product->is_subscription_item ){ // && !class_exists( "ec_stripe" ) ){ ?>
			<?php if( in_array( 'cart', $visible_options ) ){ ?>
			<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>"><span class="ec_product_addtocart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_subscription_link( ) ); ?>" target="_self"<?php do_action( 'wp_easycart_product_subscription_button', $product ); ?>><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_sign_up_now' ); ?></a></span></div>
			<?php }?>

			<?php }else if( $product->in_stock( ) ){ ?>
			<?php if( in_array( 'cart', $visible_options ) ){ ?>
			<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>">
				<?php $quantity_id = 'ec_add_to_cart_quantity_' . rand( 111111111, 999999999 ); ?>
				<?php if ( get_option( 'ec_option_product_add_to_cart_enable_quantity' ) ) { ?>
				<span class="ec_product_addtocart_qty"><button type="button" class="ec_product_addtocart_qty_step" data-step="-1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_decrease' ) ); ?>">&minus;</button><input class="ec_product_addtocart_quantity" type="number" min="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>"<?php if ( 0 != $product->max_purchase_quantity ) { ?> max="<?php echo esc_attr( $product->max_purchase_quantity ); ?>"<?php }?> step="1" value="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>" name="quantity" id="<?php echo esc_attr( $quantity_id ); ?>" /><button type="button" class="ec_product_addtocart_qty_step" data-step="1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_increase' ) ); ?>">+</button></span>
				<?php } ?>
				<span class="ec_product_addtocart">
					<a id="ec_add_to_cart_type6_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->get_add_to_cart_link( ) ); ?>" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
						echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, $quantity_id ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
					}?> <?php do_action( 'wp_easycart_add_to_cart_click_before', $product->product_id ); ?> <?php
					if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
						echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( strip_tags( $product->title ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
					} ?> <?php echo ( get_option( 'ec_option_redirect_add_to_cart' ) ) ? 'return ec_add_to_cart_redirect' : 'ec_add_to_cart'; ?>( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', 1, 0, <?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>, <?php echo esc_attr( ( 0 != $product->max_purchase_quantity ) ? $product->max_purchase_quantity : 999999 ); ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>', '<?php echo esc_attr( $quantity_id ); ?>' ); return false;"><?php echo esc_attr( apply_filters( 'wp_easycart_product_details_add_to_cart_value', wp_easycart_language( )->get_text( 'product_details', 'product_details_add_to_cart' ), $product->product_id ) ); ?></a>
					<?php if ( ! get_option( 'ec_option_product_no_checkout_button' ) ) { ?>
					<a id="ec_added_to_cart_type6_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->cart_page ); ?>" class="ec_added_to_cart_button"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_added_to_cart' ); ?></a>
					<?php }?>
				</span>
			</div>
			<?php }?>

			<?php }else if( !$product->in_stock( ) && $product->allow_backorders ){ ?>
			<?php if( in_array( 'cart', $visible_options ) ){ ?>
			<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>">
				<?php $quantity_id = 'ec_add_to_cart_quantity_' . rand( 111111111, 999999999 ); ?>
				<?php if ( get_option( 'ec_option_product_add_to_cart_enable_quantity' ) ) { ?>
				<span class="ec_product_addtocart_qty"><button type="button" class="ec_product_addtocart_qty_step" data-step="-1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_decrease' ) ); ?>">&minus;</button><input class="ec_product_addtocart_quantity" type="number" min="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>"<?php if ( 0 != $product->max_purchase_quantity ) { ?> max="<?php echo esc_attr( $product->max_purchase_quantity ); ?>"<?php }?> step="1" value="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>" name="quantity" id="<?php echo esc_attr( $quantity_id ); ?>" /><button type="button" class="ec_product_addtocart_qty_step" data-step="1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_increase' ) ); ?>">+</button></span>
				<?php } ?>
				<span class="ec_product_addtocart">
					<a id="ec_add_to_cart_type6_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->get_add_to_cart_link( ) ); ?>" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
						echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, $quantity_id ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
					}?> <?php
					if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
						echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( ucwords( strtolower( strip_tags( $product->title ) ) ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
					} ?> <?php echo ( get_option( 'ec_option_redirect_add_to_cart' ) ) ? 'return ec_add_to_cart_redirect' : 'ec_add_to_cart'; ?>( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', 1, 0, <?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>, <?php echo esc_attr( ( 0 != $product->max_purchase_quantity ) ? $product->max_purchase_quantity : 999999 ); ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>', '<?php echo esc_attr( $quantity_id ); ?>' ); return false;"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_button' ); ?></a>
					<?php if ( ! get_option( 'ec_option_product_no_checkout_button' ) ) { ?>
					<a id="ec_added_to_cart_type6_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->cart_page ); ?>" class="ec_added_to_cart_button"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_added_to_cart' ); ?></a>
					<?php }?>
				</span>
			</div>
			<?php }?>

			<div class="ec_out_of_stock ec_oos_type_6"<?php echo ( isset( $product_align ) && $product_type != 5 && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? 'style="text-align:' . esc_attr( $product_align ) . '"' : ''; ?>><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?><?php if( $product->backorder_fill_date != "" ){ ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_until' ); ?> <?php echo wp_easycart_escape_html( $product->backorder_fill_date ); ?><?php }?></div>

			<?php }else{ ?>
			<div class="ec_out_of_stock ec_oos_type_6"<?php echo ( isset( $product_align ) && $product_type != 5 && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? 'style="text-align:' . esc_attr( $product_align ) . '"' : ''; ?>><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?></div>
			<?php }?>
		</div>

		<?php if( get_option( 'ec_option_short_description_on_product' ) && strlen( trim( $product->short_description ) ) > 0 ){ ?>
		<div class="ec_product_basic_description"<?php echo ( isset( $product_align ) && $product_type != 5 && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? 'style="text-align:' . esc_attr( $product_align ) . '"' : ''; ?>><?php echo wp_easycart_language( )->convert_text( nl2br( stripslashes( $product->short_description ) ) ); ?></div>
		<?php }?>

		<?php if( in_array( 'title', $visible_options ) ){ ?>
		<h3 class="ec_product_title_type<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_title_align_' . esc_attr( $product_align ) : ''; ?>"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>" class="ec_image_link_cover"><?php echo wp_easycart_escape_html( $product->title ); ?></a></h3>
		<?php }?>
		<?php do_action( 'wpeasycart_after_product_title', $product ); ?>
		<?php if( isset( $product_visible_options ) && in_array( 'category', $visible_options ) ){ ?>
			<?php if( count( $product_cats ) > 0 ){ ?>
			<div class="ec_product_categories <?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_cat_align_' . esc_attr( $product_align ) : ''; ?>"><?php $first_cat = true; foreach( $product_cats as $product_cat ){
				if( !$first_cat ){
					echo ', ';
				}
				echo '<a href="' . esc_attr( $product->get_category_link( $product_cat->post_id, $product_cat->category_id ) ) . '">' . esc_attr( ucwords( $product_cat->category_name ) ) . '</a>';
				$first_cat = false;
			}?></div>
			<?php }?>
		<?php }?>
		<?php if( $show_rating && $product->get_rating( ) > 0 ){ 
			$average = $product->get_rating( );
		?>
			<?php if( in_array( 'rating', $visible_options ) ){ ?>
			<div class="ec_product_stars_type<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_rating_align_' . esc_attr( $product_align ) : ''; ?>" title="Rated <?php echo esc_attr( number_format( floatval( $average ), 2 ) ); ?> out of 5"><span><?php $product->display_product_stars( ); ?></span></div>
			<?php }?>
		<?php }?>

		<?php if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){
				// No Pricing

			  }else if( ( $product->is_catalog_mode && get_option( 'ec_option_hide_price_seasonal' ) ) || 
					  ( $product->is_inquiry_mode && get_option( 'ec_option_hide_price_inquiry' ) ) ){ // don't show price

			  }else if( $product->show_custom_price_range ){ ?>
				<?php if( in_array( 'price', $visible_options ) ){ ?>
					<div class="ec_price_container_type<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_price_align_' . esc_attr( $product_align ) : ''; ?>">
					<?php if( $product->list_price > 0 ){ ?>
						<span class="ec_list_price_type<?php echo esc_attr( $product_type ); ?>"><?php 

								$list_price = $GLOBALS['currency']->get_currency_display( $product->list_price );
								$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $product->list_price );
								echo esc_attr( $list_price );

							?></span>
					 <?php }?>
						<span class="ec_price_type<?php echo esc_attr( $product_type ); ?>">
							<?php if ( $product->price_range_high > 0 ) {
								echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->price_range_low ) . ' - ' . $GLOBALS['currency']->get_currency_display( $product->price_range_high ) );
							} else {
								echo esc_attr( wp_easycart_language( )->get_text( 'product_details', 'product_details_starting_at' ) . ' ' . ( ( $product->is_subscription_item ) ? $product->get_option_price_formatted( $product->price_range_low, 1 ) : $GLOBALS['currency']->get_currency_display( $product->price_range_low ) ) );
							} ?>
						</span>
					 </div>
				 <?php }?>

			  <?php }else{ ?>
		<?php if( in_array( 'price', $visible_options ) ){ ?>
		<div class="ec_price_container_type<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_price_align_' . esc_attr( $product_align ) : ''; ?>">
			<?php if( count( $product->pricetiers ) > 0 && get_option( 'ec_option_tiered_price_format' ) ){ ?>
				<span class="ec_price_type<?php echo esc_attr( $product_type ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_as_low_as' ); ?> <?php echo esc_attr( $GLOBALS['currency']->get_currency_display( $product->pricetiers[count( $product->pricetiers )-1][0] ) ); ?></span>

			<?php }else{ // Non-Price-Tiered Pricing Display

			$wpec_card_offer = $wpec_card_price['offer']; /* 6.0.6: an offer's price shows ( never beside "As low as" ) */
			$wpec_card_save  = ( 6 === (int) $product_type ) ? '' : wp_easycart_card_savings_html( $product, $wpec_card_price, array( 'class' => 'ec_product_you_save_listing ec_product_you_save_type' . $product_type . ( ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . $product_align : '' ) ) ); /* 6.0.6: printed under the price ( a type 6 card prints its own, above ) */
			if( $wpec_card_price['strike'] > 0 ){ ?>
				<span class="ec_list_price_type<?php echo esc_attr( $product_type ); ?>"><?php 

					$list_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['strike'] );
					$list_price = apply_filters( 'wp_easycart_product_list_price_display', $list_price, $wpec_card_price['strike'] );
					echo esc_attr( $list_price );

				?></span>
			<?php }?>
			<span class="ec_price_type<?php echo esc_attr( $product_type ); ?><?php echo ( $wpec_card_offer ) ? ' ec_offer_price_preview' : ''; ?>"><?php 

				$display_price = $GLOBALS['currency']->get_currency_display( $wpec_card_price['price'] );
				if( $product->pricing_per_sq_foot && !get_option( 'ec_option_enable_metric_unit_display' ) ){ 
					$display_price .= "/sq ft";
				}else if( $product->pricing_per_sq_foot && get_option( 'ec_option_enable_metric_unit_display' ) ){ 
					$display_price .= "/sq m";
				}

				if ( $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
					echo wp_easycart_escape_html( $product->custom_price_label );
				} else {
					$display_price = apply_filters( 'wp_easycart_product_price_display', $display_price, $wpec_card_price['price'], $product->product_id );
					echo esc_attr( $display_price );
					if ( ! $product->replace_price_label && in_array( $product->enable_price_label, array( 1, 4, 5, 7 ) ) ) {
						echo '<span class="ec_details_price_label">' . wp_easycart_escape_html( $product->custom_price_label ) . '</span>';
					}
				}

			?><?php if( $GLOBALS['ec_vat_included'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_inc_vat_text' ); ?></span><?php }else if( $GLOBALS['ec_vat_added'] && $product->vat_rate == 1 && get_option( 'ec_option_show_multiple_vat_pricing' ) ){ ?> <span class="ec_inc_vat_text"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_excluding_vat_text' ); ?></span><?php }?></span>
			<?php } // Close Tiered Pricing If ?>
		</div>
		<?php echo wp_kses_post( $wpec_card_save ); /* 6.0.6: what the shopper saves under a reduced price */ if ( class_exists( 'wp_easycart_unit_price' ) ) { echo wp_kses_post( wp_easycart_unit_price::note_html( $product, 'listing', ( $wpec_card_offer ) ? $wpec_card_price['price'] : null ) ); /* 6.0.5: the price per kg, litre, metre or item ( admin review M16 ); 6.0.6: of the offer price shown */ } ?>
		<?php if ( class_exists( 'wp_easycart_price_history' ) ) { echo wp_kses_post( wp_easycart_price_history::note_html( $product, $wpec_card_offer, 'listing' ) ); /* 6.0.5: the lowest price of the last 30 days under a reduction; 6.0.6: an offer's counts from today, as on the product page */ } ?>
		<?php }?>
		<?php }?>

		<?php if( $product->is_subscription_item && $product->trial_period_days > 0 ){ ?>
		<div class="ec_product_quickview_trial_notice<?php echo esc_attr( $product_type ); ?><?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_start_trial_1' ); ?> <?php echo esc_attr( $product->trial_period_days ); ?> <?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_start_trial_2' ); ?></div>
		<?php }?>

		<?php if( apply_filters( 'wp_easycart_catalog_display', get_option( 'ec_option_display_as_catalog' ) ) ){
		// Show nothing

		}else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) && $GLOBALS['ec_user']->user_id != 0 ){ ?>
		<div class="ec_seasonal_mode ec_call_for_pricing<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price_no_access' ); ?></div>

		<?php }else if( $product->login_for_pricing && !$product->is_login_for_pricing_valid( ) ){ ?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo esc_attr( ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : '' ); ?>"><span class="ec_product_addtocart"><a href="<?php echo esc_attr( $product->account_page ); ?>"><?php echo esc_attr( ( $product->login_for_pricing_label != '' ) ? $product->login_for_pricing_label : wp_easycart_language( )->get_text( 'product_page', 'product_page_login_for_price' ) ); ?></a></span></div>
		<?php }?>

		<?php }else if( $product->is_catalog_mode ){ ?>
		<div class="ec_seasonal_mode<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo esc_attr( $product->catalog_mode_phrase ); ?></div>	

		<?php }else if( '' !== $product->sold_out_here( ) ){ /* 6.0.8: sold out where the shopper picks up */ ?>
		<div class="ec_out_of_stock ec_oos_type_1 ec_sold_out_here<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo esc_html( $product->sold_out_here( ) ); ?></div>

		<?php }else if( $product->is_deconetwork ){ ?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>"><span class="ec_product_addtocart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_deconetwork_link( ) ); ?>"><?php echo wp_easycart_language( )->get_text( 'product_page', 'product_design_now' ); ?></a></span></div>
		<?php }?>

		<?php }else if( ( $product->in_stock( ) || $product->allow_backorders ) && ( $product->has_options( ) || $product->is_giftcard || $product->is_inquiry_mode || $product->is_donation || $product->min_purchase_quantity > 1 || apply_filters( 'wp_easycart_product_force_select_options', false, $product->product_id ) ) ){ ?>
		<?php

		$show_add_to_cart_button = true;
		$show_add_to_cart_button = apply_filters( 'wp_easycart_product_show_add_to_cart_button', $show_add_to_cart_button, $product );

		if( $show_add_to_cart_button ){
		?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>"><span class="ec_product_addtocart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_product_link( ) ); ?>"><?php echo ( function_exists( 'wp_easycart_booking_button_text' ) ? wp_easycart_booking_button_text( $product, wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ) : wp_easycart_language( )->get_text( 'product_details', 'product_details_select_options' ) ); ?></a></span></div>
		<?php }?>
		<?php }?>

		<?php if( !$product->in_stock( ) && $product->allow_backorders ){ ?>
		<div class="ec_out_of_stock ec_oos_type_1<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?><?php if( $product->backorder_fill_date != "" ){ ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_until' ); ?> <?php echo wp_easycart_escape_html( $product->backorder_fill_date ); ?><?php }?></div>
		<?php }?>

		<?php }else if( $product->in_stock( ) && $product->is_subscription_item ){ // && !class_exists( "ec_stripe" ) ){ ?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>"><span class="ec_product_addtocart ec_product_addtocart_no_margin"><a href="<?php echo esc_attr( $product->get_subscription_link( ) ); ?>"<?php do_action( 'wp_easycart_product_subscription_button', $product ); ?>><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_sign_up_now' ); ?></a></span></div>
		<?php }?>

		<?php }else if( $product->in_stock( ) ){ ?>
		<?php

		$show_add_to_cart_button = true;
		$show_add_to_cart_button = apply_filters( 'wp_easycart_product_show_add_to_cart_button', $show_add_to_cart_button, $product );

		if( $show_add_to_cart_button ){
		?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>">
			<?php $quantity_id = 'ec_add_to_cart_quantity_' . rand( 111111111, 999999999 ); ?>
			<?php if ( get_option( 'ec_option_product_add_to_cart_enable_quantity' ) ) { ?>
			<span class="ec_product_addtocart_qty"><button type="button" class="ec_product_addtocart_qty_step" data-step="-1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_decrease' ) ); ?>">&minus;</button><input class="ec_product_addtocart_quantity" type="number" min="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>"<?php if ( 0 != $product->max_purchase_quantity ) { ?> max="<?php echo esc_attr( $product->max_purchase_quantity ); ?>"<?php }?> step="1" value="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>" name="quantity" id="<?php echo esc_attr( $quantity_id ); ?>" /><button type="button" class="ec_product_addtocart_qty_step" data-step="1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_increase' ) ); ?>">+</button></span>
			<?php } ?>
			<span class="ec_product_addtocart">
				<a id="ec_add_to_cart_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->get_add_to_cart_link( ) ); ?>" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
						echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, $quantity_id ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
					}?> <?php do_action( 'wp_easycart_add_to_cart_click_before', $product->product_id ); ?> <?php
					if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
						echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( ucwords( strtolower( strip_tags( $product->title ) ) ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
					} ?> <?php echo ( get_option( 'ec_option_redirect_add_to_cart' ) ) ? 'return ec_add_to_cart_redirect' : 'ec_add_to_cart'; ?>( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', 1, 0, <?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>, <?php echo esc_attr( ( 0 != $product->max_purchase_quantity ) ? $product->max_purchase_quantity : 999999 ); ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>', '<?php echo esc_attr( $quantity_id ); ?>' ); return false;"><?php echo esc_attr( apply_filters( 'wp_easycart_product_details_add_to_cart_value', wp_easycart_language( )->get_text( 'product_details', 'product_details_add_to_cart' ), $product->product_id ) ); ?></a>
				<?php if ( ! get_option( 'ec_option_product_no_checkout_button' ) ) { ?>
				<a id="ec_added_to_cart_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->cart_page ); ?>" class="ec_added_to_cart_button"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_added_to_cart' ); ?></a>
				<?php }?>
			</span>
		</div>
		<?php }?>
		<?php }?>

		<?php }else if( $product->allow_backorders ){ ?>
		<?php

		$show_add_to_cart_button = true;
		$show_add_to_cart_button = apply_filters( 'wp_easycart_product_show_add_to_cart_button', $show_add_to_cart_button, $product );

		if( $show_add_to_cart_button ){
		?>
		<?php if( in_array( 'cart', $visible_options ) ){ ?>
		<div class="ec_product_addtocart_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_addtocart_align_' . esc_attr( $product_align ) : ''; ?>">
			<?php $quantity_id = 'ec_add_to_cart_quantity_' . rand( 111111111, 999999999 ); ?>
			<?php if ( get_option( 'ec_option_product_add_to_cart_enable_quantity' ) ) { ?>
			<span class="ec_product_addtocart_qty"><button type="button" class="ec_product_addtocart_qty_step" data-step="-1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_decrease' ) ); ?>">&minus;</button><input class="ec_product_addtocart_quantity" type="number" min="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>"<?php if ( 0 != $product->max_purchase_quantity ) { ?> max="<?php echo esc_attr( $product->max_purchase_quantity ); ?>"<?php }?> step="1" value="<?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>" name="quantity" id="<?php echo esc_attr( $quantity_id ); ?>" /><button type="button" class="ec_product_addtocart_qty_step" data-step="1" aria-label="<?php echo esc_attr( wp_easycart_language( )->get_text( 'cart_onepage', 'quantity_increase' ) ); ?>">+</button></span>
			<?php } ?>
			<span class="ec_product_addtocart">
				<a id="ec_add_to_cart_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->get_add_to_cart_link( ) ); ?>" onclick="<?php if( trim( get_option( 'ec_option_fb_pixel' ) ) != '' ){
						echo esc_attr( wp_easycart_meta_add_to_cart_js( $product, $quantity_id ) ); /* 6.0.2: Meta AddToCart with an event ID that goes with the add */
					}?> <?php
					if ( '' != get_option( 'ec_option_google_ga4_property_id' ) ) {
						echo 'ec_ga4_add_to_cart( \'' . esc_attr( $product->model_number ) . '\', \'' . esc_attr( ucwords( strtolower( strip_tags( $product->title ) ) ) ) . '\', 1, ' . esc_attr( number_format( $product->price, 2, '.', '' ) ) . ', \'' . esc_attr( wp_easycart_base_currency_code() ) . '\', \'' . esc_attr( $product->manufacturer_name ) . '\', ' . esc_attr( ( get_option( 'ec_option_google_ga4_tag_manager' ) ) ? '1' : '0' ) . ' );';
					} ?> <?php echo ( get_option( 'ec_option_redirect_add_to_cart' ) ) ? 'return ec_add_to_cart_redirect' : 'ec_add_to_cart'; ?>( '<?php echo esc_attr( $product->product_id ); ?>', '<?php echo esc_attr( $product->model_number ); ?>', 1, 0, <?php echo esc_attr( ( $product->min_purchase_quantity != 0 ) ? $product->min_purchase_quantity : 1 ); ?>, <?php echo esc_attr( ( 0 != $product->max_purchase_quantity ) ? $product->max_purchase_quantity : 999999 ); ?>, '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-add-to-cart-' . (int) $product->product_id ) ); ?>', '<?php echo esc_attr( $quantity_id ); ?>' ); return false;"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_button' ); ?></a>
				<?php if ( ! get_option( 'ec_option_product_no_checkout_button' ) ) { ?>
				<a id="ec_added_to_cart_<?php echo esc_attr( $product->product_id ); ?>" href="<?php echo esc_attr( $product->cart_page ); ?>" class="ec_added_to_cart_button"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_added_to_cart' ); ?></a>
				<?php } ?>
			</span>
		</div>
		<?php }?>
		<?php }?>

		<?php do_action( 'wp_easycart_after_add_to_cart_button', $product ); ?>

		<div class="ec_out_of_stock ec_oos_type_1<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?><?php if( $product->backorder_fill_date != "" ){ ?> <?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_backorder_until' ); ?> <?php echo wp_easycart_escape_html( $product->backorder_fill_date ); ?><?php }?></div>

		<?php }else{ ?>
		<div class="ec_out_of_stock ec_oos_type_1<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_note_align_' . esc_attr( $product_align ) : ''; ?>"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_out_of_stock' ); ?></div>
		<?php }?>
		<?php if( $admin_access || $use_quickview ){ ?>
		<span class="ec_product_quickview" <?php if( $product_type == 3 || $product_type == 4 ){ ?>style="top:<?php $quickview_top = substr( $image_height_desktop, 0, -2 ); echo esc_attr( ( $quickview_top - 21 ) . "px" ); ?>;<?php if( !$use_quickview ){ echo " display:none;"; } ?>"<?php }else{ ?><?php if( !$use_quickview ){ echo "style='display:none;'"; } ?><?php }?>><input type="button" onclick="ec_product_show_quick_view_link( '<?php echo esc_attr( $product->model_number ); ?>' ); return false;" value="<?php echo wp_easycart_language( )->get_text( 'product_page', 'product_quick_view' ); ?>" /></span>
		<?php }?>

		<?php if ( get_option( 'ec_option_pickup_enable_locations' ) && get_option( 'ec_option_pickup_location_select_enabled' ) && ! $product->at_current_location() ) { ?>
		<div class="ec_unavailable_at_location"><?php echo wp_easycart_language( )->get_text( 'product_details', 'product_details_not_at_location' ); ?></div>
		<?php }?>

		<div class="ec_product_successfully_added_container<?php echo ( isset( $product_align ) && ( $product_align == 'left' || $product_align == 'center' || $product_align == 'right' ) ) ? ' ec_product_success_align_' . esc_attr( $product_align ) : ''; ?>" id="ec_product_added_<?php echo esc_attr( $product->model_number ); ?>"><div class="ec_product_successfully_added"><div><?php echo wp_easycart_language( )->get_text( 'ec_success', 'add_to_cart_success' ); ?></div></div></div>

		<div class="ec_product_loader_container" id="ec_product_loader_<?php echo esc_attr( $product->model_number ); ?>"><div class="ec_product_loader"><div><?php echo wp_easycart_language( )->get_text( 'ec_success', 'adding_to_cart' ); ?></div></div></div>

	</div>

</<?php echo ( isset( $layout_mode ) && $layout_mode == 'slider' ) ? 'div' : 'li'; ?>>