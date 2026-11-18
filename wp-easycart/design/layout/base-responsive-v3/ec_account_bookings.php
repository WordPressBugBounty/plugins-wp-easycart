<?php
/**
 * My Account › Bookings ( 6.0.8 ): the customer's bookings, upcoming first or past newest first, ten a page
 * ( wp_easycart_booking_account::view(), `bookings_view` / `bookings_page` in the address ). Each card says when, who, its status and
 * what the policy lets the customer do now; WP EasyCart PRO adds Move and Cancel. Drawn while the account lists the page
 * ( ec_accountpage::bookings_listed(): the customer has a booking ). Available: $this ( ec_accountpage ).
 *
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ec_account_modern = $this->account_modern();
$ec_bookings_view  = wp_easycart_booking_account::view( (int) $GLOBALS['ec_cart_data']->cart_data->user_id );
?>
<div id="ec_account_bookings"<?php echo ( $ec_account_modern ) ? ' class="ec_account_page ec_account_v2"' : ''; ?>>
	<?php if ( ! $ec_account_modern ) { ?>
	<?php $this->display_account_navigation_legacy( 'mobile' ); ?>
	<?php } ?>

	<div class="ec_account_left ec_account_bookings_v2<?php echo ( $ec_account_modern ) ? ' ec_account_main_v2' : ''; ?>">
		<?php if ( $ec_account_modern ) { ?>
		<?php $this->display_account_crumbs( $this->account_crumb_trail( 'bookings' ) ); ?>
		<?php } ?>
		<div class="ec_cart_header ec_top"><?php echo wp_kses_post( wp_easycart_booking_cart::text( 'account_title' ) ); ?></div>
		<?php echo class_exists( 'wp_easycart_booking_passes' ) ? wp_easycart_booking_passes::account_html() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in account_html(). ?>
		<?php echo wp_easycart_booking_account::pills_html( $ec_bookings_view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pills_html(). ?>
		<?php if ( empty( $ec_bookings_view->items ) ) { ?>
		<div class="ec_account_bookings_empty"><?php echo wp_kses_post( wp_easycart_booking_cart::text( 'past' === $ec_bookings_view->part ? 'account_none_past' : 'account_none' ) ); ?></div>
		<?php } else { ?>
		<ul class="ec_booking_cards">
			<?php
			foreach ( $ec_bookings_view->items as $ec_booking ) {
				echo wp_easycart_booking_account::card_html( $ec_booking, array( 'context' => 'account' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
			}
			?>
		</ul>
		<?php echo wp_easycart_booking_account::paging_html( $ec_bookings_view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in paging_html(). ?>
		<?php } ?>
	</div>

	<?php if ( $ec_account_modern ) { ?>
	<?php $this->display_account_navigation( 'bookings' ); ?>
	<?php } else { ?>
	<?php $this->display_account_navigation_legacy( 'right' ); ?>
	<?php } ?>
</div>
