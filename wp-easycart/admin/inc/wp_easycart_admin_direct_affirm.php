<?php
/**
 * Direct Affirm is retired ( 6.0.6 ): a store that had WP EasyCart PRO's own Affirm connection switched on is told once on EasyCart
 * screens that checkout no longer offers it and that Affirm goes through Stripe now ( wp_easycart_direct_affirm_retired() reads the switch
 * as off ). Got it forgets the saved switch.
 *
 * @package WP EasyCart
 * @since 6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_direct_affirm' ) ) :

	/**
	 * The notice for stores that had direct Affirm on.
	 */
	class wp_easycart_admin_direct_affirm {

		/** The notice's Got it ( admin-post action and nonce ). */
		const NOTICE_ACTION = 'wp_easycart_direct_affirm_notice';

		/** Hooks. */
		public static function init() {
			add_action( 'wp_easycart_admin_messages', array( __CLASS__, 'notice' ), 16 );
			add_action( 'admin_post_' . self::NOTICE_ACTION, array( __CLASS__, 'dismiss_notice' ) );
		}

		/**
		 * Whether the store saved direct Affirm as on. The switch itself always reads as off now, so the saved value is read from the
		 * options WordPress loaded, else from the table.
		 *
		 * @return bool
		 */
		public static function saved_on() {
			global $wpdb;
			$all = wp_load_alloptions();
			if ( isset( $all['ec_option_use_affirm'] ) ) {
				$value = $all['ec_option_use_affirm'];
			} else {
				$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'ec_option_use_affirm' ) );
			}
			return '1' === (string) $value;
		}

		/** On EasyCart screens, while the saved switch is on: checkout no longer offers direct Affirm. */
		public static function notice() {
			if ( ! current_user_can( 'manage_options' ) || ! self::saved_on() ) {
				return;
			}
			$done   = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NOTICE_ACTION ), self::NOTICE_ACTION );
			$notice = wp_easycart_admin::notice_html(
				'warning',
				__( 'Affirm now goes through Stripe', 'wp-easycart' ),
				array(
					'detail'      => __( 'Your store had the older direct Affirm connection switched on. It could no longer finish orders, so checkout stopped offering it in this update. To keep offering Affirm, switch it on in Stripe\'s payment methods under Settings › Payments. Refunds of orders it took still go through Affirm.', 'wp-easycart' ),
					'dismissible' => false,
					'actions'     => array(
						array(
							'label'   => __( 'Open Payment Settings', 'wp-easycart' ),
							'url'     => admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ),
							'primary' => true,
						),
						array(
							'label' => __( 'Got it', 'wp-easycart' ),
							'url'   => $done,
						),
					),
				)
			);
			echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes every part.
		}

		/** Forget the saved switch ( the notice's Got it ): direct Affirm stays off, the notice goes. */
		public static function forget() {
			delete_option( 'ec_option_use_affirm' );
		}

		/** The admin-post handler of the notice's Got it. */
		public static function dismiss_notice() {
			if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NOTICE_ACTION ) ) {
				wp_die( esc_html__( 'This link has expired. Go back and try again.', 'wp-easycart' ) );
			}
			self::forget();
			$back = wp_get_referer();
			wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) );
			exit;
		}
	}

	wp_easycart_admin_direct_affirm::init();

endif;
