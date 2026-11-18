<?php
/**
 * Diagnostics › Product photos ( 6.0.8 ): wp_easycart_admin_product_photos::render().
 *
 * Visual first: tiles, chips and thumbnails on screen, the explanations behind each ⓘ ( Store links' look ).
 *
 * @package WP EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpeasycart_ph_state = wp_easycart_product_photo_scan::state();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icons and tips below are built from escaped values.
?>
<div class="ecv2-wrap ecds ecsl2 ecph" id="ecph">

	<div class="ecv2-page-header">
		<div class="ecv2-page-header-left">
			<span class="dashicons dashicons-format-image ecv2-page-header-icon"></span>
			<h2 class="ecv2-page-title"><?php esc_html_e( 'Diagnostics', 'wp-easycart' ); ?></h2>
		</div>
		<div class="ecv2-page-header-right">
			<?php
			if ( $wpeasycart_ph_state['done'] ) {
				wp_easycart_admin_product_photos::print_find();
				$wpeasycart_ph_csv = admin_url( 'admin-post.php?action=wp_easycart_product_photos_csv' );
				if ( wp_easycart_admin_product_photos::filter() ) {
					$wpeasycart_ph_csv = add_query_arg( 'product', wp_easycart_admin_product_photos::filter(), $wpeasycart_ph_csv );
				}
				list( $wpeasycart_ph_a, $wpeasycart_ph_d ) = wp_easycart_admin_store_links::described( wp_easycart_admin_product_photos::filter() ? __( 'This product’s photos with what was found, as a spreadsheet.', 'wp-easycart' ) : __( 'Every photo with what was found, as a spreadsheet.', 'wp-easycart' ) );
				echo '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" href="' . esc_url( wp_nonce_url( $wpeasycart_ph_csv, 'wp_easycart_product_photos_csv' ) ) . '"' . $wpeasycart_ph_a . '>' . wp_easycart_admin_store_links::icon( 'download' ) . '<span>' . esc_html__( 'Export CSV', 'wp-easycart' ) . '</span></a>' . $wpeasycart_ph_d;
				list( $wpeasycart_ph_a, $wpeasycart_ph_d ) = wp_easycart_admin_store_links::described( __( 'Reads every product photo again now.', 'wp-easycart' ) );
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecph-scan="start"' . $wpeasycart_ph_a . '>' . wp_easycart_admin_store_links::icon( 'activity' ) . '<span>' . esc_html__( 'Check again', 'wp-easycart' ) . '</span></button>' . $wpeasycart_ph_d;
			}
			?>
		</div>
	</div>

	<?php wp_easycart_admin_store_links::print_tabs( 'product-photos' ); ?>

	<div class="ecsl2-flash" id="ecph_flash" role="status" aria-live="polite" hidden></div>
	<div class="ecph-progress" id="ecph_progress" hidden>
		<span class="ecsl2-sic is-wait" aria-hidden="true"><?php echo wp_easycart_admin_store_links::icon( 'spinner' ); ?></span>
		<span class="ecph-progress-text" id="ecph_progress_text" role="status" aria-live="polite"><?php esc_html_e( 'Checking photos…', 'wp-easycart' ); ?></span>
		<span class="ecph-progress-bar" aria-hidden="true"><i id="ecph_progress_bar"></i></span>
	</div>

	<div id="ecph_status"><?php wp_easycart_admin_product_photos::print_status(); ?></div>

	<div id="ecph_display_wrap"><?php wp_easycart_admin_product_photos::print_display(); ?></div>

	<section class="ecph-group" id="ecph_needs" aria-labelledby="ecph_needs_title"<?php echo $wpeasycart_ph_state['done'] ? '' : ' hidden'; ?>>
		<div class="ecph-group-head">
			<h3 id="ecph_needs_title"><?php echo wp_easycart_admin_store_links::icon( 'alert', 'ecsl2-i ecsl2-h-ic' ); ?><?php esc_html_e( 'Needs you', 'wp-easycart' ); ?></h3>
			<?php echo wp_easycart_admin_store_links::tip( __( 'Photos shoppers see as broken, soft, slow or out of line. A fix makes a new photo or changes which photo a product shows; your originals are never changed, and Recent changes below puts any fix back.', 'wp-easycart' ), __( 'About Needs you', 'wp-easycart' ) ); ?>
		</div>
		<div class="ecph-group-body" id="ecph_needs_body"><?php wp_easycart_admin_product_photos::print_group( 'needs' ); ?></div>
	</section>

	<section class="ecph-group is-good" id="ecph_good" aria-labelledby="ecph_good_title"<?php echo $wpeasycart_ph_state['done'] ? '' : ' hidden'; ?>>
		<div class="ecph-group-head">
			<h3 id="ecph_good_title"><?php echo wp_easycart_admin_store_links::icon( 'eye', 'ecsl2-i ecsl2-h-ic' ); ?><?php esc_html_e( 'Good to know', 'wp-easycart' ); ?></h3>
			<?php echo wp_easycart_admin_store_links::tip( __( 'Nothing is broken here. Fixing these makes the store look more even and helps screen readers and search engines.', 'wp-easycart' ), __( 'About Good to know', 'wp-easycart' ) ); ?>
		</div>
		<div class="ecph-group-body" id="ecph_good_body"><?php wp_easycart_admin_product_photos::print_group( 'good' ); ?></div>
	</section>

	<section class="ecph-group is-history" id="ecph_history" aria-labelledby="ecph_history_title"<?php echo $wpeasycart_ph_state['done'] ? '' : ' hidden'; ?>>
		<div class="ecph-group-head">
			<h3 id="ecph_history_title"><?php echo wp_easycart_admin_store_links::icon( 'history', 'ecsl2-i ecsl2-h-ic' ); ?><?php esc_html_e( 'Recent changes', 'wp-easycart' ); ?></h3>
			<?php echo wp_easycart_admin_store_links::tip( __( 'The fixes made here in the last 30 days. Undo puts the photos back on the products that still show what the fix made.', 'wp-easycart' ), __( 'About Recent changes', 'wp-easycart' ) ); ?>
		</div>
		<div class="ecph-group-body" id="ecph_history_body"><?php wp_easycart_admin_product_photos::print_history(); ?></div>
	</section>

	<div class="ecph-fixed-note" role="note">
		<?php echo wp_easycart_admin_store_links::state_icon( 'ok' ); ?>
		<span><?php esc_html_e( 'Fixed on their own: the store picks the right copy of each photo for every place it shows, from store cards to the cart, emails and invoices.', 'wp-easycart' ); ?></span>
	</div>

	<dialog class="ecph-dialog" id="ecph_dialog" aria-labelledby="ecph_dialog_title">
		<form method="dialog" class="ecph-dialog-box">
			<h3 id="ecph_dialog_title"></h3>
			<div class="ecph-dialog-body" id="ecph_dialog_body"></div>
			<div class="ecph-dialog-foot">
				<button type="button" class="ecv2-btn" data-ecph-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
				<button type="button" class="ecv2-btn" id="ecph_dialog_only" hidden><?php esc_html_e( 'Only this product', 'wp-easycart' ); ?></button>
				<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecph_dialog_go"><?php esc_html_e( 'Fix it', 'wp-easycart' ); ?></button>
			</div>
		</form>
	</dialog>
</div>
<?php
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
