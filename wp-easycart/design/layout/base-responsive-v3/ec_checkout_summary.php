<?php
/**
 * The order summary beside the classic checkout's details, shipping and payment steps ( 6.0.6 ).
 *
 * Drawn by ec_cartpage::display_checkout_summary() ( a store's copy in wp-easycart-data first ). Matt: on a phone the step's only Continue
 * sat under this column ( the cart lines, a coupon block, a gift card block and the totals ); research and D1–D8, all as recommended:
 * https://claude.ai/artifact/KAHYLqtRzk9ZdWDZC11Ysy
 *
 * - The lines as the one-page checkout's summary draws them ( wp_easycart_summary_lines(), read only here: a picture with a quantity badge,
 *   the title, the options with their names, the line total ), with Edit Cart by the heading ( D4 ).
 * - The coupon ( or the Offers code box ) and the gift card as one row each that opens its box, open while a code is in use ( D3 ).
 * - The totals ( ec_cart_totals.php ). No Continue button here: each step's is at the end of its own form ( D1 ).
 * - On phones and narrow screens ( the screen sizes that show the checkout in one column, data-wpec-one-column on .ec_checkout_step )
 *   the summary comes first as a closed bar, "Order Summary · 3 items · $57.00", that opens it in place ( D2; ec-store.css,
 *   ec-checkout-summary.js ). Beside the form it stays in view while it fits the window ( D5, the one-page checkout's sticky column ).
 *
 * - The payment step ( ec_cart_payment.php ): always open, no bar. Where the page shows one column it sits between the payment choices
 *   and the terms, so the items and the total are directly above Place order.
 *
 * Variables: $this ( ec_cartpage ), $wpec_summary_step ( checkout_info | checkout_shipping | checkout_payment ).
 *
 * @package WP_EasyCart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpec_sum_count_one  = $this->checkout_text( 'account_orders', 'account_orders_item_one', '1 item' );
$wpec_sum_count_many = $this->checkout_text( 'account_orders', 'account_orders_item_many', '[count] items' );
$wpec_sum_count      = (int) $this->cart->total_items;
$wpec_sum_count_text = str_replace( '[count]', number_format_i18n( $wpec_sum_count ), wp_strip_all_tags( 1 === $wpec_sum_count ? $wpec_sum_count_one : $wpec_sum_count_many ) );
/* Open by itself while a code says something is wrong ( an expired coupon, one that applies to nothing in the cart ). */
$wpec_sum_open = ( $this->is_coupon_expired() || ( isset( $this->coupon ) && isset( $this->discount ) && $this->discount->coupon_matches <= 0 ) );
/* The payment step's summary is the review above Place order: always open, no bar. */
$wpec_sum_bar = ( 'checkout_payment' !== $wpec_summary_step );
if ( ! $wpec_sum_bar ) {
	$wpec_sum_open = true;
}
/* A code row: its line, and the box it opens. */
$wpec_sum_row = function( $kind, $label, $open ) {
	return '<button type="button" class="ec_checkout_code_toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="ec_checkout_code_' . esc_attr( $kind ) . '_body"><span>' . wp_kses_post( $label ) . '</span></button>';
};
?>
<div class="ec_cart_right ec_checkout_summary<?php echo $wpec_sum_open ? ' is-open' : ''; ?>" id="ec_checkout_summary" data-wpec-step="<?php echo esc_attr( $wpec_summary_step ); ?>">

	<?php if ( $wpec_sum_bar ) { ?>
	<button type="button" class="ec_checkout_summary_bar" aria-expanded="<?php echo $wpec_sum_open ? 'true' : 'false'; ?>" aria-controls="ec_checkout_summary_body">
		<span class="ec_checkout_summary_bar_label"><?php echo esc_html( wp_strip_all_tags( $this->checkout_text( 'cart_onepage', 'order_summary', 'Order Summary' ) ) ); ?></span>
		<span class="ec_checkout_summary_bar_count"><?php echo esc_html( $wpec_sum_count_text ); ?></span>
		<span class="ec_checkout_summary_bar_total" id="ec_checkout_summary_total"><?php echo esc_html( wp_strip_all_tags( $this->get_grand_total_shown( $wpec_summary_step ) ) ); ?></span>
	</button>
	<?php } ?>

	<div class="ec_checkout_summary_body" id="ec_checkout_summary_body">

		<div class="ec_cart_header ec_top ec_checkout_summary_title">
			<span><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart', 'your_cart_title' ) ); ?></span>
			<a class="ec_checkout_summary_edit" href="<?php echo esc_url( $this->cart_page ); ?>"><?php echo esc_html( wp_strip_all_tags( $this->checkout_text( 'cart_onepage', 'edit_cart', 'Edit Cart' ) ) ); ?></a>
		</div>

		<div class="ec_checkout_summary_lines">
			<?php wp_easycart_summary_lines( $this->cart, 'desktop', false ); ?>
		</div>

		<?php
		/* The coupon ( or the Offers code box ) and the gift card, one row each ( the cart page's rows on phones; every width here ). The
		   ids and calls are the cart page's, so ec_apply_coupon() and ec_apply_gift_card() work as they do there. */
		ob_start();
		if ( wp_easycart_offers_active() ) {
			ob_start();
			wp_easycart_offers_template(
				'ec_offer_codes.php',
				array(
					'cartpage'     => $this,
					'offer_result' => ( isset( $this->offer_result ) ) ? $this->offer_result : null,
				)
			);
			$wpec_sum_offer_box  = ob_get_clean();
			/* Open while a code is on the cart ( its chip ) or the box has a notice for one. */
			$wpec_sum_offer_open = ( false !== strpos( $wpec_sum_offer_box, 'ec_offer_code_chip' ) || false !== strpos( $wpec_sum_offer_box, 'ec_offer_code_notice"' ) );
			echo '<div class="ec_checkout_code ec_checkout_code_offers' . ( $wpec_sum_offer_open ? ' is-open' : '' ) . '">';
			echo $wpec_sum_row( 'offers', $this->checkout_text( 'cart_coupons', 'cart_coupon_toggle', 'Add a coupon code' ), $wpec_sum_offer_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
			echo '<div class="ec_checkout_code_body" id="ec_checkout_code_offers_body">' . $wpec_sum_offer_box . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the Offers code box's own template output.
			echo '</div>';
		} else if ( get_option( 'ec_option_show_coupons' ) ) {
			$wpec_sum_coupon_open = ( isset( $this->coupon ) || $this->is_coupon_expired() ); ?>
		<div class="ec_checkout_code ec_checkout_code_coupon<?php echo $wpec_sum_coupon_open ? ' is-open' : ''; ?>">
			<?php echo $wpec_sum_row( 'coupon', $this->checkout_text( 'cart_coupons', 'cart_coupon_toggle', 'Add a coupon code' ), $wpec_sum_coupon_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
			<div class="ec_checkout_code_body" id="ec_checkout_code_coupon_body">
				<div class="ec_cart_header ec_cart_coupon_part"><label for="ec_coupon_code"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_coupons', 'cart_coupon_title' ) ); ?></label></div>
				<div class="ec_cart_error_message ec_cart_coupon_part" id="ec_coupon_error"<?php if ( $this->is_coupon_expired() ) { ?> style="display:block;"<?php } ?>><?php echo esc_attr( $this->get_coupon_expiration_note() ); ?></div>
				<div class="ec_cart_success_message ec_cart_coupon_part" id="ec_coupon_success"<?php if ( isset( $this->coupon ) && ! $this->is_coupon_expired() ) { ?> style="display:block;"<?php } ?>><?php if ( isset( $this->coupon ) ) { if ( $this->discount->coupon_matches <= 0 ) { echo wp_kses_post( wp_easycart_language()->get_text( 'cart_coupons', 'coupon_not_applicable' ) ); } else { echo wp_kses_post( wp_easycart_language()->convert_text( $this->coupon->message ) ); } } ?></div>
				<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_coupon_part">
					<div class="ec_cart_input_column">
						<input type="text" name="ec_coupon_code" id="ec_coupon_code" value="<?php if ( isset( $this->coupon ) ) { echo esc_attr( $this->coupon_code ); } ?>" placeholder="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_coupon' ) ) ); ?>" onkeydown="if ( 13 === event.keyCode ) { event.preventDefault(); document.getElementById( 'ec_apply_coupon' ).click(); }" />
					</div>
					<div class="ec_cart_button_column">
						<div class="ec_cart_button" id="ec_apply_coupon" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_apply_coupon( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-coupon-code-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_coupons', 'cart_simple_apply' ) ); ?></div>
						<div class="ec_cart_button_working" id="ec_applying_coupon_v2"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ) ); ?></div>
					</div>
				</div>
			</div>
		</div>
		<?php }
		if ( get_option( 'ec_option_show_giftcards' ) ) {
			$wpec_sum_giftcard_open = ( '' != $this->gift_card ); ?>
		<div class="ec_checkout_code ec_checkout_code_giftcard<?php echo $wpec_sum_giftcard_open ? ' is-open' : ''; ?>">
			<?php echo $wpec_sum_row( 'giftcard', $this->checkout_text( 'cart_coupons', 'cart_gift_card_toggle', 'Use a gift card' ), $wpec_sum_giftcard_open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
			<div class="ec_checkout_code_body" id="ec_checkout_code_giftcard_body">
				<div class="ec_cart_header ec_cart_giftcard_part"><label for="ec_gift_card"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_coupons', 'cart_gift_card_title' ) ); ?></label></div>
				<div class="ec_cart_error_message ec_cart_giftcard_part" id="ec_gift_card_error"></div>
				<div class="ec_cart_success_message ec_cart_giftcard_part" id="ec_gift_card_success"<?php if ( '' != $this->gift_card ) { ?> style="display:block;"<?php } ?>><?php if ( '' != $this->gift_card ) { echo wp_kses_post( wp_easycart_language()->convert_text( $this->giftcard->message ) ); } ?></div>
				<div class="ec_cart_input_row ec_cart_input_button_row ec_cart_giftcard_part">
					<div class="ec_cart_input_column">
						<input type="text" name="ec_gift_card" id="ec_gift_card" value="<?php echo esc_attr( $this->gift_card ); ?>" placeholder="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_coupons', 'cart_enter_gift_code' ) ) ); ?>" onkeydown="if ( 13 === event.keyCode ) { event.preventDefault(); document.getElementById( 'ec_apply_gift_card' ).click(); }" />
					</div>
					<div class="ec_cart_button_column">
						<div class="ec_cart_button" id="ec_apply_gift_card" role="button" tabindex="0" onkeydown="if ( 13 === event.keyCode || 32 === event.keyCode ) { event.preventDefault(); this.click(); }" onclick="ec_apply_gift_card( '<?php echo esc_attr( wp_create_nonce( 'wp-easycart-redeem-gift-card-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ); ?>' );"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_coupons', 'cart_simple_apply' ) ); ?></div>
						<div class="ec_cart_button_working" id="ec_applying_gift_card_v2"><?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart', 'cart_please_wait' ) ); ?></div>
					</div>
				</div>
			</div>
		</div>
		<?php }
		$wpec_sum_codes = trim( ob_get_clean() );
		?>
		<?php if ( '' !== $wpec_sum_codes ) { ?>
		<div class="ec_checkout_codes">
			<?php echo $wpec_sum_codes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed above, escaped there. ?>
		</div>
		<?php } ?>

		<div class="ec_checkout_summary_totals">
			<?php $this->load_cart_total_lines( false, $wpec_summary_step ); /* 6.0.7: the details step leaves shipping out until a rate is chosen, while the store hides rates */ ?>
		</div>

		<?php if ( 'checkout_info' === $wpec_summary_step ) {
			do_action( 'wp_easycart_checkout_details_right_end', $this );
		} ?>
		<?php do_action( 'wp_easycart_checkout_summary_end', $this, $wpec_summary_step ); ?>

	</div>
</div>
