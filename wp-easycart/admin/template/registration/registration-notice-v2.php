<?php
/**
 * Registration — the result of the last license action ( activate, deactivate ), V2.
 *
 * Included by registration-status-v2.php, registration-expired-v2.php and trial-v2.php. The $_GET codes are the ones
 * WP EasyCart PRO's license forms redirect with. With PRO 6.0.2, reason=refused means the licensing server answered and did
 * not accept the key ( a mistyped key, or one in use on another site ); without it the server could not be reached.
 *
 * @package wp-easycart
 * @since 6.0.2 Before, only the licensed screen printed the result, and every refusal read "try again in a few minutes".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_admin_registration_key_replace_failed' ) ) {
	/**
	 * Why Use this site's license did not change the key ( 6.0.9 ).
	 *
	 * @param string $reason connect.wpeasycart.com's reason ( not_confirmed, not_found, rate ), unreachable or not_licensed.
	 * @return string
	 */
	function wp_easycart_admin_registration_key_replace_failed( $reason ) {
		switch ( $reason ) {
			case 'not_confirmed':
				return __( 'connect.wpeasycart.com could not confirm this site, so the key was not changed. A firewall, a maintenance page or a password on the site can stop it; try again once that is off, or deactivate the saved key and activate this site\'s key from your account.', 'wp-easycart' );
			case 'not_found':
				return __( 'No license is registered to this site\'s address, so the key was not changed. Activate this site\'s key from your account instead.', 'wp-easycart' );
			case 'rate':
				return __( 'Too many tries in a short time. Wait an hour and try again.', 'wp-easycart' );
			case 'unreachable':
				return __( 'connect.wpeasycart.com could not be reached, so the key was not changed. Try again in a few minutes.', 'wp-easycart' );
			case 'not_licensed':
				return __( 'This site\'s license could not be confirmed just now, so the key was not changed. Try again in a few minutes.', 'wp-easycart' );
		}
		return __( 'The key could not be changed just now. Try again in a few minutes, or activate this site\'s key from your account.', 'wp-easycart' );
	}
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only result codes after PRO's nonce-checked license forms.
$wp_easycart_regn_refused = isset( $_GET['reason'] ) && 'refused' === sanitize_key( wp_unslash( $_GET['reason'] ) );
$wp_easycart_regn_codes   = array(
	'success' => array(
		/* translators: %s: plan name, Pro or Premium. */
		'activate-complete'   => sprintf( __( 'License activated. The %s sections are now open.', 'wp-easycart' ), class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::plan_name() : __( 'Pro', 'wp-easycart' ) ),
		'deactivate-complete' => __( 'License deactivated. You can use the key on another site now.', 'wp-easycart' ),
		/* 6.0.4: development sites ( WP EasyCart PRO 6.0.4 ). */
		'dev-added'           => __( 'This copy is now one of your license\'s development sites. Your live store keeps its license.', 'wp-easycart' ),
		'dev-removed'         => __( 'Development site removed. Its place on the license is free again.', 'wp-easycart' ),
		/* 6.0.9: Use this site's license ( WP EasyCart PRO 6.0.9, when the saved key was another license's ). */
		'key-replaced'        => __( 'This site now uses its own license key. Updates and WP EasyCart Premium use it from now on.', 'wp-easycart' ),
		'key-current'         => __( 'The key saved here is this site\'s license. Nothing needed changing.', 'wp-easycart' ),
	),
	'error'   => array(
		'activate-no-key-found'          => __( 'No license was found for that key. Check the value and try again.', 'wp-easycart' ),
		'activate-registration-failed'   => $wp_easycart_regn_refused ? __( 'That license key could not be activated. Check it against the key in your account, and if it is in use on another site, deactivate it there first.', 'wp-easycart' ) : __( 'Activation failed. Please try again in a few minutes.', 'wp-easycart' ),
		'activate-failed'                => $wp_easycart_regn_refused ? __( 'That license key could not be activated. Check it against the key in your account, and if it is in use on another site, deactivate it there first.', 'wp-easycart' ) : __( 'Activation failed. Please try again in a few minutes.', 'wp-easycart' ),
		'license-form-expired'           => __( 'That form had expired. Reload the page and try again.', 'wp-easycart' ),
		'deactivate-no-key-found'        => __( 'No license for that key is registered to this site. Check the value and try again.', 'wp-easycart' ),
		'deactivate-registration-failed' => $wp_easycart_regn_refused ? __( 'That key could not be deactivated. Enter the license key shown in this site\'s license details.', 'wp-easycart' ) : __( 'Deactivation failed. Please try again in a few minutes.', 'wp-easycart' ),
		/* 6.0.4: development sites. reason= carries connect.wpeasycart.com's answer to a remove. */
		'dev-full'                       => __( 'Your license already has all its development sites. Remove one below, or on your live store\'s Registration page, then activate the key here again.', 'wp-easycart' ),
		'dev-expired'                    => __( 'This license has ended, so it cannot add development sites. Renew it, then activate the key here again.', 'wp-easycart' ),
		'dev-not-found'                  => __( 'No license was found for that key. Check the value and try again.', 'wp-easycart' ),
		'dev-inactive'                   => __( 'That license is not active. Contact WP EasyCart support to have it looked at.', 'wp-easycart' ),
		'dev-not-dev'                    => __( 'This address does not count as a development site ( a local address, a hosting company\'s staging address, or a subdomain of your live store\'s domain with dev, test or staging in its name, such as test.yourstore.com ).', 'wp-easycart' ),
		'dev-bad-request'                => __( 'Enter your license key and try again.', 'wp-easycart' ),
		'dev-rate'                       => __( 'Too many tries in a short time. Wait a few minutes and try again.', 'wp-easycart' ),
		'dev-unavailable'                => __( 'connect.wpeasycart.com could not add this development site just now. Try again in a few minutes.', 'wp-easycart' ),
		'dev-unreachable'                => __( 'connect.wpeasycart.com could not be reached, so this development site was not added. Try again in a few minutes.', 'wp-easycart' ),
		/* 6.0.9: reason= is connect.wpeasycart.com's answer to v1/recover, or unreachable / not_licensed. */
		'key-replace-failed'             => wp_easycart_admin_registration_key_replace_failed( isset( $_GET['reason'] ) ? sanitize_key( wp_unslash( $_GET['reason'] ) ) : '' ),
		'dev-remove-failed'              => in_array( isset( $_GET['reason'] ) ? sanitize_key( wp_unslash( $_GET['reason'] ) ) : '', array( 'not_found', 'not_listed', 'bad_request' ), true ) ? __( 'That site could not be removed. Enter the license key shown in this site\'s license details, and check the site is still on the license.', 'wp-easycart' ) : __( 'The development site could not be removed just now. Try again in a few minutes.', 'wp-easycart' ),
	),
);
/* A key the server did not know or accept: point to where the right key is. */
$wp_easycart_regn_key_help = array( 'activate-no-key-found', 'activate-registration-failed', 'activate-failed', 'dev-not-found' );
$wp_easycart_regn_flash    = null;
foreach ( $wp_easycart_regn_codes as $wp_easycart_regn_kind => $wp_easycart_regn_map ) {
	$wp_easycart_regn_code = isset( $_GET[ $wp_easycart_regn_kind ] ) ? sanitize_key( wp_unslash( $_GET[ $wp_easycart_regn_kind ] ) ) : '';
	if ( '' !== $wp_easycart_regn_code && isset( $wp_easycart_regn_map[ $wp_easycart_regn_code ] ) ) {
		$wp_easycart_regn_flash = array(
			'kind'    => $wp_easycart_regn_kind,
			'message' => $wp_easycart_regn_map[ $wp_easycart_regn_code ],
			'account' => 'error' === $wp_easycart_regn_kind && in_array( $wp_easycart_regn_code, $wp_easycart_regn_key_help, true ) && ( in_array( $wp_easycart_regn_code, array( 'activate-no-key-found', 'dev-not-found' ), true ) || $wp_easycart_regn_refused ),
		);
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

if ( $wp_easycart_regn_flash ) :
	?>
	<div class="ecreg-notice <?php echo 'success' === $wp_easycart_regn_flash['kind'] ? 'is-ok' : 'is-ended'; ?>" role="<?php echo 'success' === $wp_easycart_regn_flash['kind'] ? 'status' : 'alert'; ?>">
		<span class="dashicons <?php echo 'success' === $wp_easycart_regn_flash['kind'] ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
		<span><?php echo esc_html( $wp_easycart_regn_flash['message'] ); ?></span>
		<?php if ( $wp_easycart_regn_flash['account'] ) : ?>
		<a class="ecv2-btn ecv2-btn-sm" href="https://www.wpeasycart.com/my-account/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Find your key', 'wp-easycart' ); ?></a>
		<?php endif; ?>
	</div>
	<?php
endif;
