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
	<?php /* 6.0.8: the pickup location ( wp_easycart_locations ): chosen for the shopper when only one location has every item, the open locations that have them to choose from, and why one chosen cannot take the order. */ ?>
	<?php if ( class_exists( 'wp_easycart_locations' ) ) { wp_easycart_locations::print_checkout( $cartpage->cart ); } ?>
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
<div class="ec_cart_subtitle_info ec_cart_pickup_instructions">
	<?php echo wp_easycart_escape_html( get_option( 'ec_option_shedule_pickup_preorder' ) ); ?>
</div>
<?php } ?>
<?php } ?>

<?php if ( $cartpage->cart->has_restaurant_items() ) {
	$restaurant_hours = $cartpage->cart->get_restaurant_hours();
	/* 6.0.8: the closing moment from the hours themselves ( strtotime() of end_hour read PHP's time zone, which no longer moves ). */
	$now_timestamp = time();
	$end_timestamp = ( ! empty( $restaurant_hours->open ) && ! empty( $restaurant_hours->closes_at ) ) ? (int) $restaurant_hours->closes_at : 0;
	/* 6.0.7: the times left today, from now and the ASAP minutes, rounded up to the store's step ( it wrapped to the start of the hour: at
	   12:52 the list began 12:00 ), written HH:MM ( it was "9:0", which the page then never found chosen ). */
	$wpec_restaurant_times  = wp_easycart_pickup::restaurant_times( $cartpage->cart );
	$wpec_restaurant_chosen = wp_easycart_pickup::chosen_restaurant_time();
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
	<?php if ( ! $cartpage->cart->has_preorder_items() && class_exists( 'wp_easycart_locations' ) ) { wp_easycart_locations::print_checkout( $cartpage->cart ); } /* 6.0.8 ( the restaurant orders plan's 1b ): restaurant items need a pickup location too; the preorder part prints the row when the cart has both. */ ?>
	<div class="ec_cart_pickup_group">
		<div class="ec_cart_pickup_label"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_time' ) ); ?></div>
		<div class="ec_cart_pickup_items">
			<?php wp_easycart_pickup::print_nonce(); /* 6.0.7: the pickup save's own nonce */ ?><?php if ( $cartpage->cart->is_restaurant_open() ) { ?>
			<?php wp_easycart_pickup::print_full_notice( $cartpage->cart ); /* 6.0.8: no pickup time left with room */ ?>
			<ul>
				<li><input type="radio" value="ASAP" name="restaurant_pickup_time" id="restaurant_pickup_time_asap"<?php if ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) && 1 == $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) { ?> checked="checked"<?php }?><?php disabled( wp_easycart_pickup::asap_full( $cartpage->cart ) ); /* 6.0.8: orders per pickup slot */ ?> /> <label for="restaurant_pickup_time_asap"><?php echo wp_kses_post( wp_easycart_pickup::asap_label( $cartpage->cart ) ); ?></label></li>
				<?php if ( get_option( 'ec_option_restaurant_allow_scheduling' ) && $wpec_restaurant_times ) { ?>
				<li>
					<input type="radio" value="schedule" name="restaurant_pickup_time" id="restaurant_pickup_time_schedule"<?php if ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) && 0 == $GLOBALS['ec_cart_data']->cart_data->pickup_asap ) { ?> checked="checked"<?php }?> /> 
					<label for="restaurant_pickup_time_schedule"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'pickup_schedule' ) ); ?></label>
					<select name="restaurant_pickup_time" id="restaurant_pickup_time" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_time' ) ) ); /* 6.0.2 */ ?>">
						<?php foreach ( $wpec_restaurant_times as $wpec_restaurant_time ) { ?>
						<option value="<?php echo esc_attr( $wpec_restaurant_time ); ?>"<?php selected( $wpec_restaurant_time, $wpec_restaurant_chosen ); ?><?php disabled( wp_easycart_pickup::time_full( $wpec_restaurant_time, $cartpage->cart ) ); /* 6.0.8: a full pickup time */ ?>><?php echo esc_html( wp_easycart_pickup::time_option_label( $wpec_restaurant_time, $cartpage->cart ) ); ?></option>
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
<div class="ec_cart_subtitle_info ec_cart_pickup_instructions">
	<?php echo wp_easycart_escape_html( get_option( 'ec_option_shedule_pickup_restaurant' ) ); ?>
</div>
<?php } ?>
<?php } ?>
