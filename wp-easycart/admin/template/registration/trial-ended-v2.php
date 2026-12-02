<?php
/**
 * The ended Pro trial's window ( 6.0.8 ), drawn by wp_easycart_admin_trial_ended in place of every EasyCart screen's content:
 * keep Pro ( the pricing page ), enter the key ( WP EasyCart PRO's activation form, name and email filled in ), or switch to the free
 * edition.
 *
 * 6.0.9: first, Try Pro free again while the site may have another trial ( wp_easycart_trial_again ), and the one-click trial's
 * own messages.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wp_easycart_tw_owner    = wp_easycart_admin_trial_ended::owner();
$wp_easycart_tw_activate = self_admin_url( 'admin.php?page=wp-easycart-registration&subpage=registration&ec_action=activateregistration' );
$wp_easycart_tw_pro      = wp_easycart_admin_edition::trial_url( 'pro' );
$wp_easycart_tw_premium  = wp_easycart_admin_edition::trial_url( 'premium' );
$wp_easycart_tw_switch   = wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_switch_to_free' ), wp_easycart_admin_trial_ended::NONCE );
$wp_easycart_tw_data     = function_exists( 'wp_easycart_admin_license' ) ? wp_easycart_admin_license()->license_data : null;
$wp_easycart_tw_end      = ( is_object( $wp_easycart_tw_data ) && ! empty( $wp_easycart_tw_data->support_end_date ) ) ? date_i18n( get_option( 'date_format' ), strtotime( gmdate( 'Y-m-d', strtotime( (string) $wp_easycart_tw_data->support_end_date ) ) ) ) : '';
$wp_easycart_tw_can_key  = wp_easycart_admin_trial_ended::can_activate();
$wp_easycart_tw_can_free = wp_easycart_admin_trial_ended::can_switch();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only: the result of WP EasyCart PRO's nonce-checked activation.
$wp_easycart_tw_failed = isset( $_GET['error'] ) && '' !== sanitize_key( wp_unslash( $_GET['error'] ) );
?>
<div class="ecv2-wrap ectw" id="ectw">
	<section class="ectw-win" aria-labelledby="ectw_title">
		<div class="ectw-top">
			<span class="ectw-lock" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
			<div>
				<h1 class="ectw-title" id="ectw_title"><?php esc_html_e( 'Your Pro trial has ended', 'wp-easycart' ); ?></h1>
				<p class="ectw-sub">
					<?php
					if ( '' !== $wp_easycart_tw_end ) {
						/* translators: %s: the date the trial ended. */
						echo esc_html( sprintf( __( 'It ended on %s. Your products, orders and settings are all still here. Choose how to carry on.', 'wp-easycart' ), $wp_easycart_tw_end ) );
					} else {
						esc_html_e( 'Your products, orders and settings are all still here. Choose how to carry on.', 'wp-easycart' );
					}
					?>
				</p>
			</div>
		</div>

		<?php require __DIR__ . '/registration-notice-v2.php'; /* a refused key's reason, from WP EasyCart PRO's activation */ ?>

		<?php
		/* 6.0.9: what the one-click trial reported ( ?ec_pro_error= ): take_over() put the admin notices away, so the window says it. */
		if ( function_exists( 'wp_easycart_admin' ) && method_exists( wp_easycart_admin(), 'pro_install_messages' ) ) {
			foreach ( (array) wp_easycart_admin()->pro_install_messages( array() ) as $wp_easycart_tw_message ) {
				if ( ! is_array( $wp_easycart_tw_message ) || empty( $wp_easycart_tw_message['text'] ) ) {
					continue;
				}
				$wp_easycart_tw_notice = wp_easycart_admin::notice_html(
					( isset( $wp_easycart_tw_message['tone'] ) && 'warning' === $wp_easycart_tw_message['tone'] ) ? 'warning' : 'error',
					(string) $wp_easycart_tw_message['text'],
					array(
						'detail'      => isset( $wp_easycart_tw_message['detail'] ) ? (string) $wp_easycart_tw_message['detail'] : '',
						'actions'     => isset( $wp_easycart_tw_message['actions'] ) ? (array) $wp_easycart_tw_message['actions'] : array(),
						'dismissible' => false,
					)
				);
				echo $wp_easycart_tw_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by notice_html().
			}
		}
		/* 6.0.9: a site whose last trial was long ago may have another ( the licensing rule; Connect's answer, kept ). */
		if ( class_exists( 'wp_easycart_trial_again' ) ) {
			wp_easycart_trial_again::print_card();
		}
		/* 6.0.9: a trial offer that still runs after the trial ended ( Pro turned on late in the trial ); never asked for here. */
		if ( class_exists( 'wp_easycart_trial_offer' ) ) {
			echo wp_easycart_trial_offer::ended_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
		}
		?>

		<div class="ectw-paused">
			<span class="ectw-paused-label"><?php esc_html_e( 'Paused until you choose', 'wp-easycart' ); ?></span>
			<ul>
				<li><?php esc_html_e( 'Offers and coupons', 'wp-easycart' ); ?></li>
				<li><?php esc_html_e( 'Subscriptions', 'wp-easycart' ); ?></li>
				<li><?php esc_html_e( 'Live shipping rates', 'wp-easycart' ); ?></li>
				<li><?php esc_html_e( 'More payment gateways', 'wp-easycart' ); ?></li>
				<li><?php esc_html_e( 'Payments without the 2% fee', 'wp-easycart' ); ?></li>
			</ul>
		</div>

		<div class="ectw-opt is-main">
			<h2><?php esc_html_e( 'Keep Pro', 'wp-easycart' ); ?></h2>
			<p><?php esc_html_e( 'Pick a plan on wpeasycart.com. Your license key arrives by email: enter it below and everything opens again exactly as it was.', 'wp-easycart' ); ?></p>
			<div class="ectw-row">
				<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( $wp_easycart_tw_pro ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Choose Pro', 'wp-easycart' ); ?><span class="screen-reader-text"> <?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a>
				<a class="ecv2-btn" href="<?php echo esc_url( $wp_easycart_tw_premium ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Choose Premium', 'wp-easycart' ); ?><span class="screen-reader-text"> <?php esc_html_e( '( opens in a new tab )', 'wp-easycart' ); ?></span></a>
			</div>
		</div>

		<div class="ectw-opt" id="ectw_key">
			<h2><label for="ectw_transactionkey"><?php esc_html_e( 'Have a license key?', 'wp-easycart' ); ?></label></h2>
			<?php if ( $wp_easycart_tw_can_key ) : ?>
			<form action="<?php echo esc_url( $wp_easycart_tw_activate ); ?>" method="POST" class="ectw-form" novalidate="novalidate">
				<?php wp_nonce_field( 'wp-easycart-license-action', 'wpec_license_nonce' ); ?>
				<div class="ectw-field">
					<input type="text" class="ecv2-input ectw-mono" name="transactionkey" id="ectw_transactionkey" required="required" autocomplete="off" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX" />
					<button type="submit" class="ecv2-btn ecv2-btn-primary"><?php esc_html_e( 'Activate', 'wp-easycart' ); ?></button>
				</div>
				<details class="ectw-who"<?php echo ( '' === $wp_easycart_tw_owner['name'] || '' === $wp_easycart_tw_owner['email'] || $wp_easycart_tw_failed ) ? ' open' : ''; ?>>
					<summary>
						<?php
						if ( '' !== $wp_easycart_tw_owner['name'] && '' !== $wp_easycart_tw_owner['email'] ) {
							/* translators: 1: a name, 2: an email address. */
							echo esc_html( sprintf( __( 'Licensed to %1$s · %2$s', 'wp-easycart' ), $wp_easycart_tw_owner['name'], $wp_easycart_tw_owner['email'] ) );
						} else {
							esc_html_e( 'Who the license is for', 'wp-easycart' );
						}
						?>
						<span class="ectw-who-change"><?php esc_html_e( 'Change', 'wp-easycart' ); ?></span>
					</summary>
					<div class="ectw-who-fields">
						<p class="ectw-f">
							<label for="ectw_customername"><?php esc_html_e( 'Full name', 'wp-easycart' ); ?></label>
							<input type="text" class="ecv2-input" name="customername" id="ectw_customername" autocomplete="name" value="<?php echo esc_attr( $wp_easycart_tw_owner['name'] ); ?>" />
						</p>
						<p class="ectw-f">
							<label for="ectw_customeremail"><?php esc_html_e( 'Email address', 'wp-easycart' ); ?></label>
							<input type="email" class="ecv2-input" name="customeremail" id="ectw_customeremail" autocomplete="email" value="<?php echo esc_attr( $wp_easycart_tw_owner['email'] ); ?>" />
						</p>
					</div>
				</details>
			</form>
			<?php else : ?>
			<p><?php esc_html_e( 'Ask your site administrator to enter the license key here, or to switch the store to the free edition.', 'wp-easycart' ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( $wp_easycart_tw_can_free ) : ?>
		<div class="ectw-free">
			<p><strong><?php esc_html_e( 'Carry on with the free edition.', 'wp-easycart' ); ?></strong> <?php esc_html_e( 'Switches WP EasyCart PRO off. Nothing is deleted, and a license key brings Pro back any time.', 'wp-easycart' ); ?></p>
			<details class="ectw-free-ask">
				<summary class="ecv2-btn"><?php esc_html_e( 'Switch to the free edition', 'wp-easycart' ); ?></summary>
				<div class="ectw-free-confirm" role="group" aria-label="<?php esc_attr_e( 'Switch to the free edition', 'wp-easycart' ); ?>">
					<p><?php esc_html_e( 'Switch WP EasyCart PRO off now? Pro features stay paused; your store keeps taking orders on the free edition.', 'wp-easycart' ); ?></p>
					<div class="ectw-row">
						<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( $wp_easycart_tw_switch ); ?>"><?php esc_html_e( 'Yes, switch to the free edition', 'wp-easycart' ); ?></a>
						<button type="button" class="ecv2-btn" onclick="var d = this.closest( 'details' ); d.open = false; d.querySelector( 'summary' ).focus();"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
					</div>
				</div>
			</details>
		</div>
		<?php endif; ?>
	</section>
</div>
