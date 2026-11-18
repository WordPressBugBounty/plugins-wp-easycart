<?php
/**
 * The window an ended Pro trial sees ( 6.0.8, Matt: "a really clean process for going from trial to paid license" ). Plan, mockup
 * and D1–D8, all as recommended: https://claude.ai/artifact/TvgTKjnevNWAQycko87Mrh
 *
 * While the trial has ended ( active(): WP EasyCart PRO's own rule, a trial whose end date is before today ), every EasyCart screen
 * shows only this window in place of its content: choose a plan ( the pricing page ), enter the key ( WP EasyCart PRO's activation,
 * name and email filled in ), or switch to the free edition ( admin-post wp_easycart_switch_to_free: WP EasyCart PRO is deactivated,
 * nothing is deleted ). The admin frame prints no notices meanwhile ( no PRO banner, WP EasyCart Premium notice, renewal banner or
 * upsell strip ) and no trial strip. Before 6.0.8 WP EasyCart PRO drew the whole Registration page inside the notices hook, which
 * the one-banner folding ( 6.0.5 ) put away under Notices, so the page read blank; WP EasyCart PRO 6.0.7's hook is taken off here.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_trial_ended' ) ) :

	/**
	 * The ended trial's window.
	 */
	class wp_easycart_admin_trial_ended {

		/** Nonce action of the switch to the free edition. */
		const NONCE = 'wp-easycart-switch-to-free';

		/**
		 * Kept per request.
		 *
		 * @var bool|null
		 */
		private static $active = null;

		/** Hooks. */
		public static function init() {
			add_action( 'admin_post_wp_easycart_switch_to_free', array( __CLASS__, 'switch_to_free' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'wp_easycart_admin_messages', array( __CLASS__, 'switched_notice' ), 2 );
		}

		/**
		 * Whether the trial has ended: WP EasyCart PRO's lock rule ( trial_expired_check() ), a trial whose end date is before today,
		 * the licensing server answering. Filter wp_easycart_admin_trial_ended.
		 *
		 * @return bool
		 */
		public static function active() {
			if ( null !== self::$active ) {
				return self::$active;
			}
			$active = false;
			if ( function_exists( 'wp_easycart_admin_license' ) ) {
				$data = wp_easycart_admin_license()->license_data;
				if ( is_object( $data ) && empty( $data->response_error ) && ! empty( $data->is_trial ) && ! empty( $data->support_end_date ) ) {
					$end    = strtotime( (string) $data->support_end_date );
					$active = ( false !== $end && strtotime( gmdate( 'Y-m-d', $end ) ) < strtotime( gmdate( 'Y-m-d' ) ) );
				}
			}
			/**
			 * Whether an ended Pro trial's window replaces the EasyCart screens.
			 *
			 * @since 6.0.8
			 * @param bool $active Ended trial.
			 */
			$active = (bool) apply_filters( 'wp_easycart_admin_trial_ended', $active );
			if ( did_action( 'plugins_loaded' ) ) {
				self::$active = $active;
			}
			return $active;
		}

		/**
		 * Called by the admin frame before it prints: WP EasyCart PRO 6.0.7 and older draw their own banner and the Registration page in
		 * the notices; nothing else prints there while the window shows ( D2 ).
		 */
		public static function take_over() {
			remove_all_actions( 'wp_easycart_admin_messages' );
			remove_all_actions( 'wp_easycart_admin_shell_content' );
			add_action( 'wp_easycart_admin_shell_content', array( __CLASS__, 'render' ) );
		}

		/** The window ( admin/template/registration/trial-ended-v2.php ). */
		public static function render() {
			include EC_PLUGIN_DIRECTORY . '/admin/template/registration/trial-ended-v2.php';
		}

		/** The window's styles, on EasyCart screens while it shows. */
		public static function enqueue() {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
			if ( ( 0 !== strpos( $page, 'wp-easycart' ) && 'ec_adminv2' !== $page ) || ! self::active() ) {
				return;
			}
			wp_enqueue_style( 'wp_easycart_admin_trial_ended_css', plugins_url( '/admin/css/trial-ended-v2.css', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' ), array(), EC_CURRENT_VERSION );
		}

		/**
		 * The name and email the key is activated with ( D3 ): the trial's saved email, the saved name, else the person's profile.
		 *
		 * @return array name, email
		 */
		public static function owner() {
			$info  = get_option( 'wp_easycart_license_info' );
			$name  = ( is_array( $info ) && ! empty( $info['customer_name'] ) ) ? (string) $info['customer_name'] : '';
			$email = ( is_array( $info ) && ! empty( $info['customer_email'] ) ) ? (string) $info['customer_email'] : '';
			$user  = wp_get_current_user();
			if ( '' === $name && $user && $user->exists() ) {
				$name = trim( $user->first_name . ' ' . $user->last_name );
				if ( '' === $name && $user->display_name !== $user->user_login ) {
					$name = (string) $user->display_name;
				}
			}
			if ( '' === $email && $user && $user->exists() ) {
				$email = (string) $user->user_email;
			}
			return array(
				'name'  => $name,
				'email' => $email,
			);
		}

		/** Who may enter the key ( WP EasyCart PRO's license forms ). */
		public static function can_activate() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_registration' );
		}

		/** Who may switch to the free edition. */
		public static function can_switch() {
			return current_user_can( 'activate_plugins' );
		}

		/** WP EasyCart PRO's file, as WordPress names an active plugin. */
		public static function pro_basename() {
			if ( defined( 'WP_EASYCART_ADMIN_PRO_PLUGIN_DIR' ) ) {
				$base = plugin_basename( trailingslashit( WP_EASYCART_ADMIN_PRO_PLUGIN_DIR ) . 'wp-easycart-admin-pro.php' );
				if ( '' !== $base ) {
					return $base;
				}
			}
			return class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::PRO_BASENAME : 'wp-easycart-pro/wp-easycart-admin-pro.php';
		}

		/**
		 * Switch to the free edition ( D4 ): WP EasyCart PRO is deactivated, nothing is deleted ( its settings, the trial's key and
		 * every store record stay ); WP EasyCart Premium keeps its own choice. Back to the EasyCart dashboard with ec_free=1.
		 */
		public static function switch_to_free() {
			if ( ! self::can_switch() ) {
				wp_die( esc_html__( 'You don\'t have permission to switch plugins off.', 'wp-easycart' ), '', array( 'response' => 403 ) );
			}
			check_admin_referer( self::NONCE );
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$base = self::pro_basename();
			if ( is_plugin_active( $base ) ) {
				deactivate_plugins( $base );
			}
			/**
			 * An ended trial switched to the free edition.
			 *
			 * @since 6.0.8
			 * @param string $base WP EasyCart PRO's basename.
			 */
			do_action( 'wp_easycart_switched_to_free', $base );
			wp_safe_redirect( admin_url( 'admin.php?page=wp-easycart-dashboard&ec_free=1' ) );
			exit;
		}

		/** After the switch, said once on the screen it lands on. */
		public static function switched_notice() {
			if ( ! isset( $_GET['ec_free'] ) || '1' !== sanitize_key( wp_unslash( $_GET['ec_free'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only result after the nonce-checked switch.
				return;
			}
			$html = wp_easycart_admin::notice_html(
				'success',
				__( 'You\'re on the free edition.', 'wp-easycart' ),
				array(
					'detail'  => __( 'WP EasyCart PRO is switched off. Your products, orders and settings are all here, and a license key brings Pro back any time.', 'wp-easycart' ),
					'class'   => 'ecsh-result',
					'actions' => array(
						array(
							'label' => __( 'Registration', 'wp-easycart' ),
							'url'   => admin_url( 'admin.php?page=wp-easycart-registration&subpage=registration' ),
							'link'  => true,
						),
					),
				)
			);
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by notice_html().
		}
	}

	wp_easycart_admin_trial_ended::init();

endif;
