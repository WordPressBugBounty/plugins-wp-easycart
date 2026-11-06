<?php
/**
 * Step 2 — Payments & checkout.
 *
 * Gateways are lines with explicit Connect buttons, grouped by way to pay as on Settings › Payment ( 6.0.3 ). Connect
 * links are the same onboarding URLs as before; their return handlers redirect back here ( see load_setup_wizard() remap ).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$wizard   = wp_easycart_admin_setup_wizard();
$gw       = $wizard->get_gateway_state();
$env      = wp_easycart_admin_setup_wizard::get_environment();
$gate     = $wizard->show_terms_gate();
$upsell   = $wizard->show_upsell();
$fee_badge = $wizard->connect_fee_badge(); /* 6.0.2: the fee the gateways charge now, not the upsell switch */
$admin    = esc_url_raw( admin_url() );

/* 6.0.2: WP EasyCart Connect's /paypal-v3/ onboarding. The return carries the nonce wpeasycart_paypal_express_partner_authorized() checks ( without it the account was never kept ). */
$paypal_url = wp_easycart_paypal_connect::onboard_url( 'production', $admin . '?wpeasycart_paypal_onboard=production&is_wizard=true&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-paypal' ) );
$stripe_url = wp_easycart_stripe_connect_relay::connect_url( false, 'wizard' ); /* 6.0.4: through admin-post to WP EasyCart Connect's /stripe-v2/; the return now carries the wp-easycart-stripe nonce onboard_stripe() checks ( the wizard's link had none, so connecting there was refused ) */
$square_url = wp_easycart_square_relay::connect_url( false, 'wizard' ); /* 6.0.4: through admin-post to WP EasyCart Connect's /square-v3/ ( no tokens in the return address ); the return handler still checks the wp-easycart-square nonce */
$payment_settings = admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' );
$setup_payments   = admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ); /* 6.0.7: Store setup › Payments asks the same first question */
$store_country    = class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';

/* 6.0.5 ( admin review M8 ): what fits the store's country ( Step 1 saved it ). Square takes payments for stores in eight countries,
 * Venmo is US only, and the Pro line names the gateways and Stripe methods stores there choose. */
$by_country  = class_exists( 'wp_easycart_admin_payment_v2' ) && method_exists( 'wp_easycart_admin_payment_v2', 'available_in' );
$show_square = $gw['square'] || ! $by_country || wp_easycart_admin_payment_v2::available_in( 'square' );
$paypal_line = $by_country ? wp_easycart_admin_payment_v2::paypal_text() : __( 'PayPal, Venmo and Pay Later buttons', 'wp-easycart' );
$pro_names   = $by_country ? wp_easycart_admin_payment_v2::pro_examples() : array( 'Authorize.net', 'Braintree', 'NMI' );
$pro_more    = $by_country ? wp_easycart_admin_payment_v2::pro_more_count( count( $pro_names ) ) : 30;
$pro_methods = array();
/* 6.0.7 ( D14 ): another gateway as the card processor, as on Store setup › Payments: in use, set up there ( Pro ), or the plan. */
$other_key  = class_exists( 'wp_easycart_admin_payment_v2' ) && method_exists( 'wp_easycart_admin_payment_v2', 'active' ) ? (string) wp_easycart_admin_payment_v2::active( 'live' ) : '';
$other_key  = in_array( $other_key, array( '', 'stripe_connect', 'square' ), true ) ? '' : $other_key;
$other_gw   = '' !== $other_key ? wp_easycart_admin_payment_v2::gateway( $other_key ) : false;
$other_name = ( $other_gw && ! empty( $other_gw['label'] ) ) ? wp_strip_all_tags( (string) $other_gw['label'] ) : $other_key;
$other_pro  = class_exists( 'wp_easycart_admin_payment_v2' ) && method_exists( 'wp_easycart_admin_payment_v2', 'pro_active' ) && wp_easycart_admin_payment_v2::pro_active();
if ( $by_country ) {
	foreach ( array_slice( wp_easycart_admin_payment_v2::stripe_local_methods(), 0, 3 ) as $pro_row ) {
		$pro_methods[] = wp_easycart_admin_payment_v2::stripe_method_label( $pro_row );
	}
}

$flash = '';
if ( isset( $_GET['success'] ) ) {
	$flash = __( 'Connected. You can manage this gateway any time under Settings › Payment.', 'wp-easycart' );
} else if ( isset( $_GET['error'] ) && 'terms-required' == $_GET['error'] ) {
	$flash = __( 'Accept the EasyCart Connect terms below to use PayPal, Stripe or Square. Manual payments do not require them.', 'wp-easycart' );
} else if ( isset( $_GET['error'] ) ) {
	$flash = __( 'The gateway connection did not complete. You can try again below or finish it later under Settings › Payment.', 'wp-easycart' );
}

$ssl_badge = $env['https']
	? '<span class="ecwz-badge ecwz-badge-green">&#10003; ' . esc_html__( 'SSL detected', 'wp-easycart' ) . '</span>'
	: '<span class="ecwz-badge ecwz-badge-amber">' . esc_html__( 'Needs SSL', 'wp-easycart' ) . '</span>';
?>
<form action="" method="POST" name="wpeasycart_admin_setup_wizard_form" id="wpeasycart_admin_setup_wizard_form" novalidate="novalidate" class="ecwz-form">
	<?php wp_easycart_admin_verification()->print_nonce_field( 'wp_easycart_nonce', 'wp-easycart-process-wizard-payments' ); ?>
	<input type="hidden" name="ec_admin_form_action" id="ec_admin_form_action" value="process-wizard-payments">
	<?php if ( $gw['paypal'] ) { ?><input type="hidden" name="paypal_standard" value="1"><?php } ?>
	<?php if ( $gw['stripe'] ) { ?><input type="hidden" name="use_stripe" value="1"><?php } ?>
	<?php if ( $gw['square'] ) { ?><input type="hidden" name="use_square" value="1"><?php } ?>

	<div class="ecwz-body">
		<h2><?php esc_html_e( 'How will customers pay?', 'wp-easycart' ); ?></h2>
		<?php /* translators: %s: a link to Store setup › Payments. */ ?>
		<p class="ecwz-lede"><?php echo sprintf( esc_html__( 'Choose who takes your card payments, then the other ways to pay. You can change any of it later in %s.', 'wp-easycart' ), '<a href="' . esc_url( $setup_payments ) . '">' . esc_html__( 'Store setup › Payments', 'wp-easycart' ) . '</a>' ); ?></p>

		<?php if ( $flash ) { ?>
		<div class="ecwz-note <?php echo isset( $_GET['error'] ) ? 'ecwz-note-amber' : 'ecwz-note-brand'; ?>">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
			<div><?php echo esc_html( $flash ); ?></div>
		</div>
		<?php } ?>

		<?php if ( $gate ) { ?>
		<div class="ecwz-terms" id="ecwz_terms_note">
			<div class="ecwz-terms-head">
				<b><?php esc_html_e( 'EasyCart Connect terms', 'wp-easycart' ); ?></b>
				<span class="ecwz-badge ecwz-badge-amber"><?php esc_html_e( 'Required for PayPal, Stripe and Square', 'wp-easycart' ); ?></span>
			</div>
			<label class="ecwz-check-row">
				<input type="checkbox" name="accept_terms" id="ecwz_accept_terms" value="1">
				<span><?php echo sprintf( esc_html__( 'I agree to the WP EasyCart %1$sterms and privacy policy%2$s. The Free edition includes unlimited products, orders and accounts plus manual payments. PayPal, Stripe and Square are available through EasyCart Connect with a 2%% fee; Pro removes fees and unlocks 30+ gateways.', 'wp-easycart' ), '<a href="https://www.wpeasycart.com/terms-and-conditions/" target="_blank" rel="noopener noreferrer">', '</a>' ); ?></span>
			</label>
		</div>
		<?php } ?>

		<?php /* 6.0.3: the same lines as Settings › Payment, grouped by way to pay ( Card payments, Checkout buttons, Pay later ). */ ?>
		<div class="ecwz-plines" id="ecwz_pay_cards">

			<div class="ecwz-pgroup" id="ecwz_card_question"><?php esc_html_e( 'Who takes your card payments?', 'wp-easycart' ); ?></div>

			<div class="ecwz-pline<?php echo $gw['stripe'] ? ' is-on' : ''; ?>" data-pay="stripe">
				<span class="ecwz-ico" style="background:#635bff">S</span>
				<div class="ecwz-pline-text">
					<h4>Stripe</h4>
					<span class="ecwz-sub"><?php esc_html_e( 'Cards, Apple Pay, Google Pay and Link', 'wp-easycart' ); ?> · <?php echo $ssl_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above. ?></span>
				</div>
				<div class="ecwz-pline-act">
					<?php if ( $gw['stripe'] ) { ?>
					<span class="ecwz-badge ecwz-badge-green">&#10003; <?php esc_html_e( 'Connected', 'wp-easycart' ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( $payment_settings ); ?>"><?php esc_html_e( 'Manage', 'wp-easycart' ); ?></a>
					<?php } else { ?>
					<span class="ecwz-badge ecwz-badge-gray"><?php echo esc_html( $fee_badge ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-connect" href="<?php echo $gate ? '#' : esc_url( $stripe_url ); ?>" data-href="<?php echo esc_url( $stripe_url ); ?>"<?php if ( $gate ) { echo ' aria-disabled="true"'; } ?><?php if ( ! $env['https'] ) { echo ' title="' . esc_attr__( 'Requires https', 'wp-easycart' ) . '"'; } ?>><?php esc_html_e( 'Connect', 'wp-easycart' ); ?></a>
					<?php } ?>
				</div>
			</div>

			<?php if ( $show_square ) { ?>
			<div class="ecwz-pline<?php echo $gw['square'] ? ' is-on' : ''; ?>" data-pay="square">
				<span class="ecwz-ico" style="background:#1c1c1c">Sq</span>
				<div class="ecwz-pline-text">
					<h4>Square</h4>
					<span class="ecwz-sub"><?php esc_html_e( 'Cards, plus your Square items brought into your store', 'wp-easycart' ); ?> · <?php echo $ssl_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above. ?></span>
				</div>
				<div class="ecwz-pline-act">
					<?php if ( $gw['square'] ) { ?>
					<span class="ecwz-badge ecwz-badge-green">&#10003; <?php esc_html_e( 'Connected', 'wp-easycart' ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( $payment_settings ); ?>"><?php esc_html_e( 'Manage', 'wp-easycart' ); ?></a>
					<?php } else { ?>
					<span class="ecwz-badge ecwz-badge-gray"><?php echo esc_html( $fee_badge ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-connect" href="<?php echo $gate ? '#' : esc_url( $square_url ); ?>" data-href="<?php echo esc_url( $square_url ); ?>"<?php if ( $gate ) { echo ' aria-disabled="true"'; } ?><?php if ( ! $env['https'] ) { echo ' title="' . esc_attr__( 'Requires https', 'wp-easycart' ) . '"'; } ?>><?php esc_html_e( 'Connect', 'wp-easycart' ); ?></a>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<?php /* 6.0.7 ( D12, D14 ): the third card processor choice, as equal as Stripe and Square. */ ?>
			<div class="ecwz-pline<?php echo '' !== $other_key ? ' is-on' : ''; ?>" data-pay="other">
				<span class="ecwz-ico" style="background:#334155" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/></svg></span>
				<div class="ecwz-pline-text">
					<h4><?php echo esc_html( '' !== $other_key ? $other_name : __( 'Another gateway', 'wp-easycart' ) ); ?><?php if ( '' === $other_key && ! $other_pro ) { ?> <span class="ecwz-badge ecwz-badge-plan"><?php echo esc_html( class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : __( 'Pro/Premium', 'wp-easycart' ) ); ?></span><?php } ?></h4>
					<span class="ecwz-sub">
					<?php
					if ( '' !== $other_key ) {
						esc_html_e( 'Takes your card payments now.', 'wp-easycart' );
					} else {
						/* translators: 1: payment gateway names, e.g. "Moneris Canada, Bambora, Authorize.net", 2: how many more, e.g. 30. */
						echo esc_html( sprintf( __( '%1$s and %2$d+ more gateways.', 'wp-easycart' ), implode( ', ', $pro_names ), $pro_more ) );
					}
					?>
					</span>
				</div>
				<div class="ecwz-pline-act">
					<?php if ( '' !== $other_key ) { ?>
					<span class="ecwz-badge ecwz-badge-green">&#10003; <?php esc_html_e( 'In use', 'wp-easycart' ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( $setup_payments ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage', 'wp-easycart' ); ?></a>
					<?php } elseif ( $other_pro ) { ?>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( $setup_payments . '#ecsu_pay_ways' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Choose a gateway', 'wp-easycart' ); ?></a>
					<?php } elseif ( $wizard->show_trial() ) { ?>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( wp_easycart_admin()->pro_install_url( 'trial' ) ); ?>" target="_blank"><?php esc_html_e( 'Try Pro free', 'wp-easycart' ); ?></a>
					<?php } else { ?>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::PRICING_URL : 'https://www.wpeasycart.com/wordpress-shopping-cart-pricing/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans', 'wp-easycart' ); ?></a>
					<?php } ?>
				</div>
			</div>

			<div class="ecwz-pgroup"><?php esc_html_e( 'Checkout buttons', 'wp-easycart' ); ?></div>

			<div class="ecwz-pline<?php echo $gw['paypal'] ? ' is-on' : ''; ?>" data-pay="paypal">
				<span class="ecwz-ico" style="background:#003087">PP</span>
				<div class="ecwz-pline-text">
					<h4>PayPal</h4>
					<span class="ecwz-sub"><?php echo esc_html( $paypal_line ); ?> · <?php esc_html_e( 'No SSL certificate required', 'wp-easycart' ); ?></span>
				</div>
				<div class="ecwz-pline-act">
					<?php if ( $gw['paypal'] ) { ?>
					<span class="ecwz-badge ecwz-badge-green">&#10003; <?php esc_html_e( 'Connected', 'wp-easycart' ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-btn-ghost" href="<?php echo esc_url( $payment_settings ); ?>"><?php esc_html_e( 'Manage', 'wp-easycart' ); ?></a>
					<?php } else { ?>
					<span class="ecwz-badge ecwz-badge-gray"><?php echo esc_html( $fee_badge ); ?></span>
					<a class="ecwz-btn ecwz-btn-sm ecwz-connect" href="<?php echo $gate ? '#' : esc_url( $paypal_url ); ?>" data-href="<?php echo esc_url( $paypal_url ); ?>"<?php if ( $gate ) { echo ' aria-disabled="true"'; } ?>><?php esc_html_e( 'Connect', 'wp-easycart' ); ?></a>
					<?php } ?>
				</div>
			</div>

			<div class="ecwz-pgroup"><?php esc_html_e( 'Pay later', 'wp-easycart' ); ?></div>

			<div class="ecwz-pline<?php echo $gw['manual'] ? ' is-on' : ''; ?>" data-pay="manual">
				<?php /* 6.0.5: Settings › Payment's name ( Bill later ), the ways stores in the country are paid, and where the bank details go;
				   it was "Manual payments" with a dollar sign for every currency. */ ?>
				<span class="ecwz-ico" style="background:#475569" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10h18M5 10v7M9.5 10v7M14.5 10v7M19 10v7M3 20h18M12 3l9 5H3z"/></svg></span>
				<div class="ecwz-pline-text">
					<h4 id="ecwz_manual_name"><?php esc_html_e( 'Bill later', 'wp-easycart' ); ?></h4>
					<span class="ecwz-sub"><?php echo esc_html( 'CA' === $store_country ? __( 'Customers order now and pay you directly: Interac e-Transfer, bank transfer or cheque.', 'wp-easycart' ) : __( 'Customers order now and pay you directly: bank transfer, cheque or on pickup.', 'wp-easycart' ) ); ?> <a href="<?php echo esc_url( add_query_arg( 'gateway', 'manual', $payment_settings ) ); ?>" class="ecwz-lnk" target="_blank"><?php esc_html_e( 'Add your bank details', 'wp-easycart' ); ?></a></span>
				</div>
				<div class="ecwz-pline-act">
					<span class="ecwz-badge ecwz-badge-green">&#10003; <?php esc_html_e( 'No fees', 'wp-easycart' ); ?></span>
					<label class="ecwz-tg"><input type="checkbox" name="manual_billing" id="wp_easycart_manual_billing" value="1" aria-labelledby="ecwz_manual_name"<?php checked( $gw['manual'] ); ?>><span></span></label>
				</div>
			</div>
		</div>

		<?php if ( $upsell && $pro_methods ) { ?>
		<div class="ecwz-hint ecwz-upsell-row">
			<span class="ecwz-badge ecwz-badge-plan"><?php echo esc_html( class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : __( 'Pro/Premium', 'wp-easycart' ) ); ?></span>
			<?php
			if ( $pro_methods ) {
				/* translators: %s: payment methods, e.g. "iDEAL, Klarna, SEPA Direct Debit". */
				echo esc_html( sprintf( __( 'Through Stripe: %s.', 'wp-easycart' ), implode( ', ', $pro_methods ) ) );
			}
			?>
			<a href="https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=payment" target="_blank" rel="noopener noreferrer" class="ecwz-lnk"><?php esc_html_e( 'See the list', 'wp-easycart' ); ?></a><?php if ( $wizard->show_trial() ) { /* 6.0.6: only where the trial can start */ ?> ·
			<a href="<?php echo esc_url( wp_easycart_admin()->pro_install_url( 'trial' ) ); ?>" target="_blank" class="ecwz-lnk"><?php esc_html_e( 'Start 14-day trial', 'wp-easycart' ); ?></a><?php } ?>
		</div>
		<?php } ?>

		<h3 class="ecwz-sec"><?php esc_html_e( 'Checkout', 'wp-easycart' ); ?></h3>
		<div class="ecwz-frow ecwz-frow-first ecwz-frow-tight">
			<div class="ecwz-lab"><?php esc_html_e( 'Guest checkout', 'wp-easycart' ); ?><small><?php esc_html_e( 'Customers can buy without creating an account. Recommended: requiring an account is the single biggest cause of abandoned checkouts.', 'wp-easycart' ); ?></small></div>
			<div class="ecwz-val ecwz-val-toggle">
				<label class="ecwz-tg-row">
					<span class="ecwz-tg"><input type="checkbox" name="allow_guest" id="ecwz_allow_guest" value="1"<?php checked( false !== get_option( 'ec_option_allow_guest' ) ? (bool) get_option( 'ec_option_allow_guest' ) : true ); ?>><span></span></span>
					<span class="ecwz-t"><?php esc_html_e( 'Allow guest checkout', 'wp-easycart' ); ?></span>
				</label>
				<div class="ecwz-hint"><?php echo sprintf( esc_html__( 'Customers can still create an account after ordering. Phone, company name and address requirements are under %s.', 'wp-easycart' ), '<a href="admin.php?page=wp-easycart-settings&subpage=checkout" class="ecwz-lnk">' . esc_html__( 'Settings › Checkout', 'wp-easycart' ) . '</a>' ); ?></div>
			</div>
		</div>
	</div>

	<?php $wizard->render_footer( wp_easycart_admin_setup_wizard::STEP_PAYMENTS ); ?>
</form>