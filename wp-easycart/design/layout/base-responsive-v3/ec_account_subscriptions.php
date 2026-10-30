<?php $ec_account_modern = $this->account_modern(); /* 6.0.4: the account menu beside the page ( ec_accountpage::display_account_navigation() ) and breadcrumbs; an Elementor account widget keeps the older markup */ ?>
<div id="ec_account_subscriptions"<?php echo ( $ec_account_modern ) ? ' class="ec_account_page ec_account_v2"' : ''; ?>>
	<?php if ( ! $ec_account_modern ) { ?>
	<?php $this->display_account_navigation_legacy( 'mobile' ); ?>
	<?php } ?>

	<?php
	/* 6.0.0: card list. "Active" holds every subscription still running ( active, trial, past due, paused, cancels at period end ); ended ones ( canceled, expired ) are listed separately and only when there are some.
	   6.0.6: one part at a time behind Active / Canceled pills ( only while some have ended ), ten a page, under one heading in the same style ( ec_accountpage::subscriptions_view() ). */
	$ec_subs_view   = $this->subscriptions_view();
	$ec_subs_active = (int) $ec_subs_view->active;
	$ec_subs_ended  = (int) $ec_subs_view->ended;
	$ec_subs_part   = $ec_subs_view->part;
	?>
	<div class="ec_account_left ec_account_subscriptions_v2<?php echo ( $ec_account_modern ) ? ' ec_account_main_v2' : ''; ?>">
		<?php if ( $ec_account_modern ) { ?>
		<?php $this->display_account_crumbs( $this->account_crumb_trail( 'subscriptions' ) ); ?>
		<?php } ?>
		<div class="ec_cart_header ec_top"><?php echo wp_easycart_escape_html( wp_easycart_language()->get_text( 'account_subscriptions', ( 'ended' === $ec_subs_part ) ? 'account_canceled_subscriptions_title' : 'account_subscriptions_title' ) ); ?></div>
		<?php $this->display_subscriptions_tabs( $ec_subs_view ); ?>
		<div class="ec_account_subscriptions_holder ec_account_<?php echo ( 'ended' === $ec_subs_part ) ? 'canceled' : 'active'; ?>_subscriptions_list">
			<?php if ( count( $ec_subs_view->items ) > 0 ) { ?>
			<div class="ec_account_subscriptions_row ec_account_subscriptions_v2_list<?php echo ( 'ended' === $ec_subs_part ) ? ' is-ended' : ''; ?>" id="<?php echo ( 'ended' === $ec_subs_part ) ? 'ec_canceled_subscriptions_list' : 'ec_subscriptions_list'; ?>">
				<?php $this->subscriptions->display_subscriptions( $ec_subs_view->items ); // Prints ec_account_subscription_line.php for each subscription on this page. ?>
			</div>
			<?php $this->display_subscriptions_paging( $ec_subs_view ); ?>
			<?php } else { ?>
			<div class="ec_account_subscriptions_v2_empty">
				<div class="ec_subscription_none_found"><?php echo wp_easycart_escape_html( ( $ec_subs_ended > 0 ) ? ec_subscription::get_text( 'account_subscriptions_none_active', 'You have no active subscriptions.' ) : wp_easycart_language()->get_text( 'account_subscriptions', 'account_subscriptions_none_found' ) ); ?></div>
			</div>
			<?php } ?>
		</div>
	</div>

	<?php if ( $ec_account_modern ) { ?>
	<?php $this->display_account_navigation( 'subscriptions' ); ?>
	<?php } else { ?>
	<?php $this->display_account_navigation_legacy( 'right' ); ?>
	<?php } ?>
</div>

<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>
