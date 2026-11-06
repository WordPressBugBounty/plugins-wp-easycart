<?php
/**
 * One-page checkout: preorder and restaurant pickup ( date, time and store location ), as the classic payment step shows
 * them ( ec_cart_payment.php ). Included by ec_cart_payment_v2.php with $cartpage. Copy this file to your
 * wp-easycart-data layout folder to change it; the file name must stay the same.
 *
 * @since 6.0.2
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! isset( $cartpage ) ) {
	$cartpage = $this;
}
?>
<?php if ( $cartpage->cart->has_preorder_items() ) { // For preorder pickup items ?>
<div class="ec_cart_header ec_top">
	<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_title' ) ); ?>
</div>
<div class="ec_cart_subtitle_info">
	<div class="ec_cart_subtitle_info_content"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_subtitle' ) ); ?></div>
	<div class="ec_cart_pickup_group">
		<div class="ec_cart_pickup_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_items' ) ); ?></div>
		<div class="ec_cart_pickup_items">
			<ul>
				<?php foreach ( $cartpage->cart->cart as $cart_item ) { ?>
					<?php if ( $cart_item->is_preorder_type ) { ?>
				<li><?php echo esc_attr( $cart_item->quantity . ' x ' . $cart_item->title ); ?></li>
					<?php }?>
				<?php }?>
			</ul>
		</div>
	</div>
	<div class="ec_cart_error_row" id="ec_preorder_pickup_error">
		<?php echo wp_kses_post( wp_easycart_language()->get_text( 'ec_errors', 'missing_preorder_pickup' ) ) ?> 
	</div>
	<?php if ( get_option( 'ec_option_pickup_enable_locations' ) ) { ?>
	<?php wp_easycart_output_location_popup(); ?>
	<div class="ec_cart_pickup_group">
		<div class="ec_cart_pickup_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_location' ) ); ?></div>
		<div class="ec_cart_pickup_items">
			<?php
			/* 6.0.2: a location deleted since it was chosen reads as no choice ( it used to read a property of null ). */
			$selected_location = null;
			if ( $GLOBALS['ec_cart_data']->cart_data->pickup_location ) {
				global $wpdb;
				$selected_location = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_location WHERE location_id = %d', (int) $GLOBALS['ec_cart_data']->cart_data->pickup_location ) );
			}
			?>
			<?php if ( is_object( $selected_location ) ) { ?>
				<button class="ec_product_select_location ec_product_select_location_product" type="button" data-type="cart"><p><?php echo esc_html( $selected_location->location_label ); ?>, <?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'change_location' ) ); ?></p></button>
			<?php } else { ?>
				<button class="ec_product_select_location ec_product_select_location_product" type="button" data-type="cart"><p><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'choose_location' ) ); ?></p></button>
			<?php }?>
		</div>
	</div>
	<?php }?>
	<div class="ec_cart_pickup_group">
		<?php /* 6.0.2: a real label for the date box, and a name for the time list ( screen readers ). 6.0.7: the days and hours the store offers ( wp_easycart_pickup ): a list of days the page turns into the calendar, never a day the store is closed or a date it cannot read. */ ?>
		<label class="ec_cart_pickup_label" for="preorder_pickup_day"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_date' ) ); ?></label>
		<div class="ec_cart_pickup_items">
			<?php wp_easycart_pickup::print_preorder_fields(); ?>
		</div>
	</div>
</div>
<?php if ( get_option( 'ec_option_shedule_pickup_preorder' ) && '' != get_option( 'ec_option_shedule_pickup_preorder' ) ) { ?>
<div class="ec_cart_header">
	<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_pickup_title' ) ); ?>
</div>
<div class="ec_cart_subtitle_info">
	<?php echo wp_easycart_escape_html( get_option( 'ec_option_shedule_pickup_preorder' ) ); ?>
</div>
<?php } ?>
<?php } ?>

<?php if ( $cartpage->cart->has_restaurant_items() ) {
	$restaurant_hours = $cartpage->cart->get_restaurant_hours();
	$now_timestamp = time();
	$end_timestamp = strtotime( $restaurant_hours->end_hour . ':' . $restaurant_hours->end_minute );
	/* 6.0.7: the times left today, from now and the ASAP minutes, rounded up to the store's step ( it wrapped to the start of the hour: at
	   12:52 the list began 12:00 ), written HH:MM ( it was "9:0", which the page then never found chosen ). */
	$wpec_restaurant_times  = wp_easycart_pickup::restaurant_times( $cartpage->cart );
	$wpec_restaurant_chosen = wp_easycart_pickup::clean_time( (string) $GLOBALS['ec_cart_data']->cart_data->pickup_time );
?>
<div class="ec_cart_header ec_top">
	<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_title' ) ); ?><?php if ( $end_timestamp - $now_timestamp < 60 * 60 && $end_timestamp - $now_timestamp > 0 ) { ?> <div class="ec_cart_restaurant_timer"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_closes' ) ); ?> <span class="ec_cart_restaurant_timer_min"><?php echo esc_attr( floor( ( $end_timestamp - $now_timestamp ) / 60 ) ); ?></span>:<span class="ec_cart_restaurant_timer_sec"><?php echo esc_attr( sprintf( '%02d', ( ( $end_timestamp - $now_timestamp ) % 60 ) ) ); ?></span><script>ec_cart_restaurant_start_timer();</script></div><?php }?>
</div>
<div class="ec_cart_subtitle_info">
	<div class="ec_cart_subtitle_info_content"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_subtitle' ) ); ?></div>
	<div class="ec_cart_pickup_group">
		<div class="ec_cart_pickup_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_items' ) ); ?></div>
		<div class="ec_cart_pickup_items">
			<ul>
				<?php foreach ( $cartpage->cart->cart as $cart_item ) { ?>
					<?php if ( $cart_item->is_restaurant_type ) { ?>
				<li><?php echo esc_attr( $cart_item->quantity . ' x ' . $cart_item->title ); ?></li>
					<?php }?>
				<?php }?>
			</ul>
		</div>
	</div>
	<div class="ec_cart_pickup_group">
		<div class="ec_cart_pickup_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_time' ) ); ?></div>
		<div class="ec_cart_pickup_items">
			<?php wp_easycart_pickup::print_nonce(); /* 6.0.7: the pickup save's own nonce */ ?><?php if ( $cartpage->cart->is_restaurant_open() ) { ?>
			<ul>
				<li><input type="radio" value="ASAP" name="restaurant_pickup_time" id="restaurant_pickup_time_asap"<?php if ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) && 1 == $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) { ?> checked="checked"<?php }?> /> <label for="restaurant_pickup_time_asap"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'pickup_asap' ) ); ?></label></li>
				<?php if ( get_option( 'ec_option_restaurant_allow_scheduling' ) && $wpec_restaurant_times ) { ?>
				<li>
					<input type="radio" value="schedule" name="restaurant_pickup_time" id="restaurant_pickup_time_schedule"<?php if ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) && 0 == $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) { ?> checked="checked"<?php }?> /> 
					<label for="restaurant_pickup_time_schedule"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'pickup_schedule' ) ); ?></label>
					<select name="restaurant_pickup_time" id="restaurant_pickup_time" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_time' ) ) ); /* 6.0.2 */ ?>">
						<?php foreach ( $wpec_restaurant_times as $wpec_restaurant_time ) { ?>
						<option value="<?php echo esc_attr( $wpec_restaurant_time ); ?>"<?php selected( $wpec_restaurant_time, $wpec_restaurant_chosen ); ?>><?php echo esc_html( gmdate( get_option( 'time_format' ), wp_easycart_pickup::minutes( $wpec_restaurant_time ) * 60 ) ); ?></option>
						<?php } ?>
					</select>
				</li>
				<?php } ?>
			</ul>
			<?php } else { ?>
			<?php wp_easycart_pickup::print_restaurant_closed(); /* 6.0.7: when it opens, and with ordering ahead the pickup then ( case study L37 ) */ ?>
			<?php }?>
		</div>
	</div>
</div>
<?php if ( wp_easycart_pickup::takes_restaurant_orders( $cartpage->cart ) && get_option( 'ec_option_shedule_pickup_restaurant' ) && '' != get_option( 'ec_option_shedule_pickup_restaurant' ) ) { ?>
<div class="ec_cart_header">
	<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_pickup_title' ) ); ?>
</div>
<div class="ec_cart_subtitle_info">
	<?php echo wp_easycart_escape_html( get_option( 'ec_option_shedule_pickup_restaurant' ) ); ?>
</div>
<?php } ?>
<?php } ?>
