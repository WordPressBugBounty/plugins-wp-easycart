<?php
/**
 * My Account › Downloads ( 6.0.6 ): every download the customer bought, ten a page ( ec_accountpage::downloads_view(), `downloads_page`
 * in the address ), each with its order, the downloads left and until when, and a Download button. Drawn while the account lists the
 * page ( ec_accountpage::downloads_listed(): the store sells downloads, or the customer has some ). Available: $this ( ec_accountpage ).
 *
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ec_account_modern = $this->account_modern();
$ec_downloads_view = $this->downloads_view();
?>
<div id="ec_account_downloads"<?php echo ( $ec_account_modern ) ? ' class="ec_account_page ec_account_v2"' : ''; ?>>
	<?php if ( ! $ec_account_modern ) { ?>
	<?php $this->display_account_navigation_legacy( 'mobile' ); ?>
	<?php } ?>

	<div class="ec_account_left ec_account_downloads_v2<?php echo ( $ec_account_modern ) ? ' ec_account_main_v2' : ''; ?>">
		<?php if ( $ec_account_modern ) { ?>
		<?php $this->display_account_crumbs( $this->account_crumb_trail( 'downloads' ) ); ?>
		<?php } ?>
		<div class="ec_cart_header ec_top"><?php echo esc_html( self::account_phrase( 'account_navigation', 'account_navigation_downloads', 'Downloads' ) ); ?></div>
		<?php if ( empty( $ec_downloads_view->items ) ) { ?>
		<div class="ec_account_downloads_empty"><?php echo esc_html( self::account_phrase( 'account_dashboard', 'account_downloads_none', 'You have no downloads yet.' ) ); ?></div>
		<?php } else { ?>
		<ul class="ec_account_downloads_list">
			<?php
			foreach ( $ec_downloads_view->items as $download ) {
				$ec_download_max     = isset( $download->maximum_downloads_allowed ) ? (int) $download->maximum_downloads_allowed : 0;
				$ec_download_count   = isset( $download->download_count ) ? (int) $download->download_count : 0;
				$ec_download_expires = ! empty( $download->download_expires ) ? (int) $download->download_expires : 0;
				$ec_download_expired = ( $ec_download_expires > 0 && $ec_download_expires <= time() );
				$ec_download_used_up = ( $ec_download_max > 0 && $ec_download_count >= $ec_download_max );
				$ec_download_url     = wpeasycart_links()->get_account_page(
					'order_details',
					array(
						'order_id'       => (int) $download->order_id,
						'orderdetail_id' => (int) $download->orderdetail_id,
						'download_id'    => (string) $download->download_id,
					)
				);
				?>
			<li class="ec_account_download_item">
				<div class="ec_account_download_info">
					<span class="ec_account_download_title"><?php echo esc_html( wp_strip_all_tags( wp_easycart_language()->convert_text( $download->title ) ) ); ?></span>
					<span class="ec_account_download_meta">
						<a class="ec_account_download_order" href="<?php echo esc_url( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $download->order_id ) ) ); ?>"><?php echo esc_html( str_replace( '[order_id]', (string) (int) $download->order_id, self::account_phrase( 'account_navigation', 'account_navigation_order_number', 'Order #[order_id]' ) ) ); ?></a>
						<?php if ( $ec_download_max > 0 ) { ?>
						<span class="ec_account_download_count"><span id="ec_download_count_<?php echo esc_attr( $download->orderdetail_id ); ?>"><?php echo esc_html( $ec_download_count ); ?></span>/<span id="ec_download_count_max_<?php echo esc_attr( $download->orderdetail_id ); ?>"><?php echo esc_html( $ec_download_max ); ?></span> <?php echo esc_html( self::account_phrase( 'account_order_details', 'account_orders_details_downloads_used', 'Downloads Used' ) ); ?></span>
						<?php } ?>
						<?php if ( $ec_download_expires > 0 && ! $ec_download_expired ) { ?>
						<span class="ec_account_download_expires"><?php echo esc_html( self::account_phrase( 'account_dashboard', 'account_downloads_expires', 'Available until' ) . ' ' . wp_date( get_option( 'date_format' ), $ec_download_expires ) ); ?></span>
						<?php } ?>
					</span>
				</div>
				<div class="ec_account_download_action">
					<?php if ( $ec_download_expired ) { ?>
					<span class="ec_account_download_status"><?php echo esc_html( self::account_phrase( 'account_dashboard', 'account_downloads_expired', 'This download has expired.' ) ); ?></span>
					<?php } elseif ( $ec_download_used_up ) { ?>
					<span class="ec_account_download_status"><?php echo esc_html( self::account_phrase( 'account_dashboard', 'account_downloads_used_up', 'No downloads left.' ) ); ?></span>
					<?php } else { ?>
					<a class="ec_account_download_button" href="<?php echo esc_url( $ec_download_url ); ?>" target="_blank" onclick="if ( typeof update_download_count === 'function' ) { update_download_count( '<?php echo esc_attr( (int) $download->orderdetail_id ); ?>' ); }"><?php echo esc_html( self::account_phrase( 'account_order_details', 'account_orders_details_download', 'Download' ) ); ?></a>
					<?php } ?>
				</div>
			</li>
			<?php } ?>
		</ul>
		<?php $this->display_downloads_paging( $ec_downloads_view, wpeasycart_links()->get_account_page( 'downloads' ), 'ec_account_downloads' ); ?>
		<?php } ?>
	</div>

	<?php if ( $ec_account_modern ) { ?>
	<?php $this->display_account_navigation( 'downloads' ); ?>
	<?php } else { ?>
	<?php $this->display_account_navigation_legacy( 'right' ); ?>
	<?php } ?>
</div>

<div style="clear:both;"></div>
<div id="ec_current_media_size"></div>
