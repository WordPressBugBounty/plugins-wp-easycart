<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecv2_payment_settings_guard' ) ) {
	/**
	 * Permission + nonce guard for the payment gateway settings saves ( wp_ajax_ec_admin_ajax_save_* ).
	 *
	 * Allows administrators, and store managers who can reach Settings ( wpec_settings + wpec_manager, the same
	 * pair these handlers required before ). The nonce is the Payment settings nonce printed by the classic
	 * Payment page and the V2 gateway drawer ( field wp_easycart_payment_settings_nonce, action
	 * wp-easycart-settings-payment ), posted by admin/js/payment.js as wp_easycart_nonce. On failure it answers
	 * with a JSON error ( HTTP 403 ) and stops the request, so nothing is saved.
	 *
	 * @since 6.0.0
	 * @return bool True once the request has passed ( repeat calls in the same request are free ).
	 */
	function ecv2_payment_settings_guard() {
		static $passed = false;
		if ( $passed ) {
			return true;
		}
		if ( ! current_user_can( 'manage_options' ) && ! ( current_user_can( 'wpec_settings' ) && current_user_can( 'wpec_manager' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change the payment settings.', 'wp-easycart' ) ), 403 );
		}
		if ( ! isset( $_POST['wp_easycart_nonce'] ) || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-settings-payment' ) ) {
			wp_send_json_error( array( 'message' => __( 'The payment settings were not saved because this page is out of date or your session expired. Reload the page and save again.', 'wp-easycart' ) ), 403 );
		}
		$passed = true;
		return true;
	}
}

if ( ! function_exists( 'ecv2_payment_link_guard' ) ) {
	/**
	 * Permission + nonce guard for the Payment settings GET links that change gateway state ( Square disconnect
	 * and renew, PayPal disconnect ). Same capability pair as ecv2_payment_settings_guard(). The link must carry
	 * the _wpnonce that wp_nonce_url( $url, $action ) adds; check_admin_referer() stops the request with the
	 * standard "The link you followed has expired" screen when it does not, so nothing changes.
	 *
	 * @since 6.0.0
	 * @param string $action Nonce action, e.g. wp-easycart-payment-square-disconnect.
	 * @return bool True once the request has passed.
	 */
	function ecv2_payment_link_guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) && ! ( current_user_can( 'wpec_settings' ) && current_user_can( 'wpec_manager' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to change the payment settings.', 'wp-easycart' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
		return true;
	}
}

if ( ! function_exists( 'ecv2_payment_settings_guard_pro_saves' ) ) {
	/**
	 * Runs ecv2_payment_settings_guard() ahead of the PRO gateway save handlers ( priority 0 on their
	 * wp_ajax_ hooks ). PRO 6.0.0 checks inside every handler as well; this covers sites that update the
	 * free plugin before PRO, whose older handlers saved gateway credentials without any check.
	 *
	 * @since 6.0.0
	 */
	function ecv2_payment_settings_guard_pro_saves() {
		$actions = array(
			'2checkout_thirdparty', 'cashfree', 'dwolla', 'nets', 'payfast', 'payfort', 'paymentexpress_thirdparty',
			'realex_thirdparty', 'redsys', 'sagepay_paynow_za', 'skrill', 'live_gateway_selection', 'amazonpay',
			'authorize', 'beanstream', 'braintree', 'chronopay', 'virtualmerchant', 'eway', 'firstdata', 'goemerchant',
			'intuit', 'migs', 'moneris_ca', 'moneris_us', 'nmi', 'payline', 'paymentexpress', 'paypal_pro',
			'paypal_payments_pro', 'paypoint', 'realex', 'sagepay', 'sagepayus', 'securenet', 'securepay', 'stripe',
			'square_pro', 'square_sync', 'square_product_sync', 'square_webhooks', 'cardpointe',
		);
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_ec_admin_ajax_save_' . $action, 'ecv2_payment_settings_guard', 0, 0 );
		}
	}
	ecv2_payment_settings_guard_pro_saves();
}

if ( ! class_exists( 'wp_easycart_admin_payments' ) ) :

	final class wp_easycart_admin_payments {

		protected static $_instance = null;

		public $payments_dir;

		public $third_party_gateways;
		public $live_gateways;

		public $cart_page;
		public $permalink_divider;

		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}
			return self::$_instance;
		}

		public function __construct() {
			// Setup File Names ( the gateway partials live in payments_dir; the V2 Payment page resolves them itself )
			$this->payments_dir					= EC_PLUGIN_DIRECTORY . '/admin/template/settings/payments/';

			// Link Information
			$cart_page_id = get_option('ec_option_cartpage');
			if ( function_exists( 'icl_object_id' ) ) {
				$cart_page_id = icl_object_id( $cart_page_id, 'page', true, ICL_LANGUAGE_CODE );
			}
			$this->cart_page = get_permalink( $cart_page_id );
			if ( class_exists( 'WordPressHTTPS' ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$this->cart_page = $https_class->makeUrlHttps( $this->cart_page );
			}
			if ( substr_count( $this->cart_page, '?' ) )					$this->permalink_divider = '&';
			else														$this->permalink_divider = '?';

			// Setup Default Payment Options
			$this->third_party_gateways = array(
				'2checkout_thirdparty' => '2Checkout',
				'cashfree' => 'CashFree',
				'dwolla_thirdparty' => 'Dwolla',
				'nets' => 'Nets Nexaxept',
				'payfast_thirdparty' => 'PayFast',
				'payfort' => 'Payfort',
				'paymentexpress_thirdparty' => 'Payment Express PxPay 2.0',
				'realex_thirdparty' => 'Realex',
				'redsys' => 'Redsys',
				'sagepay_paynow_za' => 'SagePay Pay Now South Africa',
				'skrill' => 'Skrill',
				'custom_thirdparty' => __( 'Custom Gateway', 'wp-easycart' ),
			);
			$this->live_gateways = array(
				'authorize' => 'Authorize.net',
				'beanstream' => 'Bambora',
				'braintree' => 'Braintree S2S',
				'cardpointe' => 'Cardpointe',
				'chronopay' => 'Chronopay',
				'virtualmerchant' => 'Converge (Virtual Merchant)',
				'eway' => 'Eway',
				'firstdata' => 'First Data Payeezy (e4)',
				'goemerchant' => 'GoeMerchant',
				'intuit' => 'Intuit Payments',
				'migs' => 'MIGS', 
				'moneris_ca' => 'Moneris Canada',
				'moneris_us' => 'Moneris USA',
				'nmi' => 'Network Merchants (NMI)',
				'sagepay' => 'Opayo by Elavon (Formerly Sagepay)',
				'sagepayus' => 'Paya (Previously Sagepay US)',
				'payline' => 'Payline',
				'paymentexpress' => 'Payment Express PxPost',
				'paypal_pro' => 'PayPal PayFlow Pro',
				'paypal_payments_pro' => 'PayPal Payments Pro',
				'paypoint' => 'PayPoint',
				'paytrace' => 'PayTrace',
				'realex' => 'Realex',
				'securepay' => 'SecurePay',
				'stripe' => 'Stripe (v1)',
				'securenet' => 'WorldPay',
				'custom' => __( 'Custom Payment Gateway', 'wp-easycart' ),
			);
			/* 6.0.6: Moneris USA no longer takes payments; it stays only for a store still set to it ( wp_easycart_admin_payment_v2::retired_gateways() ). */
			if ( 'moneris_us' !== get_option( 'ec_option_payment_process_method' ) ) {
				unset( $this->live_gateways['moneris_us'] );
			}
			/* 6.0.6: Dwolla can no longer take a payment either ( wp_easycart_third_party_payment::retired() ): listed only for a store still set to it. */
			if ( 'dwolla_thirdparty' !== get_option( 'ec_option_payment_third_party' ) ) {
				unset( $this->third_party_gateways['dwolla_thirdparty'] );
			}

			add_filter( 'wp_easycart_admin_success_messages', array( $this, 'add_success_messages' ) );
			add_filter( 'wp_easycart_admin_error_messages', array( $this, 'add_failure_messages' ) );

			add_action( 'wp_easycart_process_get_form_action', array( $this, 'disconnect_paypal' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'onboard_stripe' ) );

			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_square_app' ) );
		}

		public function add_success_messages( $messages ) {
			if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-sandbox-connected' ) {
				$messages[] = __( 'Connected to Stripe Sandbox Successfully!', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-live-connected' ) {
				$messages[] = __( 'Connected to Stripe Successfully! You can now process live transactions.', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-sandbox-mode' ) {
				$messages[] = __( 'Stripe is now in Sandbox Mode, test orders only!', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-live-mode' ) {
				$messages[] = __( 'Stripe is now in Live Mode, you can process live transactions', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-sandbox-disconnected' ) {
				$messages[] = __( 'Sandbox keys have been removed from your site. You will still have to revoke access from your Stripe account.', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && $_GET['success'] == 'stripe-live-disconnected' ) {
				$messages[] = __( 'Live keys have been removed from your site. You will still have to revoke access from your Stripe account.', 'wp-easycart' );
			}
			return $messages;
		}

		public function add_failure_messages( $messages ) {
			if ( isset( $_GET['error'] ) && $_GET['error'] == 'stripe-onboarding-error' ) {
				$messages[] = __( 'An error occured during the authorization of your Stripe account. Please try again or contact WP EasyCart for assistence.', 'wp-easycart' );
			}
			return $messages;
		}



		/**
		 * Include a gateway settings partial from this instance, so the partial can read $this->cart_page and
		 * $this->permalink_divider the way it does on the classic Payment page ( the PRO dwolla_thirdparty.php and
		 * realex_thirdparty.php partials print a callback URL from them ). The V2 gateway drawer
		 * ( wp_easycart_admin_payment_v2::ajax_gateway_form(), a static handler ) uses this instead of a bare
		 * include, which fatals on "Using $this when not in object context" with those partials.
		 *
		 * @since 6.0.0
		 * @param string $file Absolute path of the partial; the caller has already checked it exists.
		 */
		public function include_gateway_partial( $file ) {
			if ( ! is_string( $file ) || '' === $file || ! file_exists( $file ) ) {
				return;
			}
			include $file;
		}

		public function update_manual_billing_settings() {
			ecv2_payment_settings_guard();

			update_option( 'ec_option_use_direct_deposit', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_use_direct_deposit'] ) );
			update_option( 'ec_option_direct_deposit_message', sanitize_textarea_field( wp_unslash( $_POST['ec_option_direct_deposit_message'] ) ) );

			if ( isset( $_POST['ec_language_field']['cart_payment_information_manual_payment'] ) ) {
				$_POST['ec_language_field']['cart_payment_information_manual_payment'] = sanitize_text_field( wp_unslash( $_POST['ec_language_field']['cart_payment_information_manual_payment'] ) );
			}

			wp_easycart_language()->update_language_data();
			do_action( 'wpeasycart_manual_billing_updated', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_use_direct_deposit'] ) );
		}

		public function update_third_party_selection() {
			ecv2_payment_settings_guard();

			if ( ! isset( $_POST['ec_option_payment_third_party'] ) ) {
				return false;
			}
			$third_party = sanitize_text_field( wp_unslash( $_POST['ec_option_payment_third_party'] ) );
			if ( ! in_array( $third_party, $this->known_third_party_keys(), true ) ) {
				return false;
			}
			update_option( 'ec_option_payment_third_party', $third_party );
			do_action( 'wpeasycart_third_party_payment_updated', $third_party );
			return true;
		}

		/**
		 * Third-party gateway keys the settings may store, plus '0' ( none ): the V2 gateway catalog, the legacy
		 * list and its 'wp_easycart_admin_third_party_gateways' filter.
		 *
		 * @since 6.0.0
		 * @return string[]
		 */
		public function known_third_party_keys() {
			$keys = array( '0', 'paypal' );
			if ( class_exists( 'wp_easycart_admin_payment_v2' ) && method_exists( 'wp_easycart_admin_payment_v2', 'catalog' ) ) {
				foreach ( (array) wp_easycart_admin_payment_v2::catalog() as $key => $gw ) {
					if ( is_array( $gw ) && isset( $gw['role'] ) && 'third_party' === $gw['role'] ) {
						$keys[] = (string) $key;
					}
				}
			}
			$legacy = apply_filters( 'wp_easycart_admin_third_party_gateways', (array) $this->third_party_gateways );
			foreach ( array_keys( (array) $legacy ) as $key ) {
				$keys[] = (string) $key;
			}
			return array_values( array_unique( $keys ) );
		}

		public function update_paypal() {
			ecv2_payment_settings_guard();

			$paypal_email = ( isset( $_POST['ec_option_paypal_email'] ) ) ? sanitize_email( wp_unslash( $_POST['ec_option_paypal_email'] ) ) : '';
			update_option( 'ec_option_paypal_email', $paypal_email );

			update_option( 'ec_option_paypal_enable_pay_now', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_enable_pay_now'] ) );
			update_option( 'ec_option_paypal_enable_credit', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_enable_credit'] ) );
			update_option( 'ec_option_paypal_sandbox_access_token_expires', 0 );
			update_option( 'ec_option_paypal_production_access_token_expires', 0 );

			update_option( 'ec_option_paypal_currency_code', wp_easycart_admin_verification()->filter_chars( sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_currency_code'] ) ), 3 ) );
			update_option( 'ec_option_paypal_use_selected_currency', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_use_selected_currency'] ) );
			update_option( 'ec_option_paypal_use_venmo', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_use_venmo'] ) );
			update_option( 'ec_option_paypal_use_card', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_use_card'] ) );
			update_option( 'ec_option_paypal_use_paylater', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_use_paylater'] ) );
			update_option( 'ec_option_paypal_lc', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_lc'] ) ) );
			update_option( 'ec_option_paypal_charset', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_charset'] ) ) );
			update_option( 'ec_option_paypal_weight_unit', wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_weight_unit'] ) ), array( 'lbs', 'kgs', 'oz', 'g' ) ) ); /* 6.0.5: ounces and grams */
			update_option( 'ec_option_paypal_use_sandbox', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_use_sandbox'] ) );
			update_option( 'ec_option_paypal_collect_shipping', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_collect_shipping'] ) );

			update_option( 'ec_option_paypal_button_color', wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_button_color'] ) ), array( 'gold', 'blue', 'silver', 'black' ) ) );
			update_option( 'ec_option_paypal_button_shape', wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_button_shape'] ) ), array( 'pill', 'rect' ) ) );
			update_option( 'ec_option_paypal_express_page1_checkout', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_paypal_express_page1_checkout'] ) );

			/* 6.0.2: the container ids are text, and the panel has no field for them: payment.js posts them empty, which
			   used to save 0 and made every storefront page load PayPal's tag manager for container "0". */
			foreach ( array( 'ec_option_paypal_marketing_solution_cid_sandbox', 'ec_option_paypal_marketing_solution_cid_production' ) as $cid_option ) {
				$cid = isset( $_POST[ $cid_option ] ) ? sanitize_text_field( wp_unslash( $_POST[ $cid_option ] ) ) : '';
				if ( '' !== $cid && '0' !== $cid ) {
					update_option( $cid_option, $cid );
				}
			}

			do_action( 'wp_easycart_paypal_standard_updated' );
		}

		public function update_pro_paypal() {
			ecv2_payment_settings_guard();

			update_option( 'ec_option_paypal_email', sanitize_email( wp_unslash( $_POST['ec_option_paypal_email'] ) ) );

			update_option( 'ec_option_paypal_enable_pay_now', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_enable_pay_now'] ) ) );
			update_option( 'ec_option_paypal_enable_credit', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_enable_credit'] ) ) );
			update_option( 'ec_option_paypal_sandbox_access_token_expires', 0 );
			update_option( 'ec_option_paypal_production_access_token_expires', 0 );

			update_option( 'ec_option_paypal_sandbox_app_id', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_sandbox_app_id'] ) ) );
			update_option( 'ec_option_paypal_sandbox_secret', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_sandbox_secret'] ) ) );

			update_option( 'ec_option_paypal_production_app_id', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_production_app_id'] ) ) );
			update_option( 'ec_option_paypal_production_secret', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_production_secret'] ) ) );

			update_option( 'ec_option_paypal_currency_code', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_currency_code'] ) ) );
			update_option( 'ec_option_paypal_use_selected_currency', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_use_selected_currency'] ) ) );
			update_option( 'ec_option_paypal_lc', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_lc'] ) ) );
			update_option( 'ec_option_paypal_charset', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_charset'] ) ) );
			update_option( 'ec_option_paypal_weight_unit', wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_weight_unit'] ) ), array( 'lbs', 'kgs', 'oz', 'g' ) ) );
			update_option( 'ec_option_paypal_use_sandbox', (int) $_POST['ec_option_paypal_use_sandbox'] );
			update_option( 'ec_option_paypal_collect_shipping', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_collect_shipping'] ) ) );

			update_option( 'ec_option_paypal_button_color', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_button_color'] ) ) );
			update_option( 'ec_option_paypal_button_shape', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_button_shape'] ) ) );
			update_option( 'ec_option_paypal_express_page1_checkout', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_express_page1_checkout'] ) ) );

			update_option( 'ec_option_paypal_marketing_solution_cid_sandbox', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_marketing_solution_cid_sandbox'] ) ) );
			update_option( 'ec_option_paypal_marketing_solution_cid_production', sanitize_text_field( wp_unslash( $_POST['ec_option_paypal_marketing_solution_cid_production'] ) ) );

			do_action( 'wp_easycart_paypal_standard_updated' );
		}

		public function disconnect_paypal() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				return;
			}

			if ( ! isset( $_GET['ec_admin_form_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatch only; the matching action is verified by ecv2_payment_link_guard() below.
				return;
			}
			$form_action = sanitize_key( wp_unslash( $_GET['ec_admin_form_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatch only; verified below before anything changes.
			$cleared     = array(
				'paypal-express-sandbox-disconnect'      => array( 'ec_option_paypal_sandbox_webhook_id', 'ec_option_paypal_sandbox_merchant_id', 'ec_option_paypal_sandbox_webhook_key' ),
				'paypal-express-production-disconnect'   => array( 'ec_option_paypal_production_webhook_id', 'ec_option_paypal_production_merchant_id', 'ec_option_paypal_production_webhook_key' ),
				'paypal-marketing-sandbox-disconnect'    => array( 'ec_option_paypal_marketing_solution_cid_sandbox' ),
				'paypal-marketing-production-disconnect' => array( 'ec_option_paypal_marketing_solution_cid_production' ),
			);
			if ( ! isset( $cleared[ $form_action ] ) ) {
				return;
			}
			ecv2_payment_link_guard( 'wp-easycart-payment-paypal-disconnect' );
			foreach ( $cleared[ $form_action ] as $option_name ) {
				update_option( $option_name, '' );
			}
			/* 6.0.2: the account's notification registration goes with it ( WP EasyCart Connect's registration id, the key,
			   a key still being registered, the last problem ); connecting again registers afresh. */
			if ( class_exists( 'wp_easycart_paypal_webhooks' ) && in_array( $form_action, array( 'paypal-express-sandbox-disconnect', 'paypal-express-production-disconnect' ), true ) ) {
				wp_easycart_paypal_webhooks::forget( ( 'paypal-express-sandbox-disconnect' === $form_action ) ? 'sandbox' : 'production' );
			}
			wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array() );
		}

		/**
		 * The Stripe ( Connect ) options posted by ec_admin_save_stripe_connect_options() ( admin/js/payment.js ).
		 *
		 * 6.0.2: only the fields posted are saved. The live gateway and test mode come only from the Live / Test mode switches;
		 * saving the currency or a checkout option used to post them too and turned off another live gateway. The pay later
		 * minimum is kept as a whole amount: it was cut to 0 or 1, so every save put Stripe's default back.
		 *
		 * @since 6.0.2 only the posted fields.
		 */
		public function save_stripe_connect() {
			ecv2_payment_settings_guard();
			$verify = wp_easycart_admin_verification();

			if ( isset( $_POST['ec_option_stripe_connect_use_sandbox'] ) ) {
				update_option( 'ec_option_stripe_connect_use_sandbox', $verify->filter_bool_int( (int) $_POST['ec_option_stripe_connect_use_sandbox'] ) );
			}
			if ( isset( $_POST['ec_option_payment_process_method'] ) ) {
				update_option( 'ec_option_payment_process_method', $verify->filter_list( sanitize_text_field( wp_unslash( $_POST['ec_option_payment_process_method'] ) ), array( 'stripe_connect' ) ) );
			}
			if ( isset( $_POST['ec_option_stripe_currency'] ) ) {
				update_option( 'ec_option_stripe_currency', $verify->filter_chars( sanitize_text_field( wp_unslash( $_POST['ec_option_stripe_currency'] ) ), 3 ) );
			}
			if ( isset( $_POST['ec_option_stripe_company_country'] ) ) {
				update_option( 'ec_option_stripe_company_country', $verify->filter_chars( sanitize_text_field( wp_unslash( $_POST['ec_option_stripe_company_country'] ) ), 2 ) );
			}
			foreach ( array( 'ec_option_stripe_payment_theme', 'ec_option_stripe_payment_layout', 'ec_option_stripe_subscription_notices', 'ec_option_stripe_connect_webhook_secret', 'ec_option_stripe_sandbox_webhook_secret' ) as $option ) { /* 6.0.4: the test-mode webhook's secret too */
				if ( isset( $_POST[ $option ] ) ) {
					update_option( $option, sanitize_text_field( wp_unslash( $_POST[ $option ] ) ) );
				}
			}
			if ( isset( $_POST['ec_option_stripe_pay_later_minimum'] ) ) {
				$minimum = trim( sanitize_text_field( wp_unslash( $_POST['ec_option_stripe_pay_later_minimum'] ) ) );
				update_option( 'ec_option_stripe_pay_later_minimum', ( '' === $minimum || ! is_numeric( $minimum ) ) ? '' : (string) max( 0, (int) $minimum ) );
			}

			$switches = array(
				'ec_option_stripe_address_autocomplete',
				'ec_option_stripe_affirm',
				'ec_option_stripe_afterpay',
				'ec_option_stripe_klarna',
				'ec_option_stripe_amazon_pay',
				'ec_option_stripe_enable_apple_pay',
				'ec_option_stripe_disable_wallet_first',
				'ec_option_stripe_alipay',
				'ec_option_stripe_grabpay',
				'ec_option_stripe_wechat',
				'ec_option_stripe_link',
				'ec_option_stripe_bancontact',
				'ec_option_stripe_blik',
				'ec_option_stripe_eps',
				'ec_option_stripe_fpx',
				'ec_option_stripe_giropay',
				'ec_option_stripe_enable_ideal',
				'ec_option_stripe_p24',
				'ec_option_stripe_sofort',
				'ec_option_stripe_bacs',
				'ec_option_stripe_becs',
				'ec_option_stripe_sepa',
				'ec_option_stripe_pix',
				'ec_option_stripe_paynow',
				'ec_option_stripe_promptpay',
				'ec_option_stripe_boleto',
				'ec_option_stripe_konbini',
				'ec_option_stripe_oxxo',
			);
			foreach ( $switches as $option ) {
				if ( isset( $_POST[ $option ] ) ) {
					update_option( $option, $verify->filter_bool_int( (int) $_POST[ $option ] ) );
				}
			}
		}

		public function save_stripe_connect_option() {
			ecv2_payment_settings_guard();

			$options = array( 'ec_option_stripe_affirm', 'ec_option_stripe_afterpay', 'ec_option_stripe_klarna', 'ec_option_stripe_amazon_pay', 'ec_option_stripe_enable_apple_pay', 'ec_option_stripe_disable_wallet_first', 'ec_option_stripe_alipay', 'ec_option_stripe_grabpay', 'ec_option_stripe_wechat', 'ec_option_stripe_link', 'ec_option_stripe_bancontact', 'ec_option_stripe_blik', 'ec_option_stripe_eps', 'ec_option_stripe_fpx', 'ec_option_stripe_giropay', 'ec_option_stripe_enable_ideal', 'ec_option_stripe_p24', 'ec_option_stripe_sofort', 'ec_option_stripe_bacs', 'ec_option_stripe_becs', 'ec_option_stripe_sepa', 'ec_option_stripe_pix', 'ec_option_stripe_paynow', 'ec_option_stripe_promptpay', 'ec_option_stripe_boleto', 'ec_option_stripe_konbini', 'ec_option_stripe_oxxo' );
			
			$text_options = array( 'ec_option_stripe_pay_later_minimum' );
			
			if ( isset( $_POST['update_var'] ) && in_array( $_POST['update_var'], $options ) ) {
				$val = ( isset( $_POST['val'] ) && $_POST['val'] == '1' ) ? 1 : 0;
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), $val );
			} else if ( isset( $_POST['update_var'] ) && in_array( $_POST['update_var'], $text_options ) ) {
				update_option( sanitize_text_field( wp_unslash( $_POST['update_var'] ) ), sanitize_text_field( wp_unslash( $_POST['val'] ) ) );
			}
		}

		public function onboard_stripe() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				return;
			}

			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-stripe' ) ) {
				return false;
			}

			if ( $_GET['ec_admin_form_action'] == 'stripe_onboard' && isset( $_GET['error'] ) ) {
				if ( $this->back_to_setup( array( 'error' => 'stripe-onboarding-error' ) ) ) {
					die();
				}
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&error=stripe-onboarding-error' );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'error' => 'stripe-onboarding-error' ) );
				}
				die();

			}

			if ( $_GET['ec_admin_form_action'] == 'stripe_onboard' && isset( $_GET['env'] ) && in_array( $_GET['env'], array( 'sandbox', 'production' ), true ) ) {

				$stripe_env = sanitize_key( wp_unslash( $_GET['env'] ) );
				if ( isset( $_GET['wpec_stripe_claim'] ) && class_exists( 'wp_easycart_stripe_connect_relay' ) ) {
					/* 6.0.4: WP EasyCart Connect's /stripe-v2/ sends back a one-time claim, never the account's keys; this server collects
					   them with the verifier its Connect Stripe link kept ( wp_easycart_stripe_connect_relay::handle_connect() ). */
					$claimed = wp_easycart_stripe_connect_relay::claim( sanitize_text_field( wp_unslash( $_GET['wpec_stripe_claim'] ) ) );
					if ( is_wp_error( $claimed ) ) {
						$db = new ec_db();
						$db->insert_response( 0, 1, 'Stripe Connect Claim', $claimed->get_error_message() );
						$claimed = array( 'access_token' => '', 'refresh_token' => '', 'publishable_key' => '', 'user_id' => '', 'sandbox' => ( 'sandbox' === $stripe_env ) );
					}
					$stripe_access_token    = $claimed['access_token'];
					$stripe_refresh_token   = $claimed['refresh_token'];
					$stripe_publishable_key = $claimed['publishable_key'];
					$stripe_user_id         = $claimed['user_id'];
					$stripe_env             = $claimed['sandbox'] ? 'sandbox' : 'production';
				} else {
					/* The /connect/ return ( the keys in the address ), while /stripe-v2/ is missing on Connect. */
					$stripe_access_token    = isset( $_GET['access_token'] ) ? wp_easycart_admin_verification()->min_filter( sanitize_text_field( wp_unslash( $_GET['access_token'] ) ) ) : '';
					$stripe_refresh_token   = isset( $_GET['refresh_token'] ) ? wp_easycart_admin_verification()->min_filter( sanitize_text_field( wp_unslash( $_GET['refresh_token'] ) ) ) : '';
					$stripe_publishable_key = isset( $_GET['stripe_publishable_key'] ) ? wp_easycart_admin_verification()->min_filter( sanitize_text_field( wp_unslash( $_GET['stripe_publishable_key'] ) ) ) : '';
					$stripe_user_id         = isset( $_GET['stripe_user_id'] ) ? wp_easycart_admin_verification()->min_filter( sanitize_text_field( wp_unslash( $_GET['stripe_user_id'] ) ) ) : '';
				}

				// Reject the return if any required credential is missing or blank. Do NOT save or enable the gateway.
				if ( '' == $stripe_access_token || '' == $stripe_publishable_key || '' == $stripe_user_id ) {
					if ( $this->back_to_setup( array( 'error' => 'stripe-onboarding-error' ) ) ) {
						die();
					}
					if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
						wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&error=stripe-onboarding-error' );
					} else {
						wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'error' => 'stripe-onboarding-error' ) );
					}
					die();
				}

				$stripe_option_prefix = ( 'sandbox' == $stripe_env ) ? 'ec_option_stripe_connect_sandbox_' : 'ec_option_stripe_connect_production_';
				update_option( 'ec_option_stripe_connect_use_sandbox', ( 'sandbox' == $stripe_env ) ? 1 : 0 );
				update_option( $stripe_option_prefix . 'access_token', $stripe_access_token );
				update_option( $stripe_option_prefix . 'refresh_token', $stripe_refresh_token );
				update_option( $stripe_option_prefix . 'publishable_key', $stripe_publishable_key );
				update_option( $stripe_option_prefix . 'user_id', $stripe_user_id );
				update_option( 'ec_option_payment_process_method', 'stripe_connect' );
				update_option( 'ec_option_default_payment_type', 'credit_card' );
				do_action( 'wpeasycart_live_gateway_updated', get_option( 'ec_option_payment_process_method' ) );
				$stripe_success_message = ( 'sandbox' == $stripe_env ) ? 'stripe-sandbox-connected' : 'stripe-live-connected';
				if ( $this->back_to_setup( array( 'success' => $stripe_success_message ) ) ) {
					die();
				}
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=' . $stripe_success_message );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => $stripe_success_message ) );
				}
				die();

			} else if ( $_GET['ec_admin_form_action'] == 'stripe-connect-use-sandbox' ) {
				update_option( 'ec_option_stripe_connect_use_sandbox', 1 );
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=stripe-sandbox-mode' );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => 'stripe-sandbox-mode' ) );
				}
				die();

			} else if ( $_GET['ec_admin_form_action'] == 'stripe-connect-use-production' ) {
				update_option( 'ec_option_stripe_connect_use_sandbox', 0 );
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=stripe-live-mode' );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => 'stripe-live-mode' ) );
				}
				die();

			} else if ( $_GET['ec_admin_form_action'] == 'stripe-connect-sandbox-disconnect' ) {
				update_option( 'ec_option_stripe_connect_use_sandbox', 0 );
				update_option( 'ec_option_stripe_connect_sandbox_access_token', '' );
				update_option( 'ec_option_stripe_connect_sandbox_refresh_token', '' );
				update_option( 'ec_option_stripe_connect_sandbox_publishable_key', '' );
				update_option( 'ec_option_stripe_connect_sandbox_user_id', '' );
				update_option( 'ec_option_payment_process_method', '0' );
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=stripe-sandbox-disconnected' );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => 'stripe-sandbox-disconnected' ) );
				}
				die();

			} else if ( $_GET['ec_admin_form_action'] == 'stripe-connect-production-disconnect' ) {
				update_option( 'ec_option_stripe_connect_use_sandbox', 0 );
				update_option( 'ec_option_stripe_connect_production_access_token', '' );
				update_option( 'ec_option_stripe_connect_production_refresh_token', '' );
				update_option( 'ec_option_stripe_connect_production_publishable_key', '' );
				update_option( 'ec_option_stripe_connect_production_user_id', '' );
				update_option( 'ec_option_payment_process_method', '0' );
				if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=stripe-live-disconnected' );
				} else {
					wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => 'stripe-live-disconnected' ) );
				}
				die();

			}
		}

		public function process_square_app() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				return;
			}

			if ( $_GET['ec_admin_form_action'] == 'handle-square' && isset( $_GET['wpeasycart_square_failed'] ) ) {
				$this->square_connect_failed();

			// Handle a Successful Connect Attempt
			} else if ( $_GET['ec_admin_form_action'] == 'handle-square' && isset( $_GET['wpeasycart_square_state'] ) ) {
				if ( ! isset( $_GET['wpeasycart_square_state'] ) ) {
					return false;
				}
				if ( false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['wpeasycart_square_state'] ) ), 'wp-easycart-square' ) ) {
					return false;
				}
				$merchant_id = '';
				if ( isset( $_GET['wpec_square_claim'] ) && class_exists( 'wp_easycart_square_relay' ) ) {
					/* 6.0.4: WP EasyCart Connect's /square-v3/ sends back a one-time claim, never the tokens; this server collects
					   them with the verifier its Connect Square link kept ( wp_easycart_square_relay::handle_connect() ). */
					$claimed = wp_easycart_square_relay::claim( sanitize_text_field( wp_unslash( $_GET['wpec_square_claim'] ) ) );
					if ( is_wp_error( $claimed ) ) {
						$db = new ec_db();
						$db->insert_response( 0, 1, 'Square Connect Claim', $claimed->get_error_message() );
						$this->square_connect_failed();
					}
					$access_token  = $claimed['access_token'];
					$refresh_token = $claimed['refresh_token'];
					$expires       = $claimed['expires'];
					$merchant_id   = $claimed['merchant_id'];
					$is_sandbox    = $claimed['sandbox'];
				} else {
					/* The /square-v2/ and /square-sandbox/ return ( tokens in the address ), while /square-v3/ is missing on Connect. */
					$access_token = ( isset( $_GET['access_token'] ) ) ? preg_replace( '/[^A-Za-z0-9 \-\._\~\+\/]/', '', sanitize_text_field( wp_unslash( $_GET['access_token'] ) ) ) : '';
					$refresh_token = ( isset( $_GET['refresh_token'] ) ) ? preg_replace( '/[^A-Za-z0-9 \-\._\~\+\/]/', '', sanitize_text_field( wp_unslash( $_GET['refresh_token'] ) ) ) : '';
					$expires = ( isset( $_GET['expires'] ) ) ? preg_replace( '/[^A-Za-z0-9 \-\:]/', '', sanitize_text_field( wp_unslash( $_GET['expires'] ) ) ) : '';
					$is_sandbox = isset( $_GET['sandbox'] );
				}
				if ( '' === $access_token ) {
					$this->square_connect_failed();
				}

				/* 6.0.3: connected from Products › Import only to bring the catalog in: the payment gateway stays as it is
				   ( a Stripe or PayPal store could not import from Square, since connecting made Square the gateway ). */
				$for_import = ( isset( $_GET['goto'] ) && 'import' === $_GET['goto'] );
				if ( ! $for_import ) {
					update_option( 'ec_option_payment_process_method', 'square' );
				}
				if ( $is_sandbox ) {
					update_option( 'ec_option_square_is_sandbox', 1 );
					update_option( 'ec_option_square_sandbox_application_id', '' );
					update_option( 'ec_option_square_sandbox_access_token', $access_token );
					update_option( 'ec_option_square_sandbox_refresh_token', $refresh_token );
					update_option( 'ec_option_square_sandbox_token_expires', $expires );
					if ( '' !== $merchant_id ) {
						update_option( 'ec_option_square_sandbox_merchant_id', $merchant_id );
					}

				} else {
					update_option( 'ec_option_square_is_sandbox', 0 );
					update_option( 'ec_option_square_application_id', '' );			
					update_option( 'ec_option_square_access_token', $access_token );
					update_option( 'ec_option_square_refresh_token', $refresh_token );
					update_option( 'ec_option_square_token_expires', $expires );
					if ( '' !== $merchant_id ) {
						update_option( 'ec_option_square_merchant_id', $merchant_id );
					}
				}
				if ( ! $for_import ) {
					do_action( 'wpeasycart_live_gateway_updated', get_option( 'ec_option_payment_process_method' ) );
				}

				$square = new ec_square();
				$square->set_currency();
				if ( $for_import ) {
					$square->get_location_id(); /* the first location when none is chosen yet ( the import reads its items and stock ) */
				}

				if ( !wp_next_scheduled( 'wp_easycart_square_renew_token' ) ) {
					wp_schedule_event( time(), 'daily', 'wp_easycart_square_renew_token' );
				}

				if ( $for_import ) {
					wp_redirect( 'admin.php?page=wp-easycart-products&subpage=import&source=square&connected=1' );
				} else if ( $this->back_to_setup( array( 'success' => 'square-connected' ) ) ) {
					die();
				} else if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&success=square-connected' );
				} else {
					wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment&success=square-connected' );
				}
				die();

			} else if ( $_GET['ec_admin_form_action'] == 'square-disconnect' ) {
				ecv2_payment_link_guard( 'wp-easycart-payment-square-disconnect' );
				// 6.0.8: the account the link names ( sandbox=1, live=1 ); a link that names neither ( WP EasyCart PRO's Square panel before
				// 6.0.8 ) means the account in use. It always disconnected the live one: on a sandbox store the sandbox stayed connected, so
				// connecting again only switched it back on. Square is turned off only when the account in use is the one disconnected.
				$wpec_sandbox = isset( $_GET['sandbox'] ) ? true : ( isset( $_GET['live'] ) ? false : (bool) get_option( 'ec_option_square_is_sandbox' ) );
				$wpec_in_use  = ( 'square' === get_option( 'ec_option_payment_process_method' ) ) && ( (bool) get_option( 'ec_option_square_is_sandbox' ) === $wpec_sandbox );
				if ( $wpec_sandbox ) {
					/* 6.0.4: the token goes to /square-v3/ in a POST body ( wp_easycart_square_relay ), never in the address. */
					wp_easycart_square_relay::disconnect( true, (string) get_option( 'ec_option_square_sandbox_access_token' ) );
					update_option( 'ec_option_square_sandbox_application_id', '' );
					update_option( 'ec_option_square_sandbox_access_token', '' );
					update_option( 'ec_option_square_sandbox_refresh_token', '' );
					update_option( 'ec_option_square_sandbox_token_expires', '' );

				} else {
					wp_easycart_square_relay::disconnect( false, (string) get_option( 'ec_option_square_access_token' ) );
					update_option( 'ec_option_square_application_id', '' );
					update_option( 'ec_option_square_access_token', '' );
					update_option( 'ec_option_square_refresh_token', '' );
					update_option( 'ec_option_square_token_expires', '' );
				}
				if ( $wpec_in_use ) {
					update_option( 'ec_option_payment_process_method', '0' );
					wp_clear_scheduled_hook( 'wp_easycart_square_renew_token' );
					/* 6.0.2: WP EasyCart PRO's hourly Square inventory and product syncs stop with the connection ( they kept
					 * calling Square, and the product sync ended in a fatal error ). Turn them on again after reconnecting. */
					wp_clear_scheduled_hook( 'wpeasycart_square_sync_inventory' );
					wp_clear_scheduled_hook( 'wpeasycart_square_product_sync' );
					update_option( 'ec_option_square_auto_sync', 0 );
					update_option( 'ec_option_square_auto_product_sync', 0 );
				}
				wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', array( 'success' => $wpec_sandbox ? 'square-sandbox-disconnected' : 'square-disconnected' ) );

			} else if ( $_GET['ec_admin_form_action'] == 'square-renew' ) {
				ecv2_payment_link_guard( 'wp-easycart-payment-square-renew' );
				$square = new ec_square();
				/* 6.0.8: say what happened ( it said nothing, also when Square refused a refresh token that no longer works ). */
				$wpec_renewed = $square->renew_token();
				wp_clear_scheduled_hook( 'wp_easycart_square_renew_token' );
				if ( !wp_next_scheduled( 'wp_easycart_square_renew_token' ) ) {
					wp_schedule_event( time(), 'daily', 'wp_easycart_square_renew_token' );
				}
				wp_easycart_admin()->redirect( 'wp-easycart-settings', 'payment', $wpec_renewed ? array( 'success' => 'square-renewed' ) : array( 'error' => 'square-renew-failed' ) );
			}
		}

		/**
		 * A Connect link started on Store setup › Payments ( goto = setup ) goes back there with what happened.
		 *
		 * @since 6.0.7
		 * @param array $args success or error code.
		 * @return bool Whether it redirected ( the caller dies ).
		 */
		private function back_to_setup( $args ) {
			if ( ! isset( $_GET['goto'] ) || 'setup' !== $_GET['goto'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the handler that calls this checked its nonce.
				return false;
			}
			wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', (array) $args ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) ) );
			return true;
		}

		/**
		 * Connect Square did not finish: back to where it started, with the error ( never returns ).
		 *
		 * @since 6.0.4 ( the wpeasycart_square_failed branch of process_square_app() )
		 */
		private function square_connect_failed() {
			if ( isset( $_GET['goto'] ) && 'import' === $_GET['goto'] ) { /* 6.0.3: Products › Import */
				wp_redirect( 'admin.php?page=wp-easycart-products&subpage=import&source=square&error=square-failed-to-connect' );
			} else if ( $this->back_to_setup( array( 'error' => 'square-failed-to-connect' ) ) ) {
				die();
			} else if ( isset( $_GET['goto'] ) && $_GET['goto'] == 'wizard' ) {
				wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3&error=square-failed-to-connect' );
			} else {
				wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment&error=square-failed-to-connect' );
			}
			die();
		}

		public function update_square() {
			ecv2_payment_settings_guard();

			/* 6.0.1: a field the form does not show is not posted ( ec_admin_square_fields() ); keep what is stored. */
			if ( isset( $_POST['payment_method'] ) ) {
				update_option( 'ec_option_payment_process_method', wp_easycart_admin_verification()->filter_list( sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ), array( 'square' ) ) );
			}
			if ( isset( $_POST['ec_option_square_location_id'] ) ) {
				/* 6.0.4: never '0' ( "Your default Square location" ): the account's location is saved instead ( ec_square::save_location() ). */
				$square_location = new ec_square();
				$square_location->save_location( sanitize_text_field( wp_unslash( $_POST['ec_option_square_location_id'] ) ) );
			}
			if ( isset( $_POST['ec_option_square_location_country'] ) ) {
				update_option( 'ec_option_square_location_country', wp_easycart_admin_verification()->filter_chars( sanitize_text_field( wp_unslash( $_POST['ec_option_square_location_country'] ) ), 2 ) );
			}
			if ( isset( $_POST['ec_option_square_digital_wallet'] ) ) {
				update_option( 'ec_option_square_digital_wallet', wp_easycart_admin_verification()->filter_bool_int( (int) $_POST['ec_option_square_digital_wallet'] ) );
			}
			if ( isset( $_POST['ec_option_square_merchant_name'] ) ) {
				update_option( 'ec_option_square_merchant_name', sanitize_text_field( wp_unslash( $_POST['ec_option_square_merchant_name'] ) ) );
			}

			$square = new ec_square();
			$square->set_currency();

			if ( !get_option( 'ec_option_square_is_sandbox' ) && isset( $_POST['ec_option_square_digital_wallet'] ) && (int) $_POST['ec_option_square_digital_wallet'] ) {
				$square->register_domain();
			}
		}

	}
endif; // End if class_exists check

function wp_easycart_admin_payments() {
	return wp_easycart_admin_payments::instance();
}
wp_easycart_admin_payments();

add_action( 'wp_ajax_ec_admin_ajax_save_third_party_selection', 'ec_admin_ajax_save_third_party_selection' );
function ec_admin_ajax_save_third_party_selection() {
	ecv2_payment_settings_guard();
	wp_easycart_admin_payments()->update_third_party_selection();
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_direct_deposit', 'ec_admin_ajax_save_direct_deposit' );
function ec_admin_ajax_save_direct_deposit() {
	ecv2_payment_settings_guard();
	wp_easycart_admin_payments()->update_manual_billing_settings();
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_paypal', 'ec_admin_ajax_save_paypal' );
function ec_admin_ajax_save_paypal() {
	ecv2_payment_settings_guard();
	/* 6.0.2: switching PayPal on, or between sandbox and live, registers notifications for the mode now in use. */
	$before = class_exists( 'wp_easycart_paypal_webhooks' ) ? wp_easycart_paypal_webhooks::snapshot() : null;
	wp_easycart_admin_payments()->update_third_party_selection();
	wp_easycart_admin_payments()->update_paypal();
	if ( null !== $before ) {
		wp_easycart_paypal_webhooks::settings_saved( $before );
	}
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_pro_paypal', 'ec_admin_ajax_save_pro_paypal' );
function ec_admin_ajax_save_pro_paypal() {
	ecv2_payment_settings_guard();
	$before = class_exists( 'wp_easycart_paypal_webhooks' ) ? wp_easycart_paypal_webhooks::snapshot() : null;
	wp_easycart_admin_payments()->update_third_party_selection();
	wp_easycart_admin_payments()->update_pro_paypal();
	if ( null !== $before ) {
		wp_easycart_paypal_webhooks::settings_saved( $before );
	}
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_paypal_webhooks', 'ec_admin_ajax_save_paypal_webhooks' );
/**
 * 6.0.2: the PayPal panel's Notifications button ( Set up / Secure notifications / Register again / Try again ): register
 * the mode in use again, with a new key for a store on WP EasyCart Connect. Answers what was actually saved, and the
 * Notifications group redrawn. The name keeps the ec_admin_ajax_save_ prefix so the Payments drawer refreshes the card.
 */
function ec_admin_ajax_save_paypal_webhooks() {
	ecv2_payment_settings_guard();
	if ( ! class_exists( 'wp_easycart_paypal_webhooks' ) ) {
		wp_send_json_error( array( 'message' => __( 'PayPal notifications are not available.', 'wp-easycart' ) ) );
	}
	$result = wp_easycart_paypal_webhooks::register(
		array(
			'rotate'  => true,
			'context' => 'admin',
		)
	);
	ob_start();
	wp_easycart_paypal_webhooks::print_group();
	$html = ob_get_clean();
	echo wp_json_encode(
		array(
			'status'  => $result['state'],
			'secured' => (bool) $result['secured'],
			'error'   => (string) $result['error'],
			'message' => (string) $result['message'],
			'html'    => $html,
		)
	);
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_stripe_connect', 'ec_admin_ajax_save_stripe_connect' );
function ec_admin_ajax_save_stripe_connect() {
	ecv2_payment_settings_guard();
	wp_easycart_admin_payments()->save_stripe_connect();
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_stripe_connect_option', 'ec_admin_ajax_save_stripe_connect_option' );
function ec_admin_ajax_save_stripe_connect_option() {
	ecv2_payment_settings_guard();
	wp_easycart_admin_payments()->save_stripe_connect_option();
	die();
}

add_action( 'wp_ajax_ec_admin_ajax_save_square_free', 'ec_admin_ajax_save_square_free' );
function ec_admin_ajax_save_square_free() {
	ecv2_payment_settings_guard();
	wp_easycart_admin_payments()->update_square();
	die();
}