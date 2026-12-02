<?php
/**
 * WP EasyCart Product Details Social Widget Display for Elementor
 *
 * @package  Wp_Easycart_Elementor_Product_Details_Social_Widget
 * @author   WP EasyCart
 */

$args = shortcode_atts(
	array(
		'shortcode' => 'product_details_social',
		'use_post_id' => false,
		'product_id' => '',
		'social_list' => array(),
	),
	$atts
);

$use_post_id = $args['use_post_id'];
$social_list = $args['social_list'];

$more_atts['product_id'] = (int) $args['product_id'];
$more_atts['use_post_id'] = ( 'yes' == $use_post_id ) ? 1 : 0;

/*
 * 6.0.2: the same product lookup as the other product widgets ( deactivated products for store managers, user roles, the
 * editor's sample product ). This widget had its own query, which fell back to the first product in the store on any page.
 */
$products = wp_easycart_get_shortcode_product_list( $more_atts['use_post_id'], 'NOPRODUCT', $more_atts['product_id'] );

echo '<div class="wp-easycart-product-details-social-shortcode-wrapper d-flex">';
if ( ! is_array( $products ) || ! count( $products ) ) {
	wp_easycart_print_product_not_found();
	echo '</div>';
	return;
}
$product = new ec_product( $products[0], 0, 1, 1 );
wp_easycart_product_details_schema( $product );

echo '<div class="ec_details_social">';
foreach ( $social_list as $item ) {
	$social_title = isset( $item['social_title'] ) ? (string) $item['social_title'] : '';
	$social_link  = isset( $item['social_link'] ) ? (string) $item['social_link'] : '';
	/* 6.0.2: {{prod_link}} is the product's own page ( it was the page showing the widget ). */
	$social_link = str_replace( '{{prod_link}}', urlencode( $product->get_product_link() ), $social_link );
	$social_link = str_replace( '{{prod_title}}', urlencode( $product->title ), $social_link );
	$social_link = str_replace( '{{prod_image}}', urlencode( $product->social_icons->get_image_url() ), $social_link );
	$social_icon = ( isset( $item['social_icon'] ) && is_array( $item['social_icon'] ) ) ? $item['social_icon'] : array();
	$icon_value  = isset( $social_icon['value'] ) ? $social_icon['value'] : '';
	echo '<span class="ec_details_social_icon_ele elementor-repeater-item-' . esc_attr( isset( $item['_id'] ) ? $item['_id'] : '' ) . '">';
	echo '<a href="' . esc_url( $social_link ) . '" title="' . esc_attr( $social_title ) . '" target="_blank">';
	if ( ! empty( $icon_value ) && ! empty( $social_icon['library'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
		/*
		 * 6.0.9: every icon through Elementor's icon manager, font icons too. Elementor 4's "Inline Font Icons" ( on by default )
		 * never loads Font Awesome, so the bare <i class="fab fa-facebook"> this printed drew nothing and each link was 0–5px
		 * wide; the manager prints an inline SVG then, else the <i> with Elementor loading its library. The icon is hidden from
		 * screen readers and the title names the link.
		 */
		echo '<span class="elementor-screen-only">' . esc_html( $social_title ) . '</span>';
		\Elementor\Icons_Manager::render_icon( $social_icon, array( 'aria-hidden' => 'true' ) );
	} elseif ( ! empty( $icon_value ) && is_string( $icon_value ) ) {
		echo '<span class="elementor-screen-only">' . esc_html( $social_title ) . '</span>';
		echo '<i class="' . esc_attr( $icon_value ) . '" aria-hidden="true"></i>';
	} else {
		/* No icon chosen ( Elementor's None ): the title as text. */
		echo esc_html( $social_title );
	}
	echo '</a>';
	echo '</span>';
}
echo '</div>';
echo '</div>';
