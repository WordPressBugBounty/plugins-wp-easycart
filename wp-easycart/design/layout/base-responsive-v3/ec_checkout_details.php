<?php $this->display_page_one_form_start(); ?>

<?php if( wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
<input type="hidden" id="ec_grecaptcha_site_key" value="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" />
<?php }?>

<?php
/* 6.0.6 ( Matt: on a phone the only Continue sat at the bottom, under the cart, the coupon and gift card boxes and the totals; research
   and D1–D8 as recommended: https://claude.ai/artifact/KAHYLqtRzk9ZdWDZC11Ysy ): the form and its summary in one step box
   ( .ec_checkout_step ). Where the page shows one column ( data-wpec-one-column: the cart's columns per screen size ) the summary comes
   first as a closed bar ( ec_checkout_summary.php ) and Continue ends the form at every width ( D1 ). */
$wpec_step_one_column = ( class_exists( 'wp_easycart_cart_fit' ) && method_exists( 'wp_easycart_cart_fit', 'one_column_sizes' ) ) ? wp_easycart_cart_fit::one_column_sizes() : 'tablet_wide tablet smartphone';
/* Whether the order ships here ( the shipping address part shows ), and whether the shopper asked for another address ( saved, or a saved
   shipping address that differs from the billing one ). */
$wpec_ships_here = ( get_option( 'ec_option_use_shipping' ) && $this->shipping_address_allowed && ( $this->cart->shippable_total_items > 0 || $this->order_totals->handling_total > 0 || $this->cart->excluded_shippable_total_items > 0 ) );
$wpec_ship_apart = (
	( $GLOBALS['ec_cart_data']->cart_data->shipping_selector != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_selector == "true" ) ||
	(
		$GLOBALS['ec_cart_data']->cart_data->shipping_selector == "" &&
		(
			$GLOBALS['ec_cart_data']->cart_data->billing_first_name != $GLOBALS['ec_cart_data']->cart_data->shipping_first_name ||
			$GLOBALS['ec_cart_data']->cart_data->billing_last_name != $GLOBALS['ec_cart_data']->cart_data->shipping_last_name ||
			$GLOBALS['ec_cart_data']->cart_data->billing_address_line_1 != $GLOBALS['ec_cart_data']->cart_data->shipping_address_line_1 ||
			$GLOBALS['ec_cart_data']->cart_data->billing_city != $GLOBALS['ec_cart_data']->cart_data->shipping_city ||
			$GLOBALS['ec_cart_data']->cart_data->billing_state != $GLOBALS['ec_cart_data']->cart_data->shipping_state
		)
	)
);
/* D7: optional fields say so, and an empty optional apartment or company field waits behind its "+ Add …" link. */
$wpec_company_optional = ! get_option( 'ec_option_enable_company_name_required' );
$wpec_phone_optional   = ! get_option( 'ec_option_user_phone_required' );
?>
<div class="ec_checkout_step ec_checkout_step_details" data-wpec-one-column="<?php echo esc_attr( $wpec_step_one_column ); ?>">

<div class="ec_cart_left">
	<?php if ( '' == $GLOBALS['ec_cart_data']->cart_data->user_id ) { ?>
	<?php /* 6.0.5: Contact first ( Matt: retyping the email felt redundant and the Returning Customer box out of place ). The email, then
	   the password of its account right under it, or Create Account with one password; an order that needs an account starts with the
	   email and Continue ( ec_checkout_account.php, wp_easycart_checkout_signup ). Billing and shipping follow. */
	$this->display_checkout_account( 'classic' ); ?>
	<?php }else{ // close section for NON logged in user ?>
	<?php /* 6.0.5: Contact, as for a guest ( it said Returning Customer ). */ ?>
	<div class="ec_cart_header ec_top">
		<?php echo wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'contact' ) ); ?>
	</div>

	<?php /* 6.0.5: who is signed in as a card ( wp_easycart_signed_in_card() ), as on the one-page checkout. */
	wp_easycart_signed_in_card(
		array(
			'logout_url' => $this->cart_page . $this->permalink_divider . 'ec_cart_action=logout',
		)
	); ?>
	<?php }?>

	<?php /* 6.0.5: billing, shipping and the notes, blurred and out of reach while an order that needs an account waits for the email
	   step ( ec-store.js wpeasycart_subscription_checkout(); data-open on the step names the states that open it ). */
	$wpec_after_account = ( '' == $GLOBALS['ec_cart_data']->cart_data->user_id && method_exists( $this, 'account_required' ) && class_exists( 'wp_easycart_checkout_signup' ) && $this->account_required() );
	$wpec_after_waits   = $wpec_after_account && $this->account_waits(); ?>

	<?php /* 6.0.5: the checkout fields asked with Contact wait until the email is settled when the order needs an account ( Matt ):
	   never while the email or its password is asked ( ec-store.js wpeasycart_subscription_state() ). */ ?>
	<?php if ( $wpec_after_account ) { ?><div class="ec_checkout_account_extras" data-wpec-account-fields="1"<?php echo $wpec_after_waits ? ' hidden' : ''; ?>><?php } ?>
	<?php do_action( 'wpeasycart_checkout_fields', 'contact', $this ); /* 6.0.2: checkout fields ( WP EasyCart PRO ); 6.0.5: after Contact */ ?>
	<?php if ( $wpec_after_account ) { ?></div><?php } ?>
	<?php if ( $wpec_after_account ) { ?>
	<div class="ec_checkout_waiting ec_checkout_waiting_classic"><p class="ec_checkout_waiting_note" role="note"><?php echo wp_kses_post( wp_easycart_checkout_signup::text( 'subscription_email_preview', 'Enter your email above to continue.' ) ); ?></p></div>
	<?php } ?>
	<div class="ec_checkout_after_account"<?php echo $wpec_after_account ? ' data-wpec-after-account="1"' : ''; ?><?php echo $wpec_after_waits ? ' data-locked="1" inert aria-hidden="true"' : ''; ?>>

	<?php /* 6.0.6 ( D8 ): when the order ships, the first address is the shipping address too ( Baymard: ask for the shipping address,
	   billing the same ), so its heading says so until "Ship to a different address" is ticked ( ec-checkout-summary.js swaps it ). The
	   fields stay billing fields. */
	if ( $wpec_ships_here ) {
		$wpec_title_both    = $this->checkout_text( 'cart_billing_information', 'cart_billing_information_title_both', 'Shipping and billing address' );
		$wpec_title_billing = wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_title' ); ?>
	<div class="ec_cart_header ec_checkout_billing_title" id="ec_checkout_billing_title" data-title-both="<?php echo esc_attr( wp_strip_all_tags( $wpec_title_both ) ); ?>" data-title-billing="<?php echo esc_attr( wp_strip_all_tags( $wpec_title_billing ) ); ?>">
		<?php echo wp_kses_post( $wpec_ship_apart ? $wpec_title_billing : $wpec_title_both ); ?>
	</div>
	<?php } else { ?>
	<div class="ec_cart_header">
		<?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_title' ); ?>
	</div>
	<?php } ?>

	<?php // ec_address_form()->print_form( $this, 'ec_cart_billing' ); ?>

	<?php if( get_option( 'ec_option_display_country_top' ) ){ ?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_country"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>*</label>
		<?php $this->display_billing_input( "country" ); ?>
		<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>
		</div>
	</div>
	<?php }?>
	<div class="ec_cart_input_row">
		<div class="ec_cart_input_left_half">
			<label for="ec_cart_billing_first_name"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ); ?>*</label>
			<?php $this->display_billing_input( "first_name" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_billing_first_name_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_first_name' ); ?>
			</div>
		</div>
		<div class="ec_cart_input_right_half">
			<label for="ec_cart_billing_last_name"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ); ?>*</label>
			<?php $this->display_billing_input( "last_name" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_billing_last_name_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_last_name' ); ?>
			</div>
		</div>
	</div>
	<?php if( get_option( 'ec_option_enable_company_name' ) ){
		$wpec_fold = ( $wpec_company_optional && $this->checkout_field_folds( 'billing', 'company_name' ) );
		if ( $wpec_fold ) {
			$this->print_field_fold_link( 'ec_cart_billing_company_name_row', 'company_name' );
		} ?>
	<div class="ec_cart_input_row<?php echo $wpec_fold ? ' ec_checkout_fold' : ''; ?>" id="ec_cart_billing_company_name_row"<?php echo $wpec_fold ? ' hidden' : ''; ?>>
		<label for="ec_cart_billing_company_name"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_company_name' ); ?><?php if ( get_option( 'ec_option_enable_company_name_required' ) ) { ?>*<?php } else { echo $this->optional_label(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
		<?php $this->display_billing_input( "company_name" ); ?>
		<?php if ( get_option( 'ec_option_enable_company_name_required' ) ) { ?>
		<div class="ec_cart_error_row" id="ec_cart_billing_company_name_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_company_name' ); ?>
		</div>
		<?php } ?>
	</div>
	<?php }?>
	<?php if( get_option( 'ec_option_collect_vat_registration_number' ) ){ ?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_vat_registration_number"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_vat_registration_number' ); ?><?php echo $this->optional_label(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
		<?php $this->display_vat_registration_number_input( ); ?>
	</div>
	<?php }?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_address"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_address' ); ?>*</label>
		<?php $this->display_billing_input( "address" ); ?>
	</div>
	<div class="ec_cart_error_row" id="ec_cart_billing_address_error">
		<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_address' ); ?>
	</div>
	<?php if( get_option( 'ec_option_use_address2' ) ){
		$wpec_fold = $this->checkout_field_folds( 'billing', 'address2' );
		if ( $wpec_fold ) {
			$this->print_field_fold_link( 'ec_cart_billing_address2_row', 'address2' );
		} ?>
	<div class="ec_cart_input_row<?php echo $wpec_fold ? ' ec_checkout_fold' : ''; ?>" id="ec_cart_billing_address2_row"<?php echo $wpec_fold ? ' hidden' : ''; ?>>
		<label for="ec_cart_billing_address2"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_address2' ); ?><?php echo $this->optional_label(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
		<?php $this->display_billing_input( "address2" ); ?>
	</div>
	<?php }?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_city"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_city' ); ?>*</label>
		<?php $this->display_billing_input( "city" ); ?>
		<div class="ec_cart_error_row" id="ec_cart_billing_city_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_city' ); ?>
		</div>
	</div>
	<div class="ec_cart_input_row">
		<div class="ec_cart_input_left_half">
			<label for="ec_cart_billing_state"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_state' ); ?><span id="ec_billing_state_required">*</span></label>
			<?php $this->display_billing_input( "state" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_billing_state_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_state' ); ?>
			</div>
		</div>
		<div class="ec_cart_input_right_half">
			<label for="ec_cart_billing_zip"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_zip' ); ?>*</label>
			<?php $this->display_billing_input( "zip" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_billing_zip_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_zip' ); ?>
			</div>
		</div>
	</div>
	<?php if( !get_option( 'ec_option_display_country_top' ) ){ ?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_country"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>*</label>
		<?php $this->display_billing_input( "country" ); ?>
		<div class="ec_cart_error_row" id="ec_cart_billing_country_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_country' ); ?>
		</div>
	</div>
	<?php }?>
	<?php if( get_option( 'ec_option_collect_user_phone' ) ){ ?>
	<div class="ec_cart_input_row">
		<label for="ec_cart_billing_phone"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_phone' ); ?><?php if( get_option( 'ec_option_user_phone_required' ) ){ ?>*<?php } else { echo $this->optional_label(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
		<?php $this->display_billing_input( "phone" ); ?>
		<?php if( get_option( 'ec_option_user_phone_required' ) ){ ?>
		<div class="ec_cart_error_row" id="ec_cart_billing_phone_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_phone' ); ?>
		</div>
		<?php }?>
	</div>
	<?php }?>

	<?php do_action( 'wpeasycart_billing_after' ); ?>
	<?php do_action( 'wpeasycart_checkout_fields', 'billing', $this ); /* 6.0.2: checkout fields ( WP EasyCart PRO ) */ ?>

	<?php if ( ! $this->shipping_address_allowed ) { ?>
		<div class="ec_cart_header">
			<?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_ship_to_different' ); ?>
		</div>
		<div class="ec_cart_no_shipping_address">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_shipping_not_alllowed' ); ?>
		</div>
	<?php } ?>

	<?php if ( $wpec_ships_here ) { ?>
	<?php /* 6.0.6 ( D7 ): a choice box like Create Account ( it was a 13px box inside a heading ). Same field, same call. */ ?>
	<div class="ec_cart_input_row ec_checkout_ship_choice">
		<label class="ec_cart_check_label ec_agree_box" for="ec_shipping_selector"><input type="checkbox" name="ec_shipping_selector" id="ec_shipping_selector" value="true" onchange="ec_update_shipping_view( );"<?php if ( $wpec_ship_apart ) { ?> checked="checked"<?php } ?> />
		<span class="ec_cart_check_text"><?php echo wp_easycart_language( )->get_text( 'cart_billing_information', 'cart_billing_information_ship_to_different' ); ?></span></label>
	</div>
	<div id="ec_shipping_form"<?php if ( $wpec_ship_apart ) { ?> style="display:block;"<?php } ?>>
		<?php /* D8: the second address names itself. */ ?>
		<div class="ec_cart_header ec_checkout_shipping_title">
			<?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_title' ); ?>
		</div>
		<?php if( get_option( 'ec_option_display_country_top' ) ){ ?>
		<div class="ec_cart_input_row">
			<label for="ec_cart_shipping_country"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>*</label>
			<?php $this->display_shipping_input( "country" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_country_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>
			</div>
		</div>
		<?php }?>
		<div class="ec_cart_input_row">
			<div class="ec_cart_input_left_half">
				<label for="ec_cart_shipping_first_name"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_first_name' ); ?>*</label>
				<?php $this->display_shipping_input( "first_name" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_shipping_first_name_error">
					<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_first_name' ); ?>
				</div>
			</div>
			<div class="ec_cart_input_right_half">
				<label for="ec_cart_shipping_last_name"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_last_name' ); ?>*</label>
				<?php $this->display_shipping_input( "last_name" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_shipping_last_name_error">
					<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_last_name' ); ?>
				</div>
			</div>
		</div>
		<?php if( get_option( 'ec_option_enable_company_name' ) ){
			$wpec_fold = ( $wpec_company_optional && $this->checkout_field_folds( 'shipping', 'company_name' ) );
			if ( $wpec_fold ) {
				$this->print_field_fold_link( 'ec_cart_shipping_company_name_row', 'company_name' );
			} ?>
		<div class="ec_cart_input_row<?php echo $wpec_fold ? ' ec_checkout_fold' : ''; ?>" id="ec_cart_shipping_company_name_row"<?php echo $wpec_fold ? ' hidden' : ''; ?>>
			<label for="ec_cart_shipping_company_name"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_company_name' ); ?><?php if ( get_option( 'ec_option_enable_company_name_required' ) ) { ?>*<?php } else { echo $this->optional_label(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
			<?php $this->display_shipping_input( "company_name" ); ?>
			<?php if ( get_option( 'ec_option_enable_company_name_required' ) ) { ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_company_name_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_company_name' ); ?>
			</div>
			<?php } ?>
		</div>
		<?php }?>
		<div class="ec_cart_input_row">
			<label for="ec_cart_shipping_address"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_address' ); ?>*</label>
			<?php $this->display_shipping_input( "address" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_address_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_address' ); ?>
			</div>
		</div>
		<?php if( get_option( 'ec_option_use_address2' ) ){
			$wpec_fold = $this->checkout_field_folds( 'shipping', 'address2' );
			if ( $wpec_fold ) {
				$this->print_field_fold_link( 'ec_cart_shipping_address2_row', 'address2' );
			} ?>
		<div class="ec_cart_input_row<?php echo $wpec_fold ? ' ec_checkout_fold' : ''; ?>" id="ec_cart_shipping_address2_row"<?php echo $wpec_fold ? ' hidden' : ''; ?>>
			<label for="ec_cart_shipping_address2"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_address2' ); ?><?php echo $this->optional_label(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
			<?php $this->display_shipping_input( "address2" ); ?>
		</div>
		<?php }?>
		<div class="ec_cart_input_row">
			<label for="ec_cart_shipping_city"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_city' ); ?>*</label>
			<?php $this->display_shipping_input( "city" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_city_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_city' ); ?>
			</div>
		</div>
		<div class="ec_cart_input_row">
			<div class="ec_cart_input_left_half">
				<label for="ec_cart_shipping_state"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_state' ); ?><span id="ec_shipping_state_required">*</span></label>
				<?php $this->display_shipping_input( "state" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_shipping_state_error">
					<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_state' ); ?>
				</div>
			</div>
			<div class="ec_cart_input_right_half">
				<label for="ec_cart_shipping_zip"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_zip' ); ?>*</label>
				<?php $this->display_shipping_input( "zip" ); ?>
				<div class="ec_cart_error_row" id="ec_cart_shipping_zip_error">
					<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_zip' ); ?>
				</div>
			</div>
		</div>
		<?php if( !get_option( 'ec_option_display_country_top' ) ){ ?>
		<div class="ec_cart_input_row">
			<label for="ec_cart_shipping_country"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>*</label>
			<?php $this->display_shipping_input( "country" ); ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_country_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_select_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_country' ); ?>
			</div>
		</div>
		<?php }?>
		<?php if( get_option( 'ec_option_collect_user_phone' ) ){ ?>
		<div class="ec_cart_input_row">
			<label for="ec_cart_shipping_phone"><?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_phone' ); ?><?php if( get_option( 'ec_option_user_phone_required' ) ){ ?>*<?php } else { echo $this->optional_label(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by optional_label(). ?></label>
			<?php $this->display_shipping_input( "phone" ); ?>
			<?php if( get_option( 'ec_option_user_phone_required' ) ){ ?>
			<div class="ec_cart_error_row" id="ec_cart_shipping_phone_error">
				<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_shipping_information', 'cart_shipping_information_phone' ); ?>
			</div>
			<?php }?>
		</div>
		<?php }?>
	</div>

	<?php }?>

	<?php do_action( 'wpeasycart_shipping_after' ); ?>
	<?php do_action( 'wpeasycart_checkout_fields', 'shipping', $this ); /* 6.0.2: checkout fields ( WP EasyCart PRO ) */ ?>

	<?php if( get_option( 'ec_option_user_order_notes' ) ){ ?>
	<div class="ec_cart_header ec_cart_notes_part">
		<?php echo wp_easycart_language( )->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_title' ); ?>
	</div>
	<div class="ec_cart_input_row ec_cart_notes_part">
		<?php echo wp_easycart_language( )->get_text( 'cart_payment_information', 'cart_payment_information_order_notes_message' ); ?>
		<textarea name="ec_order_notes" id="ec_order_notes"><?php if( $GLOBALS['ec_cart_data']->cart_data->order_notes != "" ){ echo esc_textarea( $GLOBALS['ec_cart_data']->cart_data->order_notes ); } ?></textarea>
	</div>
	<?php }?>

	<?php do_action( 'wpeasycart_order_notes_after' ); ?>
	<?php do_action( 'wpeasycart_checkout_fields', 'order_notes', $this ); /* 6.0.2: checkout fields ( WP EasyCart PRO ) */ ?>

	<?php if( get_option( 'ec_option_enable_extra_email' ) ) { ?>
	<div class="ec_cart_header">
		<?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_email_other' ); ?>
	</div>

	<div class="ec_cart_input_row">
		<label for="ec_contact_email_other"><?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_email_other_label' ); ?></label>
		<?php $this->ec_cart_display_contact_email_other_input(); ?>
		<div class="ec_cart_error_row" id="ec_contact_email_other_error">
			<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_please_enter_valid' ); ?> <?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_email' ); ?>
		</div>
	</div>
	<?php }?>

	</div><?php /* .ec_checkout_after_account */ ?>


	<?php if( wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
	<input type="hidden" id="ec_grecaptcha_response_register" name="ec_grecaptcha_response_register" value="" />
	<div class="ec_cart_input_row" data-sitekey="<?php echo esc_attr( get_option( 'ec_option_recaptcha_site_key' ) ); ?>" id="ec_account_register_recaptcha"></div>
	<?php }?>

	<?php /* 6.0.6 ( D1 ): the step's one Continue, at the end of the form at every width ( it was hidden in one column, where the summary's
	   showed under the cart, the codes and the totals ). The error line sits above it. */ ?>
	<div class="ec_cart_error_row" id="ec_checkout_error">
		<?php echo wp_easycart_language( )->get_text( 'cart_form_notices', 'cart_notice_checkout_details_errors' )?>
	</div>

	<div class="ec_cart_button_row ec_checkout_continue_row">
		<input type="submit" value="<?php if( get_option( 'ec_option_skip_shipping_page' ) || ( $this->cart->shippable_total_items <= 0 && $this->order_totals->handling_total <= 0 ) ){ ?><?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_continue_payment' ); ?><?php }else{ ?><?php echo wp_easycart_language( )->get_text( 'cart_contact_information', 'cart_contact_information_continue_shipping' ); ?><?php }?>" class="ec_cart_button ec_checkout_details_submit" onclick="<?php $ec_checkout_js_function = apply_filters( 'wpeasycart_checkout_password_js_function', 'return ec_validate_cart_details( );' ); echo esc_attr( $ec_checkout_js_function ); ?>" />
		<div class="wp-easycart-ld-ring wp-easycart-ld-spin" style="color:#fff"></div>
	</div>

	<?php if( get_option( 'ec_option_cache_prevent' ) && wp_easycart_recaptcha_ready( 'cart' ) ){ ?>
	<script type="text/javascript">
		if( jQuery( document.getElementById( 'ec_account_register_recaptcha' ) ).length ){
			var wpeasycart_register_recaptcha = grecaptcha.render( document.getElementById( 'ec_account_register_recaptcha' ), {
				'sitekey' : jQuery( document.getElementById( 'ec_grecaptcha_site_key' ) ).val( ),
				'callback' : wpeasycart_register_recaptcha_callback
			});
		}
	</script>
	<?php }?>
		
	<?php do_action( 'wp_easycart_checkout_details_left_end', $this ); ?>

</div>

<?php /* 6.0.6: the order summary ( D2–D5 ), shared with the shipping step. */
$this->display_checkout_summary( 'checkout_info' ); ?>

</div><?php /* .ec_checkout_step */ ?>

<?php do_action( 'wpeasycart_checkout_details_after' ); ?>

<?php $this->display_page_one_form_end(); ?>

<?php if( get_option( 'ec_option_cache_prevent' ) ){ ?>
<script type="text/javascript">
	wpeasycart_cart_billing_country_update( );
	wpeasycart_cart_shipping_country_update( );
	jQuery( document.getElementById( 'ec_cart_billing_country' ) ).change( wpeasycart_cart_billing_country_update );
	jQuery( document.getElementById( 'ec_cart_shipping_country' ) ).change( wpeasycart_cart_shipping_country_update );
</script>
<?php }?>

<div style="clear:both;"></div>
<?php if ( function_exists( 'wp_easycart_checkout_policy_links' ) ) { wp_easycart_checkout_policy_links(); } /* 6.0.7: the store's policy pages ( D22 ) */ ?>
<div id="ec_current_media_size"></div>