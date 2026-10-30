<?php
/**
 * My Account › Payment methods ( 6.0.6 ): the customer's saved cards, what each one pays for, adding a card for chosen
 * subscriptions, making a card the default and removing cards nothing uses or that expired. Drawn while the account lists the
 * page ( ec_accountpage::payment_methods_listed(): Stripe subscriptions on this store, and the customer has one ). The list itself
 * is ec_account_payment_methods_list.php ( wp_easycart_payment_methods::render() ). Available: $this ( ec_accountpage ).
 *
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ec_account_modern = $this->account_modern();
?>
<div id="ec_account_payment_methods"<?php echo ( $ec_account_modern ) ? ' class="ec_account_page ec_account_v2"' : ''; ?>>
	<?php if ( ! $ec_account_modern ) { ?>
		<?php $this->display_account_navigation_legacy( 'mobile' ); ?>
	<?php } ?>

	<div class="ec_account_left ec_account_payment_methods_v2<?php echo ( $ec_account_modern ) ? ' ec_account_main_v2' : ''; ?>">
		<?php if ( $ec_account_modern ) { ?>
			<?php $this->display_account_crumbs( $this->account_crumb_trail( 'payment_methods' ) ); ?>
		<?php } ?>
		<div class="ec_cart_header ec_top"><?php echo esc_html( wp_easycart_payment_methods::text( 'account_navigation_payment_methods_page' ) ); ?></div>
		<?php echo wp_easycart_payment_methods::render( $GLOBALS['ec_user'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the list template escapes what it prints. ?>
	</div>

	<?php if ( $ec_account_modern ) { ?>
		<?php $this->display_account_navigation( 'payment_methods' ); ?>
	<?php } else { ?>
		<?php $this->display_account_navigation_legacy( 'right' ); ?>
	<?php } ?>
</div>

<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>
