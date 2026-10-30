<?php
/**
 * What the store requires of every order, however it is paid ( 6.0.6 ): the phone while Settings › Checkout asks for one and requires
 * it, the terms box while "Require customers to agree to the terms" is on.
 *
 * A store's report ( through Matt ): phone and terms were required, yet an order came in from the one-page checkout with neither. The
 * express buttons ( Apple Pay, Google Pay, PayPal, Venmo, Pay Later: the one-page checkout's Express checkout and the cart page ) skip the
 * checkout form, and PayPal shares a phone only when the store's PayPal account asks buyers for one; PayPal's completion also never said
 * whether the terms box was ticked, so every PayPal order read "Agreed to terms: No". Matt's choice:
 *
 * - the store's terms box sits above the express buttons, and a phone box beside it where PayPal is among them ( print_express(); Apple
 *   Pay and Google Pay ask for the phone in their own sheet ); the buttons wait for them ( ec-store.js wpeasycart_express_ready() );
 * - every way to pay sends the box's real state ( ec_terms_agree ), so the order records what the shopper did;
 * - the store refuses what those pages send without it: the one-page Place order check and the bank transfer and free completions
 *   ( order_errors() ), PayPal's capture, Square's charge and Stripe's wallet before its payment ( errors() ), each only when the page
 *   says it sent the checks ( wpec_needs ), so a store's copy of an older template keeps working as it did.
 *
 * @package wp-easycart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_checkout_needs' ) ) :

	/**
	 * The phone and the terms box every order needs.
	 */
	class wp_easycart_checkout_needs {

		/**
		 * The boxes printed on this page so far ( their ids ).
		 *
		 * @var int
		 */
		private static $printed = 0;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wpeasycart_checkout_order_errors', array( __CLASS__, 'order_errors' ), 20, 2 );
			add_filter( 'wpeasycart_cart_errors', array( __CLASS__, 'error_notes' ) );
			add_filter( 'wpeasycart_valid_cart_errors', array( __CLASS__, 'valid_errors' ) );
		}

		/**
		 * Whether every order needs a phone.
		 *
		 * @return bool
		 */
		public static function phone_required() {
			/**
			 * Whether every order needs a phone ( Settings › Checkout: a phone asked for and required ).
			 *
			 * @since 6.0.6
			 * @param bool $required
			 */
			return (bool) apply_filters( 'wp_easycart_checkout_phone_required', ( get_option( 'ec_option_collect_user_phone' ) && get_option( 'ec_option_user_phone_required' ) ) );
		}

		/**
		 * Whether every order needs the terms box ticked.
		 *
		 * @return bool
		 */
		public static function terms_required() {
			/**
			 * Whether every order needs the terms box ticked ( Settings › Checkout › Require customers to agree to the terms ).
			 *
			 * @since 6.0.6
			 * @param bool $required
			 */
			return (bool) apply_filters( 'wp_easycart_checkout_terms_required', (bool) get_option( 'ec_option_require_terms_agreement' ) );
		}

		/**
		 * The checkout session's phone ( billing, else shipping ), '' for none.
		 *
		 * @return string
		 */
		public static function session_phone() {
			if ( ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) || ! isset( $GLOBALS['ec_cart_data']->cart_data ) ) {
				return '';
			}
			$cd = $GLOBALS['ec_cart_data']->cart_data;
			foreach ( array( 'billing_phone', 'shipping_phone' ) as $key ) {
				if ( isset( $cd->{ $key } ) && '' !== trim( (string) $cd->{ $key } ) ) {
					return trim( (string) $cd->{ $key } );
				}
			}
			return '';
		}

		/**
		 * The phone to start the express phone box with: the session's, else the signed-in customer's.
		 *
		 * @return string
		 */
		public static function known_phone() {
			$phone = self::session_phone();
			if ( '' === $phone && isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) ) {
				foreach ( array( 'shipping', 'billing' ) as $side ) {
					if ( isset( $GLOBALS['ec_user']->{ $side } ) && is_object( $GLOBALS['ec_user']->{ $side } ) && isset( $GLOBALS['ec_user']->{ $side }->phone ) && '' !== trim( (string) $GLOBALS['ec_user']->{ $side }->phone ) ) {
						return trim( (string) $GLOBALS['ec_user']->{ $side }->phone );
					}
				}
			}
			return $phone;
		}

		/**
		 * What the request says about the terms box: true ticked, false not, null not sent ( a page from before 6.0.6 ).
		 *
		 * @return bool|null
		 */
		public static function terms_sent() {
			if ( ! isset( $_POST['ec_terms_agree'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read inside handlers that checked their own nonce.
				return null;
			}
			return '1' === sanitize_text_field( wp_unslash( $_POST['ec_terms_agree'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		/**
		 * Whether the request comes from a page that sends these checks ( the express buttons' scripts and the one-page check since 6.0.6 ).
		 *
		 * @return bool
		 */
		public static function checks_sent() {
			return ! empty( $_POST['wpec_needs'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read inside handlers that checked their own nonce.
		}

		/**
		 * What the order still lacks: phone_required ( no phone in the checkout session ), terms_required ( the box not ticked ).
		 *
		 * @param bool $phone        Ask for the phone.
		 * @param bool $terms        Ask for the terms box.
		 * @param bool $terms_strict A request that does not say counts as not ticked ( a page that sent its checks ); else only a box
		 *                           sent unticked counts.
		 * @return string[] Codes, empty when nothing is missing.
		 */
		public static function errors( $phone = true, $terms = true, $terms_strict = false ) {
			$errors = array();
			if ( $phone && self::phone_required() && '' === self::session_phone() ) {
				$errors[] = 'phone_required';
			}
			if ( $terms && self::terms_required() ) {
				$sent = self::terms_sent();
				if ( false === $sent || ( null === $sent && $terms_strict ) ) {
					$errors[] = 'terms_required';
				}
			}
			return $errors;
		}

		/**
		 * The phone typed above PayPal's express button, kept as the order's phone ( PayPal's own, when it sends one, replaces it at the
		 * capture ). Nothing changes without one.
		 */
		public static function take_express_phone() {
			if ( empty( $_POST['wpec_express_phone'] ) || ! isset( $GLOBALS['ec_cart_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- PayPal's completion checked its nonce.
				return;
			}
			$phone = substr( sanitize_text_field( wp_unslash( $_POST['wpec_express_phone'] ) ), 0, 32 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' === $phone ) {
				return;
			}
			$GLOBALS['ec_cart_data']->cart_data->billing_phone  = $phone;
			$GLOBALS['ec_cart_data']->cart_data->shipping_phone = $phone;
			$GLOBALS['ec_cart_data']->save_session_to_db();
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::cart_changed();
			}
		}

		/**
		 * The one-page checkout's order check, the bank transfer and free completions and Amazon Pay ( order_errors() ): a required phone,
		 * and a terms box the page sent unticked.
		 *
		 * @param string[]    $errors   Codes so far.
		 * @param ec_cartpage $cartpage The checkout.
		 * @return string[]
		 */
		public static function order_errors( $errors, $cartpage = null ) {
			$errors = (array) $errors;
			if ( in_array( 'session_expired', $errors, true ) ) {
				return $errors; /* nothing is in the session to check */
			}
			return array_merge( $errors, self::errors( true, true, false ) );
		}

		/**
		 * Their notices, in the store's own words.
		 *
		 * @param array $notes code => text.
		 * @return array
		 */
		public static function error_notes( $notes ) {
			$notes = (array) $notes;
			if ( function_exists( 'wp_easycart_language' ) ) {
				$notes['phone_required'] = trim( wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) . ' ' . wp_easycart_language()->get_text( 'cart_billing_information', 'cart_billing_information_phone' ) );
				$notes['terms_required'] = wp_easycart_language()->get_text( 'cart_form_notices', 'cart_notice_payment_accept_terms' );
			}
			return $notes;
		}

		/**
		 * The cart page shows their notices.
		 *
		 * @param string[] $codes Codes the cart page shows.
		 * @return string[]
		 */
		public static function valid_errors( $codes ) {
			return array_merge( (array) $codes, array( 'phone_required', 'terms_required' ) );
		}

		/**
		 * The boxes the express buttons need, above them: the store's terms box while it requires one, and a phone box while it requires a
		 * phone and PayPal is among the buttons ( Apple Pay and Google Pay ask for the phone in their own sheet ). Printed hidden; ec-store.js
		 * shows it once a button there shows ( wpeasycart_express_needs_show() ), so a browser without a wallet and a store without PayPal
		 * see no box over nothing.
		 *
		 * @param bool   $paypal PayPal's express button is in this area.
		 * @param string $place  checkout ( the one-page checkout's Express checkout ) | cart ( the cart page ).
		 */
		public static function print_express( $paypal = false, $place = 'checkout' ) {
			$terms = self::terms_required();
			$phone = $paypal && self::phone_required();
			if ( ! $terms && ! $phone ) {
				return;
			}
			++self::$printed;
			$id   = 'ec_express_needs_' . self::$printed;
			$lang = wp_easycart_language();
			echo '<div class="wpec-express-needs" id="' . esc_attr( $id ) . '" data-wpec-express-place="' . esc_attr( $place ) . '" hidden>';
			if ( $phone ) {
				$label = $lang->get_text( 'cart_billing_information', 'cart_billing_information_phone' );
				echo '<div class="ec_cart_input_row wpec-express-needs-phone">';
				echo '<label for="' . esc_attr( $id ) . '_phone">' . esc_html( $label ) . '*</label>';
				echo '<input type="tel" class="wpec-express-phone" id="' . esc_attr( $id ) . '_phone" name="wpec_express_phone" autocomplete="tel" value="' . esc_attr( self::known_phone() ) . '" aria-describedby="' . esc_attr( $id ) . '_phone_error" />';
				echo '</div>';
				echo '<div class="ec_cart_error_row wpec-express-phone-error" id="' . esc_attr( $id ) . '_phone_error">' . esc_html( trim( $lang->get_text( 'cart_form_notices', 'cart_notice_please_enter_your' ) . ' ' . $label ) ) . '</div>';
			}
			if ( $terms ) {
				echo '<div class="ec_cart_input_row ec_agreement_section wpec-express-needs-terms">';
				echo '<label class="ec_cart_check_label ec_agree_box" for="' . esc_attr( $id ) . '_terms"><input type="checkbox" class="wpec-express-terms" id="' . esc_attr( $id ) . '_terms" value="1" aria-describedby="' . esc_attr( $id ) . '_terms_error" /> <span class="ec_cart_check_text">' . wp_kses_post( $lang->get_text( 'cart_payment_information', 'cart_payment_review_agree' ) ) . '</span></label>';
				echo '</div>';
				echo '<div class="ec_cart_error_row wpec-express-terms-error" id="' . esc_attr( $id ) . '_terms_error">' . wp_kses_post( $lang->get_text( 'cart_form_notices', 'cart_notice_payment_accept_terms' ) ) . '</div>';
			}
			echo '</div>';
		}
	}

	wp_easycart_checkout_needs::init();

endif;
