<?php
/**
 * My Account › Payment methods, the list ( 6.0.6 ): the customer's cards, what each one pays for, and the changes they can make
 * ( Use for subscriptions, Make default, Remove, Add a card ). Drawn by wp_easycart_payment_methods::render() for [ec_account]'s
 * page, the Elementor Payment methods widget and the AJAX answer of every change ( ec-account-payment-methods.js puts it in place ).
 *
 * Available: $ec_pm_view ( wp_easycart_payment_methods::view() ), $ec_pm_args ( render()'s args ), $ec_pm_user ( ec_user ).
 *
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ec_pm_methods = (array) $ec_pm_view['methods'];
$ec_pm_subs    = (array) $ec_pm_view['subscriptions'];
$ec_pm_uid     = ( isset( $ec_pm_args['uid'] ) && '' !== (string) $ec_pm_args['uid'] ) ? preg_replace( '/[^a-z0-9_]/', '', (string) $ec_pm_args['uid'] ) : 'ec_account_pm_1';
$ec_pm_action  = ( 'link' === $ec_pm_args['action_style'] ) ? 'ec_account_pm_action is-link' : 'ec_account_pm_action';
$ec_pm_primary = 'ec_account_pm_primary' . ( ( 'elementor' === $ec_pm_args['context'] ) ? ' wpec-acc-button' : '' ); /* the Elementor widget's buttons */
$ec_pm_terms   = (bool) get_option( 'ec_option_require_terms_agreement' );
$ec_pm_none    = ( '' !== (string) $ec_pm_args['none'] ) ? (string) $ec_pm_args['none'] : wp_easycart_payment_methods::text( 'payment_methods_none' );
$ec_pm_valid   = array();
foreach ( $ec_pm_methods as $ec_pm_id => $ec_pm_method ) {
	if ( ! $ec_pm_method['expired'] ) {
		$ec_pm_valid[ $ec_pm_id ] = $ec_pm_method;
	}
}
$ec_pm_changeable = array();
foreach ( $ec_pm_subs as $ec_pm_sub_id => $ec_pm_sub ) {
	if ( $ec_pm_sub['can_change'] ) {
		$ec_pm_changeable[ $ec_pm_sub_id ] = $ec_pm_sub;
	}
}
/* The card a subscription bills now, for the choices ( "Visa •••• 4242" ). */
$ec_pm_sub_card = function ( $sub ) use ( $ec_pm_methods ) {
	if ( '' === (string) $sub['method'] || ! isset( $ec_pm_methods[ $sub['method'] ] ) ) {
		return '';
	}
	$method = $ec_pm_methods[ $sub['method'] ];
	return $method['label'] . ( $method['expired'] ? ' · ' . wp_easycart_payment_methods::text( 'payment_methods_expired_badge' ) : '' );
};
/* A subscription that should move to a new card: its card expired or expires soon, its last payment failed, or it has no card. */
$ec_pm_needs_card = function ( $sub ) use ( $ec_pm_methods ) {
	if ( $sub['failing'] || '' === (string) $sub['method'] || ! isset( $ec_pm_methods[ $sub['method'] ] ) ) {
		return true;
	}
	return $ec_pm_methods[ $sub['method'] ]['expired'] || $ec_pm_methods[ $sub['method'] ]['soon'];
};
/* One subscription in a list of choices: its name, its price and next bill date under it ( several of one product read apart ), and
   the card it bills now. */
$ec_pm_choice = function ( $sub_id, $sub, $checked ) use ( $ec_pm_sub_card ) {
	$card    = $ec_pm_sub_card( $sub );
	$details = isset( $sub['details'] ) ? (string) $sub['details'] : '';
	?>
					<label class="ec_account_pm_choice">
						<input type="checkbox" name="subscription_ids[]" value="<?php echo esc_attr( (int) $sub_id ); ?>"<?php checked( $checked ); ?> />
						<span class="ec_account_pm_choice_text">
							<span class="ec_account_pm_choice_name"><?php echo esc_html( $sub['title'] ); ?><?php if ( $sub['failing'] ) { ?> <span class="ec_account_pm_badge is-failed"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_payment_failed' ) ); ?></span><?php } ?></span>
							<?php if ( '' !== $details ) { ?>
							<span class="ec_account_pm_choice_details"><?php echo esc_html( $details ); ?></span>
							<?php } ?>
						</span>
						<?php if ( '' !== $card ) { ?>
						<span class="ec_account_pm_choice_card"><?php echo esc_html( $card ); ?></span>
						<?php } ?>
					</label>
	<?php
};
?>
<div class="ec_account_pm<?php echo ( 'link' === $ec_pm_args['action_style'] ) ? ' ec_account_pm_links' : ''; ?>" id="<?php echo esc_attr( $ec_pm_uid ); ?>" data-wpec-pm data-uid="<?php echo esc_attr( $ec_pm_uid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( wp_easycart_payment_methods::nonce_action() ) ); ?>" data-pkey="<?php echo esc_attr( wp_easycart_payment_methods::publishable_key() ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-context="<?php echo esc_attr( $ec_pm_args['context'] ); ?>" data-show-uses="<?php echo $ec_pm_args['show_uses'] ? '1' : '0'; ?>" data-action-style="<?php echo esc_attr( $ec_pm_args['action_style'] ); ?>" data-none="<?php echo esc_attr( (string) $ec_pm_args['none'] ); ?>"<?php echo ! empty( $ec_pm_args['sample'] ) ? ' data-sample="1"' : ''; ?> data-saving="<?php echo esc_attr( function_exists( 'wp_easycart_checkout_wait_text' ) ? wp_easycart_checkout_wait_text( 'saving' ) : 'Saving…' ); ?>" data-failed="<?php echo esc_attr( wp_easycart_payment_methods::text( 'payment_methods_failed' ) ); ?>">

	<?php if ( is_array( $ec_pm_args['notice'] ) && '' !== (string) $ec_pm_args['notice'][0] ) { ?>
	<div class="ec_account_pm_notice is-<?php echo esc_attr( ( 'error' === $ec_pm_args['notice'][1] ) ? 'error' : 'success' ); ?>" role="<?php echo ( 'error' === $ec_pm_args['notice'][1] ) ? 'alert' : 'status'; ?>" tabindex="-1" data-pm-notice><?php echo esc_html( $ec_pm_args['notice'][0] ); ?></div>
	<?php } ?>

	<?php if ( $ec_pm_view['offline'] ) { ?>
	<div class="ec_account_pm_notice is-warning" role="status"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_offline' ) ); ?></div>
	<?php } ?>

	<?php
	$ec_pm_attention = '';
	if ( ! empty( $ec_pm_view['attention']['expired'] ) ) {
		$ec_pm_attention = 'payment_methods_attention_expired';
	} elseif ( ! empty( $ec_pm_view['attention']['failing'] ) ) {
		$ec_pm_attention = 'payment_methods_attention_failing';
	} elseif ( ! empty( $ec_pm_view['attention']['soon'] ) ) {
		$ec_pm_attention = 'payment_methods_attention_soon';
	}
	if ( '' !== $ec_pm_attention && ! $ec_pm_view['offline'] ) {
		?>
	<div class="ec_account_pm_attention<?php echo ( 'payment_methods_attention_soon' === $ec_pm_attention ) ? ' is-soon' : ''; ?>">
		<span class="ec_account_pm_attention_text"><?php echo esc_html( wp_easycart_payment_methods::text( $ec_pm_attention ) ); ?></span>
		<button type="button" class="<?php echo esc_attr( $ec_pm_action ); ?> ec_account_pm_attention_add" data-pm-open="add" aria-controls="<?php echo esc_attr( $ec_pm_uid . '_add' ); ?>"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_add' ) ); ?></button>
	</div>
	<?php } ?>

	<p class="ec_account_pm_intro"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_intro' ) ); ?></p>

	<?php if ( empty( $ec_pm_methods ) ) { ?>
	<p class="ec_account_pm_none"><?php echo esc_html( $ec_pm_none ); ?></p>
	<?php } else { ?>
	<ul class="ec_account_pm_list">
		<?php
		$ec_pm_n = 0;
		foreach ( $ec_pm_methods as $ec_pm_id => $ec_pm_method ) {
			++$ec_pm_n;
			$ec_pm_key    = $ec_pm_uid . '_' . $ec_pm_n;
			$ec_pm_others = array(); /* subscriptions this card could take on */
			foreach ( $ec_pm_changeable as $ec_pm_sub_id => $ec_pm_sub ) {
				if ( (string) $ec_pm_sub['method'] !== (string) $ec_pm_id || $ec_pm_sub['on_default'] ) {
					$ec_pm_others[ $ec_pm_sub_id ] = $ec_pm_sub;
				}
			}
			$ec_pm_targets = $ec_pm_valid;
			unset( $ec_pm_targets[ $ec_pm_id ] );
			$ec_pm_in_use  = ! empty( $ec_pm_method['uses'] );
			$ec_pm_can_use = ! $ec_pm_method['expired'] && ! empty( $ec_pm_others ) && ! $ec_pm_view['offline'];
			$ec_pm_can_def = ! $ec_pm_method['expired'] && ! $ec_pm_method['is_default'] && ! $ec_pm_view['offline'];
			$ec_pm_can_rem = ( ! $ec_pm_in_use || $ec_pm_method['expired'] ) && ! $ec_pm_view['offline'] && 0 !== strpos( (string) $ec_pm_id, 'recorded:' );
			$ec_pm_classes = 'ec_account_pm_card' . ( $ec_pm_method['is_default'] ? ' is-default' : '' ) . ( $ec_pm_method['expired'] ? ' is-expired' : '' ) . ( $ec_pm_method['soon'] ? ' is-soon' : '' );
			?>
		<li class="<?php echo esc_attr( $ec_pm_classes ); ?>" data-pm-id="<?php echo esc_attr( $ec_pm_id ); ?>">
			<div class="ec_account_pm_card_head">
				<span class="ec_account_pm_brand ec_account_pm_brand_<?php echo esc_attr( sanitize_html_class( $ec_pm_method['brand'] ) ); ?>" aria-hidden="true"><?php echo esc_html( wp_easycart_payment_methods::brand_mark( $ec_pm_method['brand'] ) ); ?></span>
				<div class="ec_account_pm_card_text">
					<span class="ec_account_pm_card_name" id="<?php echo esc_attr( $ec_pm_key . '_name' ); ?>"><span class="ec_account_pm_card_brand wpec-acc-card__brand"><?php echo esc_html( wp_easycart_subscription_cards::brand_label( $ec_pm_method['brand'] ) ); ?></span>
					<?php
					if ( '' !== (string) $ec_pm_method['last4'] ) {
						?>
						<span class="ec_account_pm_card_number wpec-acc-card__number">•••• <?php echo esc_html( $ec_pm_method['last4'] ); ?></span><?php } ?></span>
					<span class="ec_account_pm_card_meta">
						<?php if ( '' !== $ec_pm_method['expiry'] ) { ?>
						<span class="ec_account_pm_card_expiry"><?php echo esc_html( wp_easycart_subscription_cards::text( $ec_pm_method['expired'] ? 'subscription_details_card_expired' : 'subscription_details_card_expires', array( 'date' => $ec_pm_method['expiry'] ) ) ); ?></span>
						<?php } ?>
						<?php if ( $ec_pm_method['is_default'] ) { ?>
						<span class="ec_account_pm_badge is-default"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_default' ) ); ?></span>
						<?php } ?>
						<?php if ( $ec_pm_method['soon'] ) { /* an expired card says so in its date ( Expired 01/2025 ) */ ?>
						<span class="ec_account_pm_badge is-soon"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_soon_badge' ) ); ?></span>
						<?php } ?>
					</span>
				</div>
			</div>

			<?php if ( $ec_pm_args['show_uses'] ) { ?>
			<div class="ec_account_pm_uses">
				<?php if ( $ec_pm_in_use ) { ?>
				<span class="ec_account_pm_uses_label"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_pays_for' ) ); ?></span>
				<ul class="ec_account_pm_uses_list">
					<?php foreach ( $ec_pm_method['uses'] as $ec_pm_sub_id ) { ?>
						<?php
						if ( ! isset( $ec_pm_subs[ $ec_pm_sub_id ] ) ) {
							continue;
						}
						$ec_pm_sub = $ec_pm_subs[ $ec_pm_sub_id ];
						?>
					<li class="ec_account_pm_use"><a class="ec_account_pm_use_link" href="<?php echo esc_url( $ec_pm_sub['url'] ); ?>"><?php echo esc_html( $ec_pm_sub['title'] ); ?></a>
						<?php
						if ( $ec_pm_sub['failing'] ) {
							?>
						<span class="ec_account_pm_badge is-failed"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_payment_failed' ) ); ?></span><?php } ?></li>
					<?php } ?>
				</ul>
				<?php } elseif ( $ec_pm_method['is_default'] ) { ?>
				<span class="ec_account_pm_uses_none"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_default_hint' ) ); ?></span>
				<?php } else { ?>
				<span class="ec_account_pm_uses_none"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_unused' ) ); ?></span>
				<?php } ?>
			</div>
			<?php } ?>

			<?php if ( $ec_pm_can_use || $ec_pm_can_def || $ec_pm_can_rem ) { ?>
			<div class="ec_account_pm_actions">
				<?php if ( $ec_pm_can_use ) { ?>
				<button type="button" class="<?php echo esc_attr( $ec_pm_action ); ?>" data-pm-open="use" aria-expanded="false" aria-controls="<?php echo esc_attr( $ec_pm_key . '_use' ); ?>" aria-describedby="<?php echo esc_attr( $ec_pm_key . '_name' ); ?>"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_use' ) ); ?></button>
				<?php } ?>
				<?php if ( $ec_pm_can_def ) { ?>
				<button type="button" class="<?php echo esc_attr( $ec_pm_action ); ?>" data-pm-do="default" aria-describedby="<?php echo esc_attr( $ec_pm_key . '_name' ); ?>"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_make_default' ) ); ?></button>
				<?php } ?>
				<?php if ( $ec_pm_can_rem ) { ?>
				<button type="button" class="<?php echo esc_attr( $ec_pm_action ); ?> is-danger" data-pm-open="remove" aria-expanded="false" aria-controls="<?php echo esc_attr( $ec_pm_key . '_remove' ); ?>" aria-describedby="<?php echo esc_attr( $ec_pm_key . '_name' ); ?>"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_remove' ) ); ?></button>
				<?php } ?>
			</div>
			<?php } ?>

			<?php if ( $ec_pm_can_use ) { ?>
			<div class="ec_account_pm_panel" id="<?php echo esc_attr( $ec_pm_key . '_use' ); ?>" data-pm-panel="use" hidden>
				<fieldset class="ec_account_pm_choices">
					<legend class="ec_account_pm_label"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_use_hint' ) ); ?></legend>
					<div class="ec_account_pm_choice_list">
					<?php
					foreach ( $ec_pm_others as $ec_pm_sub_id => $ec_pm_sub ) {
						$ec_pm_choice( $ec_pm_sub_id, $ec_pm_sub, false );
					}
					?>
					</div>
				</fieldset>
				<div class="ec_account_pm_field_error" role="alert" data-pm-choose hidden><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply_none' ) ); ?></div>
				<div class="ec_account_pm_panel_actions">
					<button type="button" class="<?php echo esc_attr( $ec_pm_primary ); ?>" data-pm-do="use"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_use_save' ) ); ?></button>
					<button type="button" class="ec_account_pm_secondary" data-pm-close><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_cancel' ) ); ?></button>
				</div>
			</div>
			<?php } ?>

			<?php if ( $ec_pm_can_rem ) { ?>
			<div class="ec_account_pm_panel" id="<?php echo esc_attr( $ec_pm_key . '_remove' ); ?>" data-pm-panel="remove" hidden>
				<p class="ec_account_pm_label"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_remove_confirm', array( 'card' => $ec_pm_method['label'] ) ) ); ?></p>
				<?php $ec_pm_blocked = $ec_pm_in_use && empty( $ec_pm_targets ); ?>
				<?php if ( $ec_pm_in_use && ! empty( $ec_pm_targets ) ) { ?>
				<label class="ec_account_pm_move">
					<span class="ec_account_pm_move_label"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_remove_move' ) ); ?></span>
					<select name="move_to" class="ec_account_pm_select">
						<?php foreach ( $ec_pm_targets as $ec_pm_target_id => $ec_pm_target ) { ?>
						<option value="<?php echo esc_attr( $ec_pm_target_id ); ?>"<?php selected( $ec_pm_target['is_default'] ); ?>><?php echo esc_html( $ec_pm_target['label'] . ( '' !== $ec_pm_target['expiry'] ? ' ( ' . $ec_pm_target['expiry'] . ' )' : '' ) ); ?></option>
						<?php } ?>
					</select>
				</label>
				<?php } elseif ( $ec_pm_blocked ) { ?>
				<p class="ec_account_pm_hint"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_remove_need_card' ) ); ?></p>
				<?php } ?>
				<div class="ec_account_pm_panel_actions">
					<?php if ( $ec_pm_blocked ) { ?>
					<button type="button" class="<?php echo esc_attr( $ec_pm_primary ); ?>" data-pm-open="add" data-pm-preselect="<?php echo esc_attr( implode( ',', array_map( 'intval', $ec_pm_method['uses'] ) ) ); ?>" aria-controls="<?php echo esc_attr( $ec_pm_uid . '_add' ); ?>"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_add' ) ); ?></button>
					<?php } else { ?>
					<button type="button" class="<?php echo esc_attr( $ec_pm_primary . ' is-danger' ); ?>" data-pm-do="remove"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_remove_button' ) ); ?></button>
					<?php } ?>
					<button type="button" class="ec_account_pm_secondary" data-pm-close><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_cancel' ) ); ?></button>
				</div>
			</div>
			<?php } ?>
		</li>
		<?php } ?>
	</ul>
	<?php } ?>

	<?php if ( ! $ec_pm_view['offline'] ) { ?>
	<div class="ec_account_pm_add">
		<button type="button" class="ec_account_pm_add_button" data-pm-open="add" aria-expanded="false" aria-controls="<?php echo esc_attr( $ec_pm_uid . '_add' ); ?>"><span class="ec_account_pm_add_icon" aria-hidden="true">+</span> <?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_add' ) ); ?></button>
		<div class="ec_account_pm_panel ec_account_pm_add_panel" id="<?php echo esc_attr( $ec_pm_uid . '_add' ); ?>" data-pm-panel="add" role="region" aria-labelledby="<?php echo esc_attr( $ec_pm_uid . '_add_title' ); ?>" hidden>
			<div class="ec_account_pm_add_title" id="<?php echo esc_attr( $ec_pm_uid . '_add_title' ); ?>" tabindex="-1"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_add' ) ); ?></div>
			<div class="ec_account_pm_field">
				<span class="ec_account_pm_label" id="<?php echo esc_attr( $ec_pm_uid . '_card_label' ); ?>"><?php echo esc_html( class_exists( 'ec_subscription' ) ? ec_subscription::get_text( 'subscription_details_card_label', 'Card details' ) : 'Card details' ); ?></span>
				<div class="ec_account_pm_stripe" data-pm-card role="group" aria-labelledby="<?php echo esc_attr( $ec_pm_uid . '_card_label' ); ?>"></div>
				<div class="ec_account_pm_field_error" role="alert" data-pm-card-error></div>
			</div>

			<?php if ( ! empty( $ec_pm_changeable ) ) { ?>
			<fieldset class="ec_account_pm_choices">
				<legend class="ec_account_pm_label"><?php echo esc_html( wp_easycart_subscription_cards::text( 'subscription_details_card_apply' ) ); ?></legend>
				<div class="ec_account_pm_choice_list">
				<?php
				foreach ( $ec_pm_changeable as $ec_pm_sub_id => $ec_pm_sub ) {
					$ec_pm_choice( $ec_pm_sub_id, $ec_pm_sub, $ec_pm_needs_card( $ec_pm_sub ) );
				}
				?>
				</div>
			</fieldset>
			<?php } ?>

			<?php if ( ! empty( $ec_pm_methods ) || $ec_pm_terms ) { ?>
			<div class="ec_account_pm_add_options">
				<?php if ( ! empty( $ec_pm_methods ) ) { ?>
				<label class="ec_cart_check_label ec_agree_box ec_account_pm_check"><input type="checkbox" name="make_default" value="1" /> <span class="ec_cart_check_text"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_add_default' ) ); ?></span></label>
				<?php } ?>
				<?php if ( $ec_pm_terms ) { ?>
				<label class="ec_cart_check_label ec_agree_box ec_account_pm_check"><input type="checkbox" name="terms" value="1" data-pm-terms /> <span class="ec_cart_check_text"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'cart_payment_information', 'cart_payment_review_agree' ) ); ?></span></label>
				<div class="ec_account_pm_field_error" role="alert" data-pm-terms-error hidden><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_payment_accept_terms' ) ); ?></div>
				<?php } ?>
			</div>
			<?php } ?>

			<div class="ec_account_pm_panel_actions">
				<button type="button" class="<?php echo esc_attr( $ec_pm_primary ); ?>" data-pm-do="add" disabled="disabled"><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_save' ) ); ?></button>
				<button type="button" class="ec_account_pm_secondary" data-pm-close><?php echo esc_html( wp_easycart_payment_methods::text( 'payment_methods_cancel' ) ); ?></button>
			</div>
		</div>
	</div>
	<?php } ?>
</div>
