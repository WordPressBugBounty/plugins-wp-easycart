<?php
/**
 * Account > Subscription details.
 *
 * 6.0.0: card layout. Actions only render when ec_subscription::customer_can() allows them for the
 * subscription's status and gateway ( the same check refuses the change server-side ). The class names the
 * storefront script toggles are unchanged: .ec_account_subscription_details_card_change,
 * .ec_account_subscription_details_plan_change, .ec_account_subscription_upgrade_row and
 * .ec_account_subscription_details_payment_form, plus the #ec_submit_update_form form.
 *
 * 6.0.5: the card shown is the one this subscription bills ( wp_easycart_subscription_cards ), the card form asks which
 * subscriptions take the new card ( ec_card_apply: this | some | all, posted as apply_to + subscription_ids ), and past payments
 * show ten at a time ( Load more, ec-account-subscriptions.js ) with a link to every order.
 *
 * Available: $this ( ec_accountpage ), $this->subscription ( ec_subscription ), $GLOBALS['ec_user'].
 */
$ec_sub             = $this->subscription;
$ec_sub_status      = $ec_sub->get_display_status_key(); /* 6.0.3: trialing during a free trial */
$ec_sub_trial       = $ec_sub->in_trial();
$ec_sub_ended       = $ec_sub->is_canceled();
$ec_sub_can_payment = $ec_sub->can_update_payment_method();
$ec_sub_can_plan    = $ec_sub->can_change_plan();
$ec_sub_can_cancel  = $ec_sub->can_cancel();
$ec_sub_details     = $ec_sub->get_purchase_details();
$ec_sub_price       = $ec_sub->get_price_parts();
$ec_sub_image       = wp_easycart_product_photos::src( $ec_sub->get_image_url(), 'subscription' );
$ec_sub_next        = $ec_sub->get_next_payment_timestamp();
$ec_sub_last        = $ec_sub->get_last_payment_timestamp();
$ec_sub_start       = $ec_sub->get_start_timestamp();
$ec_sub_payments    = ( is_array( $ec_sub->past_payments ) ) ? $ec_sub->past_payments : array();
$ec_sub_has_options = ( $ec_sub_details && ( count( $ec_sub_details['options'] ) > 0 || $ec_sub_details['signup_fee'] > 0 ) );
$ec_sub_order_ids   = array();
foreach ( $ec_sub_payments as $ec_sub_payment ) {
	$ec_sub_order_ids[] = (int) $ec_sub_payment->order_id;
}
$ec_sub_title = wp_easycart_language()->convert_text( $ec_sub->title );
/* 6.0.5: the card this subscription bills ( wp_easycart_subscription_cards: recorded, else asked of Stripe once ); the account's last card
 * only when that is not known. The customer's other subscriptions it can also move to a new card. */
$ec_sub_cards  = class_exists( 'wp_easycart_subscription_cards' );
$ec_sub_card   = ( $ec_sub_cards && 'paypal' !== $ec_sub->subscription_type ) ? wp_easycart_subscription_cards::card( $ec_sub ) : null;
if ( ! $ec_sub_card && '' != $GLOBALS['ec_user']->last4 ) {
	$ec_sub_card = array(
		'id'        => '',
		'brand'     => (string) $GLOBALS['ec_user']->card_type,
		'last4'     => (string) $GLOBALS['ec_user']->last4,
		'exp_month' => 0,
		'exp_year'  => 0,
	);
}
$ec_sub_card_brand = '';
if ( $ec_sub_card ) {
	$ec_sub_card_brand = ( $ec_sub_cards ) ? wp_easycart_subscription_cards::brand_label( $ec_sub_card['brand'] ) : $ec_sub_card['brand'];
	$ec_sub_card_brand = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $ec_sub_card_brand ) : strtoupper( $ec_sub_card_brand );
}
$ec_sub_others = ( $ec_sub_cards && $ec_sub_can_payment ) ? wp_easycart_subscription_cards::others( (int) $ec_sub->subscription_id, (int) $GLOBALS['ec_cart_data']->cart_data->user_id ) : array();
/* 6.0.5: past payments ten at a time ( Load more ), newest first, with a link to every order. */
$ec_sub_history          = array_reverse( $ec_sub_payments );
$ec_sub_history_per_page = max( 1, (int) apply_filters( 'wp_easycart_subscription_payments_per_page', 10, $ec_sub ) );
/* 6.0.4: across the page's width under breadcrumbs ( they replace the back link ), no account menu ( .ec_account_details_v2 ); an Elementor account widget keeps the older markup. */
$ec_account_modern = $this->account_modern();
?>
<section class="ec_account_page ec_account_subscription_v2 ec_account_subscription_status_<?php echo esc_attr( $ec_sub_status ); ?><?php echo ( $ec_account_modern ) ? ' ec_account_v2 ec_account_details_v2' : ''; ?>" id="ec_account_subscription_details">
	<?php if ( $ec_account_modern ) { ?>
	<div class="ec_account_left ec_account_main_v2">
	<?php $this->display_account_crumbs( $this->account_crumb_trail( 'subscription_details', wp_strip_all_tags( $ec_sub_title ) ) ); ?>
	<?php } else { ?>

	<div class="ec_account_subscription_v2_back">
		<a href="<?php echo esc_url( wpeasycart_links()->get_account_page( 'subscriptions' ) ); ?>">&larr; <?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_back', 'Back to subscriptions' ) ); ?></a>
	</div>
	<?php } ?>

	<?php do_action( 'wpeasycart_account_subscription_details_before', $ec_sub ); ?>

	<?php if ( $ec_sub_ended ) { ?>
	<div class="ec_account_subscription_v2_notice is-ended"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_ended_notice', 'This subscription has ended. The payment method and plan can no longer be changed.' ) ); ?></div>
	<?php } else if ( 'canceling' == $ec_sub_status ) { ?>
	<div class="ec_account_subscription_v2_notice is-canceling"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_canceling_notice', 'This subscription will not renew. It stays active until the end of the current billing period.' ) ); ?></div>
	<?php } else if ( 'past_due' == $ec_sub_status && $ec_sub_can_payment ) { ?>
	<div class="ec_account_subscription_v2_notice is-past-due"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_past_due_notice', 'Your last payment did not go through. Update your payment method to keep this subscription active.' ) ); ?></div>
	<?php } else if ( $ec_sub_trial && $ec_sub_next ) { ?>
	<div class="ec_account_subscription_v2_notice is-trial"><?php echo wp_easycart_escape_html( str_replace( array( '[date]', '[price]' ), array( esc_html( ec_subscription::format_date( $ec_sub_next ) ), esc_html( $ec_sub_price['amount'] ) ), ec_subscription::get_text( 'subscription_details_trial_notice', 'Your free trial ends on [date]. Your first payment of [price] is taken then.' ) ) ); ?></div>
	<?php } ?>

	<div class="ec_account_subscription_v2_grid">

		<div class="ec_account_subscription_v2_card ec_account_subscription_v2_summary">
			<div class="ec_account_subscription_v2_product">
				<div class="ec_account_subscription_v2_media">
					<?php if ( '' != $ec_sub_image ) { ?>
					<img src="<?php echo esc_url( $ec_sub_image ); ?>" alt="<?php echo esc_attr( wp_strip_all_tags( $ec_sub_title ) ); ?>" />
					<?php } else { ?>
					<span class="ec_account_subscription_v2_media_placeholder" aria-hidden="true"><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( $ec_sub_title ), 0, 1 ) : substr( wp_strip_all_tags( $ec_sub_title ), 0, 1 ) ); ?></span>
					<?php } ?>
				</div>
				<div class="ec_account_subscription_v2_heading">
					<span class="ec_account_subscription_v2_badge is-<?php echo esc_attr( $ec_sub_status ); ?>"><?php echo wp_easycart_escape_html( $ec_sub->get_status_label() ); ?></span>
					<h3 class="ec_account_subscription_title"><?php echo wp_easycart_escape_html( $ec_sub_title ); ?></h3>
					<div class="ec_account_subscription_v2_price">
						<span class="ec_account_subscription_v2_amount"><?php echo esc_html( $ec_sub_price['amount'] ); ?></span><span class="ec_account_subscription_v2_period"><?php echo esc_html( $ec_sub_price['period'] ); ?></span>
					</div>
					<?php if ( (int) $ec_sub->quantity > 1 ) { ?>
					<div class="ec_account_subscription_v2_quantity"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_quantity', 'Quantity' ) ); ?>: <?php echo (int) $ec_sub->quantity; ?></div>
					<?php } ?>
				</div>
			</div>

			<dl class="ec_account_subscription_v2_facts">
				<?php if ( $ec_sub_next && in_array( $ec_sub_status, array( 'active', 'trialing', 'past_due', 'incomplete' ), true ) ) { ?>
				<div class="ec_account_subscription_v2_fact ec_account_subscription_row_next_bill">
					<dt><?php echo wp_easycart_escape_html( $ec_sub_trial ? ec_subscription::get_text( 'subscription_details_trial_ends', 'Trial ends' ) : wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_next_billing' ) ); ?></dt>
					<dd><?php echo esc_html( ec_subscription::format_date( $ec_sub_next ) ); ?></dd>
				</div>
				<?php } else if ( $ec_sub_next && 'canceling' == $ec_sub_status ) { ?>
				<div class="ec_account_subscription_v2_fact">
					<dt><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_ends', 'Ends' ) ); ?></dt>
					<dd><?php echo esc_html( ec_subscription::format_date( $ec_sub_next ) ); ?></dd>
				</div>
				<?php } else if ( $ec_sub_ended && $ec_sub_next && $ec_sub_next <= time() ) { ?>
				<div class="ec_account_subscription_v2_fact">
					<dt><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_ended', 'Ended' ) ); ?></dt>
					<dd><?php echo esc_html( ec_subscription::format_date( $ec_sub_next ) ); ?></dd>
				</div>
				<?php } ?>
				<?php if ( $ec_sub_last && ( ! $ec_sub_trial || $ec_sub->has_paid() ) ) { /* 6.0.3: a trial's $0 invoice is not a payment */ ?>
				<div class="ec_account_subscription_v2_fact">
					<dt><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_last_payment' ) ); ?></dt>
					<dd><?php echo esc_html( ec_subscription::format_date( $ec_sub_last ) ); ?></dd>
				</div>
				<?php } ?>
				<?php if ( $ec_sub_start ) { ?>
				<div class="ec_account_subscription_v2_fact">
					<dt><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_started', 'Started' ) ); ?></dt>
					<dd><?php echo esc_html( ec_subscription::format_date( $ec_sub_start ) ); ?></dd>
				</div>
				<?php } ?>
			</dl>

			<?php if ( $ec_sub->has_membership_page() && ! $ec_sub_ended ) { ?>
			<div class="ec_account_subscription_v2_membership"><?php $ec_sub->display_membership_page_link( wp_easycart_language()->get_text( 'cart_success', 'cart_payment_complete_line_5' ) ); ?></div>
			<?php } ?>
		</div>

		<div class="ec_account_subscription_v2_side">
			<div class="ec_account_subscription_v2_card ec_account_subscription_v2_payment">
				<h4 class="ec_account_subscription_v2_card_title"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_current_billing' ) ); ?></h4>
				<div class="ec_account_subscription_v2_pm ec_account_subscription_details_card">
					<?php if ( $ec_sub_card ) { ?>
					<span class="ec_account_subscription_v2_brand"><?php echo esc_html( $ec_sub_card_brand ); ?></span>
					<?php if ( '' !== (string) $ec_sub_card['last4'] ) { ?>
					<span class="ec_account_subscription_v2_last4">&bull;&bull;&bull;&bull; <?php echo esc_html( $ec_sub_card['last4'] ); ?></span>
					<?php } ?>
					<?php if ( $ec_sub_cards && '' !== wp_easycart_subscription_cards::expiry( $ec_sub_card ) ) { ?>
					<?php $ec_sub_card_expired = wp_easycart_subscription_cards::is_expired( $ec_sub_card ); ?>
					<span class="ec_account_subscription_v2_card_expiry<?php echo ( $ec_sub_card_expired ) ? ' is-expired' : ''; ?>"><?php echo esc_html( wp_easycart_subscription_cards::text( ( $ec_sub_card_expired ) ? 'subscription_details_card_expired' : 'subscription_details_card_expires', array( 'date' => wp_easycart_subscription_cards::expiry( $ec_sub_card ) ) ) ); ?></span>
					<?php } ?>
					<?php } else { ?>
					<span class="ec_account_subscription_v2_muted"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_no_card', 'No card on file' ) ); ?></span>
					<?php } ?>
				</div>
				<?php if ( $ec_sub_can_payment ) { ?>
				<a href="#" role="button" class="ec_account_subscription_details_card_change ec_account_subscription_v2_button" aria-controls="ec_account_subscription_v2_payment_panel" aria-expanded="false" onclick="return ec_show_update_subscription_payment();"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'cart_payment_information', 'cart_change_payment_method' ) ); ?></a>
				<?php } ?>
			</div>

			<?php if ( $ec_sub_can_plan || $ec_sub_can_cancel ) { ?>
			<div class="ec_account_subscription_v2_card ec_account_subscription_v2_manage">
				<h4 class="ec_account_subscription_v2_card_title"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_manage', 'Manage subscription' ) ); ?></h4>
				<?php if ( $ec_sub_can_plan ) { ?>
				<a href="#" role="button" class="ec_account_subscription_details_plan_change ec_account_subscription_v2_button" aria-controls="ec_account_subscription_v2_plan_panel" aria-expanded="false" onclick="return ec_show_update_subscription_details();"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_change_plan' ) ); ?></a>
				<?php if ( method_exists( $ec_sub, 'has_level_choices' ) && $ec_sub->has_level_choices() ) { /* 6.0.5: the usage level ( Change subscribers ) */ ?>
				<a href="#" role="button" class="ec_account_subscription_details_level_change ec_account_subscription_v2_button" aria-controls="ec_account_subscription_v2_plan_panel" aria-expanded="false" onclick="return ( typeof ec_show_update_subscription_level === 'function' ) ? ec_show_update_subscription_level() : ec_show_update_subscription_details();"><?php echo esc_html( wp_easycart_subscription_levels::change_label( (int) $ec_sub->product_id ) ); ?></a>
				<?php } ?>
				<?php } ?>
				<?php if ( $ec_sub_can_cancel ) { ?>
				<div class="ec_account_subscription_details_cancel">
					<div class="ec_account_subscription_details_cancel_button"><?php $ec_sub->display_cancel_form( wp_easycart_language()->get_text( 'account_subscriptions', 'cancel_subscription_button' ), wp_easycart_language()->get_text( 'account_subscriptions', 'cancel_subscription_confirm_text' ) ); ?></div>
				</div>
				<?php } ?>
			</div>
			<?php } ?>
		</div>

		<?php if ( $ec_sub_can_payment || $ec_sub_can_plan ) { ?>
		<?php $ec_sub_update_nonce = wp_create_nonce( 'wp-easycart-get-stripe-update-customer-card-' . $GLOBALS['ec_cart_data']->ec_cart_id ); ?>
		<div class="ec_account_subscription_details_form_container ec_account_subscription_v2_panels" id="ec_account_subscription_v2_panels">
			<?php $this->display_subscription_update_form_start(); ?>

			<?php if ( $ec_sub_can_plan ) { ?>
			<?php
			$ec_sub_choices   = $ec_sub->get_plan_choices();
			/* 6.0.3: changes are previewed and confirmed ( wp_easycart_subscription_changes ); each plan says when it starts. */
			$ec_sub_previewed = ( class_exists( 'wp_easycart_subscription_changes' ) && wp_easycart_subscription_changes::active() );
			$ec_sub_intervals = array();
			foreach ( $ec_sub_choices as $ec_sub_choice ) {
				$ec_sub_intervals[ $ec_sub_choice['interval'] ] = true;
			}
			/* Monthly / Yearly tabs when the plans are sold both ways ( a plan group ). */
			$ec_sub_tabs = ( 2 === count( $ec_sub_intervals ) && isset( $ec_sub_intervals['M1'] ) && isset( $ec_sub_intervals['Y1'] ) );
			$ec_sub_tab  = ( 'Y1' === $ec_sub->bill_period . max( 1, (int) $ec_sub->bill_length ) ) ? 'Y1' : 'M1';
			?>
			<div class="ec_account_subscription_upgrade_row ec_account_subscription_v2_card ec_account_subscription_v2_panel" id="ec_account_subscription_v2_plan_panel" role="region" aria-labelledby="ec_account_subscription_v2_plan_heading" data-current-plan="<?php echo esc_attr( (int) $ec_sub->product_id ); ?>" data-current-quantity="<?php echo esc_attr( max( 1, (int) $ec_sub->quantity ) ); ?>" data-current-interval="<?php echo esc_attr( $ec_sub->bill_period . max( 1, (int) $ec_sub->bill_length ) ); ?>" data-current-level="<?php echo esc_attr( isset( $ec_sub->usage_level ) ? (string) $ec_sub->usage_level : '' ); ?>"<?php echo ( $ec_sub_previewed ) ? ' data-change-preview="1" data-subscription="' . esc_attr( (int) $ec_sub->subscription_id ) . '"' : ''; ?>>
				<h4 class="ec_account_subscription_v2_card_title ec_account_subscription_v2_panel_title" id="ec_account_subscription_v2_plan_heading" tabindex="-1"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_change_plan' ) ); ?></h4>

				<input type="hidden" name="ec_selected_plan" id="ec_selected_plan" value="<?php echo esc_attr( (int) $ec_sub->product_id ); ?>" />

				<?php if ( count( $ec_sub_choices ) > 0 ) { ?>
				<?php if ( $ec_sub_tabs ) { ?>
				<div class="ec_account_subscription_v2_tabs" role="tablist" aria-label="<?php echo esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_change_plan' ) ) ); ?>">
					<?php foreach ( array( 'M1' => 'subscription_change_monthly', 'Y1' => 'subscription_change_yearly' ) as $ec_sub_tab_key => $ec_sub_tab_text ) { ?>
					<button type="button" role="tab" class="ec_account_subscription_v2_tab<?php echo ( $ec_sub_tab === $ec_sub_tab_key ) ? ' is-active' : ''; ?>" data-ec-sub-tab="<?php echo esc_attr( $ec_sub_tab_key ); ?>" aria-selected="<?php echo ( $ec_sub_tab === $ec_sub_tab_key ) ? 'true' : 'false'; ?>"><?php echo esc_html( wp_easycart_subscription_changes::text( $ec_sub_tab_text ) ); ?></button>
					<?php } ?>
				</div>
				<?php } ?>
				<fieldset class="ec_account_subscription_v2_plans">
					<legend class="ec_account_subscription_v2_sr"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_change_plan' ) ); ?></legend>
					<?php foreach ( $ec_sub_choices as $ec_sub_choice ) { ?>
					<label class="ec_account_subscription_v2_plan<?php echo ( $ec_sub_choice['current'] ) ? ' is-current is-selected' : ''; ?>"<?php echo ( isset( $ec_sub_choice['interval'] ) ) ? ' data-interval="' . esc_attr( $ec_sub_choice['interval'] ) . '"' : ''; ?><?php echo ( $ec_sub_tabs && $ec_sub_choice['interval'] !== $ec_sub_tab ) ? ' hidden' : ''; ?>>
						<input type="radio" name="ec_account_subscription_plan_choice" value="<?php echo esc_attr( $ec_sub_choice['product_id'] ); ?>"<?php checked( $ec_sub_choice['current'] ); ?><?php echo ( isset( $ec_sub_choice['interval'] ) ) ? ' data-interval="' . esc_attr( $ec_sub_choice['interval'] ) . '"' : ''; ?><?php echo ( isset( $ec_sub_choice['when'] ) ) ? ' data-when="' . esc_attr( $ec_sub_choice['when'] ) . '"' : ''; ?><?php echo method_exists( 'wp_easycart_subscription_levels', 'choice_attributes' ) ? wp_easycart_subscription_levels::choice_attributes( $ec_sub, (int) $ec_sub_choice['product_id'] ) : ''; /* 6.0.6: a per-seat plan's fewest, most and step ( escaped ) */ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as they are built. ?> />
						<span class="ec_account_subscription_v2_plan_text">
							<span class="ec_account_subscription_v2_plan_name"><?php echo wp_easycart_escape_html( $ec_sub_choice['title'] ); ?></span>
							<span class="ec_account_subscription_v2_plan_price"><?php echo esc_html( $ec_sub_choice['amount'] ); ?><span class="ec_account_subscription_v2_period"><?php echo esc_html( $ec_sub_choice['period'] ); ?></span></span>
							<?php if ( $ec_sub_previewed && ! empty( $ec_sub_choice['note'] ) ) { ?>
							<span class="ec_account_subscription_v2_plan_note is-<?php echo esc_attr( $ec_sub_choice['when'] ); ?>"><?php echo esc_html( $ec_sub_choice['note'] ); ?></span>
							<?php } ?>
						</span>
						<?php if ( $ec_sub_choice['current'] ) { ?>
						<span class="ec_account_subscription_v2_plan_tag"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_current_plan', 'Current plan' ) ); ?></span>
						<?php } ?>
					</label>
					<?php } ?>
				</fieldset>
				<?php } ?>

				<?php if ( method_exists( $ec_sub, 'has_level_choices' ) && $ec_sub->has_level_choices() ) { /* 6.0.5: another usage level of this plan ( more now, fewer at renewal ) */ wp_easycart_subscription_levels::print_account_field( $ec_sub ); } ?>

				<?php
				/* 6.0.6 ( #514 ): a plan priced per unit ( seats ) follows its change setting here: "more only" starts the quantity at the
				 * units the subscription has, "not in My Account" shows no quantity and says whom to ask; the number stays within the
				 * plan's fewest and most units, in its steps ( the units it has can always be kept ). */
				$ec_sub_qty = array_merge(
					array(
						'show'   => ( function_exists( 'wp_easycart_subscription_quantity_allowed' ) ? wp_easycart_subscription_quantity_allowed( (int) $ec_sub->product_id ) : ! get_option( 'ec_option_subscription_one_only' ) ),
						'min'    => 1,
						'max'    => 1000000,
						'step'   => 1,
						'change' => '',
						'note'   => '',
						'range'  => '',
					),
					method_exists( 'wp_easycart_subscription_levels', 'account_quantity' ) ? wp_easycart_subscription_levels::account_quantity( $ec_sub ) : array()
				);
				?>
				<?php if ( $ec_sub_qty['show'] ) { ?>
				<div class="ec_account_subscription_v2_field<?php echo ( '' !== $ec_sub_qty['note'] ) ? ' ec_account_subscription_v2_units' : ''; ?>">
					<label class="ec_account_subscription_v2_label" for="ec_quantity_<?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_quantity', 'Quantity' ) ); ?></label>
					<div class="ec_account_subscription_v2_stepper">
						<button type="button" class="ec_account_subscription_v2_step" data-ec-sub-step="-1" aria-controls="ec_quantity_<?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>" aria-label="<?php echo esc_attr( ec_subscription::get_text( 'subscription_details_decrease_quantity', 'Decrease quantity' ) ); ?>"<?php disabled( (int) $ec_sub->quantity <= (int) $ec_sub_qty['min'] ); ?>>&minus;</button>
						<input type="number" value="<?php echo esc_attr( max( 1, (int) $ec_sub->quantity ) ); ?>" id="ec_quantity_<?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>" name="ec_quantity" autocomplete="off" step="<?php echo esc_attr( max( 1, (int) $ec_sub_qty['step'] ) ); ?>" min="<?php echo esc_attr( max( 1, (int) $ec_sub_qty['min'] ) ); ?>" max="<?php echo esc_attr( max( 1, (int) $ec_sub_qty['max'] ) ); ?>" inputmode="numeric" class="ec_quantity ec_account_subscription_v2_qty" aria-describedby="ec_account_subscription_v2_qty_error<?php echo ( '' !== $ec_sub_qty['note'] ) ? ' ec_account_subscription_v2_qty_hint' : ''; ?>" />
						<button type="button" class="ec_account_subscription_v2_step" data-ec-sub-step="1" aria-controls="ec_quantity_<?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>" aria-label="<?php echo esc_attr( ec_subscription::get_text( 'subscription_details_increase_quantity', 'Increase quantity' ) ); ?>"<?php disabled( (int) $ec_sub->quantity >= (int) $ec_sub_qty['max'] ); ?>>+</button>
					</div>
					<?php if ( '' !== $ec_sub_qty['note'] ) { ?>
					<p class="ec_account_subscription_v2_hint" id="ec_account_subscription_v2_qty_hint"><?php echo esc_html( $ec_sub_qty['note'] ); ?></p>
					<?php } ?>
					<div class="ec_account_subscription_v2_field_error ec_account_subscription_v2_qty_error" id="ec_account_subscription_v2_qty_error" role="alert"<?php echo ( 'up' === $ec_sub_qty['change'] && '' !== $ec_sub_qty['note'] ) ? ' data-ec-sub-min-text="' . esc_attr( $ec_sub_qty['note'] ) . '"' : ''; ?><?php echo ( '' !== $ec_sub_qty['range'] ) ? ' data-ec-sub-range-text="' . esc_attr( $ec_sub_qty['range'] ) . '"' : ''; ?> hidden><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_quantity_invalid', 'Enter a quantity of 1 or more.' ) ); ?></div>
				</div>
				<?php } elseif ( '' !== $ec_sub_qty['note'] ) { ?>
				<div class="ec_account_subscription_v2_field ec_account_subscription_v2_units">
					<p class="ec_account_subscription_v2_hint"><?php echo esc_html( $ec_sub_qty['note'] ); ?></p>
				</div>
				<?php } ?>

				<?php if ( $ec_sub_previewed ) { ?>
				<?php /* 6.0.3: Review change asks Stripe what the change costs and when it starts; the customer confirms it here. */ ?>
				<div class="ec_account_subscription_v2_review" role="status" aria-live="polite" hidden>
					<p class="ec_account_subscription_v2_review_text"></p>
					<div class="ec_account_subscription_v2_actions">
						<button type="button" class="ec_account_subscription_v2_primary" data-ec-sub-change-confirm="1"><?php echo esc_html( wp_easycart_subscription_changes::text( 'subscription_change_confirm' ) ); ?></button>
						<button type="button" class="ec_account_subscription_v2_secondary" data-ec-sub-change-back="1"><?php echo esc_html( wp_easycart_subscription_changes::text( 'subscription_change_back' ) ); ?></button>
					</div>
				</div>
				<div class="ec_account_subscription_v2_field_error ec_account_subscription_v2_change_error" role="alert" hidden></div>
				<?php } else { ?>
				<div class="ec_account_subscription_details_notice ec_account_subscription_v2_info"><?php /* 6.0.2: says what a plan change really does ( Stripe applies it at once; with proration the difference is on the next bill ) */ echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_plan_notice', 'Plan changes take effect right away. Your next bill shows the new price and any charge or credit for the rest of the current period.' ) ); ?></div>
				<?php /* 6.0.3: a plan that bills on another interval is charged at once ( Stripe starts a new billing period ); ec-account-subscriptions.js shows this one instead. */ ?>
				<div class="ec_account_subscription_details_notice ec_account_subscription_v2_info ec_account_subscription_v2_interval_notice" style="display:none;"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_interval_notice', 'This plan bills on a different schedule, so it starts a new billing period today: you pay the new price now, less the unused part of your current period.' ) ); ?></div>
				<?php } ?>

				<div class="ec_account_subscription_v2_actions ec_account_subscription_v2_plan_actions">
					<input type="submit" class="ec_account_subscription_v2_primary" data-ec-sub-save="plan" disabled="disabled" value="<?php echo esc_attr( ( $ec_sub_previewed ) ? wp_easycart_subscription_changes::text( 'subscription_change_review' ) : wp_easycart_language()->get_text( 'account_subscriptions', 'save_changes_button' ) ); ?>" onclick="return ( typeof ec_account_subscription_save_plan === 'function' ) ? ec_account_subscription_save_plan( this, <?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>, '<?php echo esc_attr( $ec_sub_update_nonce ); ?>' ) : ec_update_subscription_info( <?php echo esc_attr( (int) $ec_sub->subscription_id ); ?>, '<?php echo esc_attr( $ec_sub_update_nonce ); ?>' );" />
					<button type="button" class="ec_account_subscription_v2_secondary" data-ec-sub-close="plan" onclick="if ( typeof ec_account_subscription_close_panel !== 'function' ) { jQuery( '.ec_account_subscription_upgrade_row' ).hide(); jQuery( '.ec_account_subscription_details_plan_change' ).show(); }"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_close', 'Close' ) ); ?></button>
				</div>
			</div>
			<?php } ?>

			<?php if ( $ec_sub_can_payment ) { ?>
			<div class="ec_account_subscription_details_payment_form ec_account_subscription_v2_card ec_account_subscription_v2_panel" id="ec_account_subscription_v2_payment_panel" role="region" aria-labelledby="ec_account_subscription_v2_payment_heading">
				<h4 class="ec_account_subscription_details_title ec_account_subscription_v2_card_title ec_account_subscription_v2_panel_title" id="ec_account_subscription_v2_payment_heading" tabindex="-1"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_payment_method' ) ); ?></h4>
				<div class="ec_account_subscription_details_address"></div>

				<div class="form-row ec_account_subscription_v2_field ec_account_subscription_v2_card_row">
					<span class="ec_account_subscription_v2_label" id="ec_account_subscription_v2_card_label"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_card_label', 'Card details' ) ); ?></span>
					<div id="ec_stripe_card_row" class="ec_account_subscription_v2_stripe" role="group" aria-labelledby="ec_account_subscription_v2_card_label">
						<!-- a Stripe Element will be inserted here. -->
					</div>

					<!-- Used to display form errors -->
					<div id="ec_card_errors" class="ec_account_subscription_v2_field_error" role="alert"></div>
				</div>

				<?php if ( count( $ec_sub_others ) > 0 ) { ?>
				<?php /* 6.0.5: the new card moves this subscription, and the customer's other subscriptions only when they choose them. */ ?>
				<fieldset class="ec_account_subscription_v2_field ec_account_subscription_v2_apply" id="ec_account_subscription_v2_apply">
					<legend class="ec_account_subscription_v2_label"><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply' ) ); ?></legend>
					<label class="ec_account_subscription_v2_apply_choice"><input type="radio" name="ec_card_apply" value="this" checked="checked" /> <span><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_this' ) ); ?></span></label>
					<?php if ( count( $ec_sub_others ) > 1 ) { ?>
					<label class="ec_account_subscription_v2_apply_choice"><input type="radio" name="ec_card_apply" value="some" aria-controls="ec_account_subscription_v2_apply_list" /> <span><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_some' ) ); ?></span></label>
					<?php /* 6.0.5: the list sits under its own choice. */ ?>
					<fieldset class="ec_account_subscription_v2_apply_list" id="ec_account_subscription_v2_apply_list" hidden>
						<legend class="ec_account_subscription_v2_sr"><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_others' ) ); ?></legend>
						<?php foreach ( $ec_sub_others as $ec_sub_other ) { ?>
						<label class="ec_account_subscription_v2_apply_item">
							<input type="checkbox" name="ec_card_apply_ids[]" value="<?php echo esc_attr( (int) $ec_sub_other['id'] ); ?>" />
							<span class="ec_account_subscription_v2_apply_name"><?php echo esc_html( $ec_sub_other['title'] ); ?></span>
							<?php if ( $ec_sub_other['card'] ) { ?>
							<span class="ec_account_subscription_v2_apply_card"><?php echo esc_html( wp_easycart_subscription_cards::label( $ec_sub_other['card'] ) ); ?></span>
							<?php } ?>
						</label>
						<?php } ?>
					</fieldset>
					<div class="ec_account_subscription_v2_field_error ec_account_subscription_v2_apply_error" id="ec_account_subscription_v2_apply_error" role="alert" hidden><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_none' ) ); ?></div>
					<?php } ?>
					<label class="ec_account_subscription_v2_apply_choice"><input type="radio" name="ec_card_apply" value="all" /> <span><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_all', array( 'count' => count( $ec_sub_others ) + 1 ) ) ); ?></span></label>
				</fieldset>
				<?php } ?>

				<?php /* 6.0.4: the busy card the checkout and the subscription page show ( .wpec-busy in ec-store.css ), in place of the 2015 dark cover; the position stays inline for store copies of ec-store.css from before it. */ ?>
				<div id="stripe-success-cover" class="wpec-busy ec_account_subscription_wait" style="display:none; position:fixed; top:0; right:0; bottom:0; left:0; z-index:999990;">
					<div class="wpec-busy-card" role="status" aria-live="polite">
						<span class="wpec-busy-spinner" aria-hidden="true"></span>
						<span class="wpec-busy-status"><?php echo esc_html( function_exists( 'wp_easycart_checkout_wait_text' ) ? wp_easycart_checkout_wait_text( 'saving' ) : '' ); ?></span>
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
					$stripe_payment_intent_client_secret = $this->get_stripe_intent_client_secret();
					?>
					jQuery( document.getElementById( 'stripe-success-cover' ) ).appendTo( document.body );
					<?php
					if ( class_exists( 'wp_easycart_stripe_unavailable' ) ) {
						echo wp_easycart_stripe_unavailable::js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script with wp_json_encode() settings.
						/* 6.0.5: Stripe started no card check ( the server could not reach it, or Stripe refused ), and checkout protection did not hold
						   it back: the card form's place says why it can't be updated now, and Save stops there ( it reloaded the page for good ). */
						if ( '' === $stripe_payment_intent_client_secret && ( ! class_exists( 'wp_easycart_checkout_guard' ) || wp_easycart_checkout_guard::card_update_allowed() ) ) {
							echo wp_easycart_stripe_unavailable::call( 'null', '#ec_stripe_card_row', "document.getElementById( 'ec_submit_update_form' )" ) . ' if ( false ) '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script.
						}
					}
					?>try {
						var clientSecret = '<?php echo esc_attr( $stripe_payment_intent_client_secret ); ?>';
						var stripe = Stripe( '<?php echo esc_attr( $pkey ); ?>' );
						var elements = stripe.elements( );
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
						/* 6.0.9 ( issue #950 ): no postal box in the card field. Stripe formats that box from the card number ( a US card asks a */
						/* five-digit ZIP ), so a customer living in another country than their card's could not save it. The account's billing */
						/* address goes with the card instead, as checkout sends it ( wp_easycart_subscription_cards::billing_details() ). */
						var wpecCardBilling = <?php echo ( class_exists( 'wp_easycart_subscription_cards' ) && method_exists( 'wp_easycart_subscription_cards', 'billing_details_js' ) ) ? wp_easycart_subscription_cards::billing_details_js() : '{}'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON object from wp_json_encode() with JSON_HEX_TAG / AMP / APOS / QUOT. ?>;
						var card = elements.create( 'card', { style: style, hidePostalCode: true } );
						card.mount( '#ec_stripe_card_row' );
						card.addEventListener( 'change', function( event ){
							var displayError = document.getElementById( 'ec_card_errors' );
							var saveButton = document.getElementById( 'ec_account_subscription_v2_card_save' );
							if( event.error ){
								displayError.textContent = event.error.message;
							}else{
								displayError.textContent = '';
							}
							jQuery( displayError ).show( );
							jQuery( document.getElementById( 'ec_stripe_card_row' ) ).toggleClass( 'is-invalid', !! event.error ).toggleClass( 'is-complete', !! event.complete );
							if ( saveButton ) {
								saveButton.disabled = ! event.complete;
							}
						} );
						var form = document.getElementById( 'ec_submit_update_form' );
						form.addEventListener( 'submit', function( event ){
							var payment_method = "credit_card";
							event.preventDefault( );
							var termsBox = document.getElementById( 'ec_terms_agree' );
							if ( termsBox && 'checkbox' === termsBox.type && ! termsBox.checked ) {
								jQuery( document.getElementById( 'ec_terms_error' ) ).show( );
								return;
							}
							jQuery( document.getElementById( 'ec_terms_error' ) ).hide( );
							/* 6.0.5: which subscriptions take the new card ( this one, the ones chosen, or all ). */
							var applyTo = jQuery( 'input[name="ec_card_apply"]:checked' ).val( ) || 'this';
							var applyIds = [];
							if ( 'some' === applyTo ) {
								jQuery( 'input[name="ec_card_apply_ids[]"]:checked' ).each( function( ){ applyIds.push( this.value ); } );
								if ( ! applyIds.length ) {
									jQuery( document.getElementById( 'ec_account_subscription_v2_apply_error' ) ).removeAttr( 'hidden' ).show( );
									return;
								}
							}
							jQuery( document.getElementById( 'ec_account_subscription_v2_apply_error' ) ).attr( 'hidden', 'hidden' );
							if ( ! clientSecret ) {
								/* 6.0.2: checkout protection held the card check back ( a pause or a human check ): load a fresh one. */
								window.location.reload();
								return;
							}
							var saveButton = document.getElementById( 'ec_account_subscription_v2_card_save' );
							if ( saveButton ) {
								saveButton.disabled = true;
							}
							jQuery( document.getElementById( 'ec_cart_submit_order' ) ).hide( );
							jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).show( );
							jQuery( document.getElementById( 'stripe-success-cover' ) ).show( );
							jQuery( document.getElementById( 'ec_stripe_dynamic_error' ) ).hide( );
							jQuery( document.getElementById( 'ec_card_errors' ) ).hide( );
							var cardFailed = function( message ){
								var errorElement = document.getElementById( 'ec_card_errors' );
								errorElement.textContent = message || '';
								jQuery( errorElement ).show( );
								jQuery( document.getElementById( 'ec_stripe_card_row' ) ).addClass( 'is-invalid' );
								if ( saveButton ) {
									saveButton.disabled = false;
								}
								jQuery( document.getElementById( 'ec_submit_order_error' ) ).show( );
								jQuery( document.getElementById( 'ec_cart_submit_order' ) ).show( );
								jQuery( document.getElementById( 'ec_cart_submit_order_working' ) ).hide( );
								jQuery( document.getElementById( 'stripe-success-cover' ) ).hide( );
							};
							/* 6.0.9: confirmCardSetup() with the card and the account's billing details ( handleCardSetup() is deprecated ). */
							var cardData = { card: card };
							if ( ! jQuery.isEmptyObject( wpecCardBilling ) ) {
								cardData.billing_details = wpecCardBilling;
							}
							stripe.confirmCardSetup( clientSecret, { payment_method: cardData } ).then( function( result ){
								if( result.error ){
									cardFailed( result.error.message );
								}else{
									var data = {
										action: 'ec_ajax_get_stripe_update_customer_card',
										language: wpeasycart_ajax_object.current_language,
										subscription_id: <?php echo (int) $ec_sub->subscription_id; ?>,
										payment_id: result.setupIntent.payment_method,
										setup_intent_id: result.setupIntent.id,
										stripe_subscription_id: jQuery( document.getElementById( 'stripe_subscription_id' ) ).val( ),
										apply_to: applyTo,
										subscription_ids: applyIds,
										nonce: '<?php echo esc_attr( $ec_sub_update_nonce ); ?>'
									};
									jQuery.ajax({url: wpeasycart_ajax_object.ajax_url, type: 'post', data: data, success: function( result ){
										var json = JSON.parse( result );
										jQuery( location ).attr( 'href', json.url );
									}, error: function( ){
										/* 6.0.5: the page no longer waits forever behind the busy card. */
										window.location.reload( );
									} } );
								}
							}, function( err ){
								/* 6.0.9: Stripe.js threw ( no answer ): the form comes back, never the busy card for good. */
								cardFailed( ( err ? err.message : '' ) || '' );
							} );
						} );
					}catch( err ){
						<?php echo class_exists( 'wp_easycart_stripe_unavailable' ) ? wp_easycart_stripe_unavailable::call( 'err', '#ec_stripe_card_row', "document.getElementById( 'ec_submit_update_form' )" ) : 'console.error( err );'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script. ?>
					}
				</script>

				<?php if ( get_option( 'ec_option_require_terms_agreement' ) ) { ?>
				<div class="ec_cart_input_row ec_agreement_section ec_account_subscription_v2_terms">
					<?php /* 6.0.5: the checkout's tick box ( the whole box ticks it ). */ ?>
					<label class="ec_cart_check_label ec_agree_box" for="ec_terms_agree"><input type="checkbox" name="ec_terms_agree" id="ec_terms_agree" value="1" onchange="if ( this.checked ) { jQuery( document.getElementById( 'ec_terms_error' ) ).hide( ); }" /> <span class="ec_cart_check_text"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_review_agree' ) ); ?></span></label>
				</div>
				<?php } else { ?>
					<input type="hidden" name="ec_terms_agree" id="ec_terms_agree" value="2"  />
				<?php } ?>

				<div class="ec_cart_error_row ec_account_subscription_v2_field_error" id="ec_terms_error" role="alert">
					<?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_payment_accept_terms' ) ); ?>
				</div>

				<div class="ec_account_subscription_details_notice ec_account_subscription_v2_info"><?php /* 6.0.2: the card panel's own notice */ echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_card_notice', 'Your next payment is charged to the new card.' ) ); ?></div>

				<div class="ec_account_subscription_v2_actions">
					<input type="submit" id="ec_account_subscription_v2_card_save" class="ec_account_subscription_v2_primary" disabled="disabled" value="<?php echo esc_attr( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_update_payment' ) ); ?>" onclick="return ec_check_update_subscription_info( );" />
					<button type="button" class="ec_account_subscription_v2_secondary" data-ec-sub-close="payment" onclick="if ( typeof ec_account_subscription_close_panel !== 'function' ) { jQuery( '.ec_account_subscription_details_payment_form' ).hide(); jQuery( '.ec_account_subscription_details_card_change' ).show(); }"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_close', 'Close' ) ); ?></button>
				</div>
			</div>
			<?php } ?>

			<?php $this->display_subscription_update_form_end(); ?>
		</div>
		<?php } ?>

		<?php if ( $ec_sub_has_options ) { ?>
		<div class="ec_account_subscription_v2_card ec_account_subscription_v2_selections">
			<h4 class="ec_account_subscription_v2_card_title"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_selections', 'Your selections' ) ); ?></h4>
			<?php if ( $ec_sub_details['plan_changed'] ) { ?>
			<div class="ec_account_subscription_v2_note"><?php echo wp_easycart_escape_html( str_replace( '%s', wp_easycart_language()->convert_text( $ec_sub_details['title'] ), ec_subscription::get_text( 'subscription_details_plan_changed', 'These are the selections from your original purchase of %s. Your plan has changed since then.' ) ) ); ?></div>
			<?php } ?>
			<ul class="ec_account_subscription_v2_options">
				<?php foreach ( $ec_sub_details['options'] as $ec_sub_option ) { ?>
				<li class="ec_account_subscription_v2_option is-<?php echo esc_attr( $ec_sub_option['type'] ); ?>">
					<span class="ec_account_subscription_v2_option_label"><?php echo ( '' != $ec_sub_option['label'] ) ? wp_easycart_escape_html( wp_easycart_language()->convert_text( $ec_sub_option['label'] ) ) : ''; ?></span>
					<span class="ec_account_subscription_v2_option_value"><?php echo esc_html( $ec_sub_option['value'] ); ?><?php if ( '' != $ec_sub_option['price_text'] ) { ?> <span class="ec_account_line_optionitem_pricing">(<?php echo esc_html( $ec_sub_option['price_text'] ); ?>)</span><?php } ?></span>
				</li>
				<?php } ?>
				<?php if ( $ec_sub_details['signup_fee'] > 0 ) { ?>
				<li class="ec_account_subscription_v2_option is-signup-fee">
					<span class="ec_account_subscription_v2_option_label"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_signup_fee', 'One-time sign-up fee' ) ); ?></span>
					<span class="ec_account_subscription_v2_option_value"><?php echo esc_html( $GLOBALS['currency']->get_currency_display( $ec_sub_details['signup_fee'] ) ); ?></span>
				</li>
				<?php } ?>
			</ul>
			<?php if ( in_array( (int) $ec_sub_details['order_id'], $ec_sub_order_ids, true ) ) { ?>
			<a class="ec_account_subscription_v2_link" href="<?php echo esc_url( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $ec_sub_details['order_id'] ) ) ); ?>"><?php echo wp_easycart_escape_html( ec_subscription::get_text( 'subscription_details_view_original_order', 'View original order' ) ); ?></a>
			<?php } ?>
		</div>
		<?php } ?>

		<?php if ( count( $ec_sub_payments ) > 0 ) { ?>
		<div class="ec_account_subscription_v2_card ec_account_subscription_details_past ec_account_subscription_v2_history">
			<h4 class="ec_account_subscription_v2_card_title"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', 'subscription_details_past_payments' ) ); ?></h4>
			<ul class="ec_account_subscriptions_past_payments ec_account_subscription_v2_payments" id="ec_account_subscription_v2_payments_list">
				<?php foreach ( $ec_sub_history as $ec_sub_payment_index => $ec_sub_payment ) { ?>
				<li class="ec_account_subscriptions_past_payment_item"<?php echo ( $ec_sub_payment_index >= $ec_sub_history_per_page ) ? ' hidden' : ''; ?>>
					<span class="ec_account_subscription_v2_payment_date"><?php echo esc_html( ec_subscription::format_date( ec_subscription::to_timestamp( $ec_sub_payment->order_date ) ) ); ?></span>
					<span class="ec_account_subscription_v2_payment_total"><?php echo esc_html( $GLOBALS['currency']->get_currency_display( $ec_sub_payment->grand_total ) ); ?></span>
					<a class="ec_account_subscription_v2_payment_link" href="<?php echo esc_url( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $ec_sub_payment->order_id ) ) ); ?>"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_orders', 'account_orders_view_order_button' ) ); ?></a>
				</li>
				<?php } ?>
			</ul>
			<?php if ( count( $ec_sub_history ) > $ec_sub_history_per_page ) { ?>
			<?php $ec_sub_history_words = ( $ec_sub_cards ) ? wp_easycart_subscription_cards::text( 'subscription_details_payments_shown' ) : 'Showing [shown] of [total] payments'; ?>
			<div class="ec_account_subscription_v2_history_foot">
				<p class="ec_account_subscription_v2_history_count" aria-live="polite" data-text="<?php echo esc_attr( $ec_sub_history_words ); ?>"><?php echo esc_html( str_replace( array( '[shown]', '[total]' ), array( (int) $ec_sub_history_per_page, count( $ec_sub_history ) ), $ec_sub_history_words ) ); ?></p>
				<div class="ec_account_subscription_v2_history_actions">
					<button type="button" class="ec_account_subscription_v2_secondary ec_account_subscription_v2_more" data-ec-sub-more="<?php echo esc_attr( (int) $ec_sub_history_per_page ); ?>" aria-controls="ec_account_subscription_v2_payments_list"><?php echo esc_html( ( $ec_sub_cards ) ? wp_easycart_subscription_cards::text( 'subscription_details_payments_more' ) : 'Load more' ); ?></button>
					<a class="ec_account_subscription_v2_all_orders" href="<?php echo esc_url( wpeasycart_links()->get_account_page( 'orders' ) ); ?>"><?php echo esc_html( ( $ec_sub_cards ) ? wp_easycart_subscription_cards::text( 'subscription_details_view_all_orders' ) : 'View all orders' ); ?></a>
				</div>
			</div>
			<?php } ?>
		</div>
		<?php } ?>

	</div>

	<?php do_action( 'wpeasycart_account_subscription_details_after', $ec_sub ); ?>
	<?php if ( $ec_account_modern ) { ?>
	</div>
	<?php } ?>
</section>

<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>

<?php if ( get_option( 'ec_option_cache_prevent' ) ) { ?>
<script type="text/javascript">
	wpeasycart_account_billing_country_update( );
	wpeasycart_account_shipping_country_update( );
	jQuery( document.getElementById( 'ec_account_billing_information_country' ) ).change( function( ){ wpeasycart_account_billing_country_update( ); } );
	jQuery( document.getElementById( 'ec_account_shipping_information_country' ) ).change( function( ){ wpeasycart_account_shipping_country_update( ); } );
</script>
<?php } ?>
