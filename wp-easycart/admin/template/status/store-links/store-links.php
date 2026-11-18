<?php
/**
 * Diagnostics › Store links ( 6.0.8 ): wp_easycart_admin_store_links::render().
 *
 * Visual first ( 6.0.8 visual pass ): icons and counts on screen, the explanations behind each ⓘ.
 *
 * @package WP EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpeasycart_sl2_scan  = wp_easycart_store_links::scan();
$wpeasycart_sl2_parts = wp_easycart_admin_store_links::parts( $wpeasycart_sl2_scan );
$wpeasycart_sl2_jobs  = array(
	array(
		'job'   => 'rebuild-store-permalinks',
		'icon'  => 'plus-circle',
		'label' => __( 'Make missing pages', 'wp-easycart' ),
		'text'  => __( 'Gives every product, category, brand and store menu item that has no page one. Nothing that works is changed. Try this first.', 'wp-easycart' ),
	),
	array(
		'job'   => 'fix-product-permalinks',
		'icon'  => 'box',
		'label' => __( 'Check every product’s page', 'wp-easycart' ),
		'text'  => __( 'Links each product to its own page, makes one where none is left, and makes the page public or private to match the product’s switch.', 'wp-easycart' ),
	),
	array(
		'job'   => 'fix-category-permalinks',
		'icon'  => 'tag',
		'label' => __( 'Check every category’s page', 'wp-easycart' ),
		'text'  => __( 'The same for categories.', 'wp-easycart' ),
	),
	array(
		'job'   => 'reset-store-permalinks',
		'icon'  => 'alert',
		'label' => __( 'Start every page over', 'wp-easycart' ),
		'warn'  => __( 'Deletes and remakes every store page. Back up first.', 'wp-easycart' ),
		'text'  => __( 'Deletes every WP EasyCart page and makes it again. The pages get new IDs, an address you changed by hand may go back to the item’s name, and anything you added to those pages in WordPress is lost. Back up your site first; use it only when the others didn’t help.', 'wp-easycart' ),
		'risky' => true,
	),
);
/* a card's heading: its icon, its name, a count, and an ⓘ with what it is */
$wpeasycart_sl2_head = function ( $id, $icon, $title, $tip, $count_id = '', $count = null ) {
	echo '<h3 id="' . esc_attr( $id ) . '">' . wp_easycart_admin_store_links::icon( $icon, 'ecsl2-i ecsl2-h-ic' ) . esc_html( $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is static markup.
	if ( '' !== $count_id ) {
		echo ' <span class="ecsl2-count" id="' . esc_attr( $count_id ) . '">' . (int) $count . '</span>';
	}
	echo '</h3>' . wp_easycart_admin_store_links::tip( $tip, sprintf( /* translators: %s: a section's name */ __( 'About %s', 'wp-easycart' ), $title ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip() escapes every value.
};
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icons and tips below are built from escaped values.
?>
<div class="ecv2-wrap ecds ecsl2" id="ecsl2">

	<div class="ecv2-page-header">
		<div class="ecv2-page-header-left">
			<span class="dashicons dashicons-admin-links ecv2-page-header-icon"></span>
			<h2 class="ecv2-page-title"><?php esc_html_e( 'Diagnostics', 'wp-easycart' ); ?></h2>
		</div>
		<div class="ecv2-page-header-right">
			<?php
			if ( wp_easycart_store_links::can_fix( 'refresh' ) ) {
				list( $wpeasycart_sl2_a, $wpeasycart_sl2_d ) = wp_easycart_admin_store_links::described( __( 'Saves WordPress’s address rules again, as Settings › Permalinks › Save does.', 'wp-easycart' ) );
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecsl2-fix="refresh" data-args="{}"' . $wpeasycart_sl2_a . '>' . wp_easycart_admin_store_links::icon( 'refresh' ) . '<span>' . esc_html__( 'Refresh permalinks', 'wp-easycart' ) . '</span></button>' . $wpeasycart_sl2_d;
			}
			if ( wp_easycart_store_links::cache_plugins() && wp_easycart_store_links::can_fix( 'purge_cache' ) ) {
				list( $wpeasycart_sl2_a, $wpeasycart_sl2_d ) = wp_easycart_admin_store_links::described( __( 'Empties your page cache, so shoppers get pages as they are now.', 'wp-easycart' ) );
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" data-ecsl2-fix="purge_cache" data-args="{}"' . $wpeasycart_sl2_a . '>' . wp_easycart_admin_store_links::icon( 'eraser' ) . '<span>' . esc_html__( 'Clear page cache', 'wp-easycart' ) . '</span></button>' . $wpeasycart_sl2_d;
			}
			list( $wpeasycart_sl2_a, $wpeasycart_sl2_d ) = wp_easycart_admin_store_links::described( __( 'Checks every product, category and brand page now.', 'wp-easycart' ) );
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn" id="ecsl2_rescan"' . $wpeasycart_sl2_a . '>' . wp_easycart_admin_store_links::icon( 'activity' ) . '<span>' . esc_html__( 'Check again', 'wp-easycart' ) . '</span></button>' . $wpeasycart_sl2_d;
			?>
		</div>
	</div>

	<?php wp_easycart_admin_store_links::print_tabs( 'store-links' ); ?>

	<div id="ecsl2_status_wrap"><?php echo $wpeasycart_sl2_parts['status']; ?></div>
	<div class="ecsl2-flash" id="ecsl2_flash" role="status" aria-live="polite" hidden></div>

	<section class="ecsl2-card" aria-labelledby="ecsl2_test_h">
		<div class="ecsl2-card-head"><?php $wpeasycart_sl2_head( 'ecsl2_test_h', 'search', __( 'Test an address', 'wp-easycart' ), __( 'Paste an address that says Page not found, or up to 50 of them, one a line ( Google Search Console’s Not found list works ). Store links follows each the way WordPress does, says where it stops working and offers the fix, and opens one address as a shopper would.', 'wp-easycart' ) ); ?></div>
		<form class="ecsl2-test" id="ecsl2_test_form" novalidate>
			<label class="screen-reader-text" for="ecsl2_url"><?php esc_html_e( 'Addresses to test, one a line', 'wp-easycart' ); ?></label>
			<textarea class="ecv2-input" id="ecsl2_url" name="ecsl2_url" rows="1" spellcheck="false" autocomplete="off" placeholder="<?php echo esc_attr( wp_easycart_store_links::store_page_live() ? trailingslashit( home_url( wp_easycart_store_links::base() ) ) . 'blue-mug/' : home_url( '/' ) ); ?>"></textarea>
			<button type="submit" class="ecv2-btn ecv2-btn-primary ecsl2-fixbtn" id="ecsl2_test_btn"><?php echo wp_easycart_admin_store_links::icon( 'play' ); ?><span><?php esc_html_e( 'Test', 'wp-easycart' ); ?></span></button>
		</form>
		<div class="ecsl2-result" id="ecsl2_result" aria-live="polite"></div>
	</section>

	<section class="ecsl2-card" aria-labelledby="ecsl2_needs_h">
		<div class="ecsl2-card-head"><?php $wpeasycart_sl2_head( 'ecsl2_needs_h', 'alert', __( 'Needs you', 'wp-easycart' ), __( 'Problems that keep shoppers from a product, category or brand page, each with its fix. Hover or tap ⓘ to see why.', 'wp-easycart' ), 'ecsl2_needs_count', $wpeasycart_sl2_parts['count'] ); ?></div>
		<div id="ecsl2_problems"><?php echo $wpeasycart_sl2_parts['problems']; ?></div>
	</section>

	<section class="ecsl2-card" aria-labelledby="ecsl2_missing_h">
		<div class="ecsl2-card-head"><?php $wpeasycart_sl2_head( 'ecsl2_missing_h', 'x', __( 'Not found on your store', 'wp-easycart' ), __( 'Store addresses shoppers hit Page not found on in the last 60 days, with the item each most likely meant. Send there makes the address go to it from now on. Only the address, the hits and where visitors came from are kept: no IP addresses or cookies.', 'wp-easycart' ), 'ecsl2_missing_count', $wpeasycart_sl2_parts['not_found_count'] ); ?></div>
		<div id="ecsl2_missing"><?php echo $wpeasycart_sl2_parts['not_found']; ?></div>
	</section>

	<section class="ecsl2-card" aria-labelledby="ecsl2_fixed_h">
		<div class="ecsl2-card-head"><?php $wpeasycart_sl2_head( 'ecsl2_fixed_h', 'wand', __( 'Fixed on their own', 'wp-easycart' ), __( 'WP EasyCart refreshes your permalinks when they fall behind, shows pages that sit under your store page, and keeps old addresses working when a product or your store page gets a new one. The last 30 days, with what you fixed here.', 'wp-easycart' ) ); ?></div>
		<div id="ecsl2_fixed"><?php echo $wpeasycart_sl2_parts['fixed']; ?></div>
	</section>

	<section class="ecsl2-card" aria-labelledby="ecsl2_info_h" id="ecsl2_info_card"<?php echo '' === trim( $wpeasycart_sl2_parts['info'] ) ? ' hidden' : ''; ?>>
		<div class="ecsl2-card-head"><?php $wpeasycart_sl2_head( 'ecsl2_info_h', 'info', __( 'Good to know', 'wp-easycart' ), __( 'Nothing to fix: things about your store that explain what you may see.', 'wp-easycart' ) ); ?></div>
		<div id="ecsl2_info"><?php echo $wpeasycart_sl2_parts['info']; ?></div>
	</section>

	<details class="ecsl2-card ecsl2-redirects" id="ecsl2_redirects_card"<?php echo isset( $_GET['redirects'] ) ? ' open' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens a section, read only. ?>>
		<?php list( $wpeasycart_sl2_a, $wpeasycart_sl2_c, $wpeasycart_sl2_d ) = wp_easycart_admin_store_links::summary_tip( __( 'Old addresses that go somewhere else now. A redirect to a product, category or brand follows it when its address changes.', 'wp-easycart' ) ); ?>
		<summary<?php echo $wpeasycart_sl2_a; ?>><h3><?php echo wp_easycart_admin_store_links::icon( 'corner', 'ecsl2-i ecsl2-h-ic' ); ?><?php esc_html_e( 'Redirects', 'wp-easycart' ); ?> <span class="ecsl2-count" id="ecsl2_redirects_count"><?php echo (int) $wpeasycart_sl2_parts['redirects_count']; ?></span><?php echo $wpeasycart_sl2_c; ?></h3></summary>
		<?php echo $wpeasycart_sl2_d; ?>
		<div id="ecsl2_redirects"><?php echo $wpeasycart_sl2_parts['redirects']; ?></div>
	</details>

	<details class="ecsl2-card ecsl2-repairs">
		<?php list( $wpeasycart_sl2_a, $wpeasycart_sl2_c, $wpeasycart_sl2_d ) = wp_easycart_admin_store_links::summary_tip( __( 'For when the fixes above don’t help. Try them in this order.', 'wp-easycart' ) ); ?>
		<summary<?php echo $wpeasycart_sl2_a; ?>><h3><?php echo wp_easycart_admin_store_links::icon( 'tool', 'ecsl2-i ecsl2-h-ic' ); ?><?php esc_html_e( 'Advanced repairs', 'wp-easycart' ); ?><?php echo $wpeasycart_sl2_c; ?></h3></summary>
		<?php echo $wpeasycart_sl2_d; ?>
		<ol class="ecsl2-jobs">
			<?php foreach ( $wpeasycart_sl2_jobs as $wpeasycart_sl2_job ) { ?>
			<li<?php echo ! empty( $wpeasycart_sl2_job['risky'] ) ? ' class="is-risky"' : ''; ?>>
				<span class="ecsl2-job-ic" aria-hidden="true"><?php echo wp_easycart_admin_store_links::icon( $wpeasycart_sl2_job['icon'] ); ?></span>
				<div>
					<b><?php echo esc_html( $wpeasycart_sl2_job['label'] ); ?></b><?php echo wp_easycart_admin_store_links::tip( $wpeasycart_sl2_job['text'], sprintf( /* translators: %s: a repair's name */ __( 'About %s', 'wp-easycart' ), $wpeasycart_sl2_job['label'] ) ); ?>
					<?php if ( ! empty( $wpeasycart_sl2_job['warn'] ) ) { ?>
					<p class="ecsl2-job-warn"><?php echo esc_html( $wpeasycart_sl2_job['warn'] ); ?></p>
					<?php } ?>
				</div>
				<a class="ecv2-btn ecv2-btn-sm ecds-job ecsl2-fixbtn<?php echo ! empty( $wpeasycart_sl2_job['risky'] ) ? ' ecv2-btn-danger' : ''; ?>" data-job="<?php echo esc_attr( $wpeasycart_sl2_job['job'] ); ?>" data-back="store-links" href="<?php echo esc_url( wp_easycart_store_links::job( $wpeasycart_sl2_job['job'], '' )['url'] ); ?>"><?php echo wp_easycart_admin_store_links::icon( 'play' ); ?><span><?php esc_html_e( 'Run it', 'wp-easycart' ); ?></span></a>
			</li>
			<?php } ?>
		</ol>
		<div class="ecds-job-progress" id="ecds_job_progress" hidden>
			<div class="ecds-job-progress-head"><strong id="ecds_job_label"></strong> <span class="ecds-job-step" id="ecds_job_step"></span></div>
			<div class="ecds-job-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="ecds_job_bar"><span id="ecds_job_bar_fill"></span></div>
			<div class="ecds-job-progress-foot"><span id="ecds_job_count" role="status" aria-live="polite"></span> <span id="ecds_job_actions"></span></div>
		</div>
	</details>
</div>
<?php
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
