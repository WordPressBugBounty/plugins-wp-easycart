<?php
/**
 * WP EasyCart — shipping left out of the totals until the shopper chooses a rate ( 6.0.7 ).
 *
 * Settings › Shipping › "Hide rates until an address is entered" ( ec_option_hide_shipping_rate_page1 ) hid only the cart page's
 * Shipping line, and its total still held the hidden charge; the classic checkout's details step showed the first flat rate ( a
 * customer's $20 minimum ) before the shopper had given an address. While it is on, the totals shown in two places leave shipping
 * out ( its handling, its tax and VAT, the fees and the gift card share worked out on it ):
 *
 * - cart: the cart page ( the table or the modern cart ), always: its Shipping line stays hidden, as the setting has always said.
 * - checkout_info: the classic checkout's details step, until the shopper has chosen a rate ( the session's shipping_method ). Its
 *   Shipping line says "Calculated at next step" ( cart_totals cart_totals_shipping_next_step ).
 *
 * Only what is shown: the totals checkout charges ( ec_cartpage's order_totals, ec_get_order_totals() ) never change. The figures
 * come from ec_get_order_totals( $cart, array( 'without_shipping' => true ) ) on a cart of its own. The cart's AJAX answers carry
 * them ( ec_get_cart_data()'s order_totals.shipping_wait ), and ec-store.js uses them where the page drew its totals that way
 * ( the marker marker() prints ). The one-page checkout keeps its totals.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_shipping_wait' ) ) :

	/**
	 * Shipping left out of the totals shown before a rate is chosen.
	 */
	class wp_easycart_shipping_wait {

		/** The places whose totals can leave shipping out. */
		const PLACES = array( 'cart', 'checkout_info' );

		/**
		 * Whether the store leaves shipping out before a rate is chosen.
		 *
		 * @return bool
		 */
		public static function enabled() {
			$on = ( get_option( 'ec_option_use_shipping' ) && get_option( 'ec_option_hide_shipping_rate_page1' ) );
			/**
			 * Whether the cart page and the classic checkout's details step leave shipping out of their totals.
			 *
			 * @since 6.0.7
			 * @param bool $on The setting.
			 */
			return (bool) apply_filters( 'wp_easycart_shipping_wait_enabled', $on );
		}

		/**
		 * Whether the shopper has chosen a rate ( the classic shipping step, the one-page list, a wallet sheet ).
		 *
		 * @return bool
		 */
		public static function chosen() {
			$cart_data = isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) ? $GLOBALS['ec_cart_data']->cart_data : null;
			return ( is_object( $cart_data ) && isset( $cart_data->shipping_method ) && '' !== trim( (string) $cart_data->shipping_method ) );
		}

		/**
		 * The place a template's totals are drawn for, when the store leaves shipping out there ( '' none ). Drawn with the
		 * marker, so the cart's AJAX answers keep the totals that way.
		 *
		 * @param string $place cart | checkout_info.
		 * @return string
		 */
		public static function place( $place ) {
			return ( in_array( $place, self::PLACES, true ) && self::enabled() ) ? $place : '';
		}

		/**
		 * Whether the totals shown at a place leave shipping out now: the order ships, its shipping costs something, and at the
		 * details step the shopper has not chosen a rate yet.
		 *
		 * @param ec_cartpage $cartpage The cart, with its totals worked out.
		 * @param string      $place    cart | checkout_info.
		 * @return bool
		 */
		public static function waits( $cartpage, $place ) {
			$waits = ( '' !== self::place( $place )
				&& is_object( $cartpage ) && isset( $cartpage->cart->shippable_total_items ) && $cartpage->cart->shippable_total_items > 0
				&& isset( $cartpage->order_totals->shipping_total ) && (float) $cartpage->order_totals->shipping_total > 0
				&& ( 'cart' === $place || ! self::chosen() ) );
			/**
			 * Whether the totals shown at a place leave shipping out.
			 *
			 * @since 6.0.7
			 * @param bool        $waits    The rule.
			 * @param string      $place    cart | checkout_info.
			 * @param ec_cartpage $cartpage The cart.
			 */
			return (bool) apply_filters( 'wp_easycart_shipping_waits', $waits, $place, $cartpage );
		}

		/**
		 * The totals without shipping, for show only ( never charged ): worked out as checkout works them out, on a cart of their
		 * own, so the page's cart lines keep their own figures. The two globals the calculation sets are put back.
		 *
		 * @return ec_order_totals|null
		 */
		public static function totals() {
			if ( ! function_exists( 'ec_get_order_totals' ) || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) ) {
				return null;
			}
			$kept = array();
			foreach ( array( 'wpeasycart_offer_result', 'wpeasycart_current_coupon_discount' ) as $global ) {
				$kept[ $global ] = array_key_exists( $global, $GLOBALS ) ? array( $GLOBALS[ $global ] ) : null;
			}
			/* 6.0.7: shown only. A tax service is not asked again for the same cart without shipping, and the quote the order records
			   stays the one with shipping ( wp_easycart_tax_providers::display_only() ). */
			$was = ( class_exists( 'wp_easycart_tax_providers' ) && method_exists( 'wp_easycart_tax_providers', 'display_only' ) ) ? wp_easycart_tax_providers::display_only( true ) : null;
			try {
				$totals = ec_get_order_totals( new ec_cart( $GLOBALS['ec_cart_data']->ec_cart_id ), array( 'without_shipping' => true ) );
			} finally {
				if ( null !== $was ) {
					wp_easycart_tax_providers::display_only( $was );
				}
			}
			foreach ( $kept as $global => $value ) {
				if ( null === $value ) {
					unset( $GLOBALS[ $global ] );
				} else {
					$GLOBALS[ $global ] = $value[0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- puts back the two globals the calculation set.
				}
			}
			return is_object( $totals ) ? $totals : null;
		}

		/**
		 * The words in the Shipping line while it waits.
		 *
		 * @return string
		 */
		public static function text() {
			$text = wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_shipping_next_step' );
			$text = ( is_string( $text ) && '' !== trim( $text ) ) ? $text : 'Calculated at next step';
			/**
			 * The words in the Shipping line before a rate is chosen.
			 *
			 * @since 6.0.7
			 * @param string $text Words.
			 */
			return (string) apply_filters( 'wp_easycart_shipping_wait_text', $text );
		}

		/**
		 * The marker printed after the totals of a place that leaves shipping out ( ec-store.js wpeasycart_shipping_wait_totals() ).
		 *
		 * @param string $place cart | checkout_info.
		 * @return string HTML.
		 */
		public static function marker( $place ) {
			$place = self::place( $place );
			return ( '' === $place ) ? '' : '<span class="ec_cart_shipping_wait" data-wpec-shipping-wait="' . esc_attr( $place ) . '" hidden></span>';
		}

		/**
		 * What the cart's AJAX answers carry for the totals shown without shipping ( order_totals.shipping_wait ), or null when
		 * shipping is not left out anywhere now ( off, nothing ships, free ). chosen: the details step shows the rate again.
		 *
		 * @param ec_cartpage $cartpage The cart.
		 * @return array|null
		 */
		public static function answer( $cartpage ) {
			if ( ! self::waits( $cartpage, 'cart' ) && ! self::waits( $cartpage, 'checkout_info' ) ) {
				return null;
			}
			$totals = self::totals();
			if ( ! $totals ) {
				return null;
			}
			$tax      = $totals->tax;
			$currency = $GLOBALS['currency'];
			$answer   = array(
				'chosen'             => self::chosen() ? '1' : '0',
				'tax_total'          => $currency->get_currency_display( $totals->tax_total ),
				'has_tax'            => ( $totals->tax_total > 0 ) ? 1 : 0,
				'shipping_total'     => esc_html( self::text() ),
				'duty_total'         => $currency->get_currency_display( $totals->duty_total ),
				'has_duty'           => ( $totals->duty_total > 0 ) ? 1 : 0,
				'vat_total'          => $currency->get_currency_display( $totals->vat_total ),
				'has_vat'            => ( $totals->vat_total > 0 ) ? 1 : 0,
				'vat_rate_formatted' => $cartpage->get_vat_rate_formatted( isset( $tax->vat_rate ) ? $tax->vat_rate : false ),
				'gst_total'          => $currency->get_currency_display( $totals->gst_total ),
				'has_gst'            => ( $totals->gst_total > 0 ) ? 1 : 0,
				'hst_total'          => $currency->get_currency_display( $totals->hst_total ),
				'has_hst'            => ( $totals->hst_total > 0 ) ? 1 : 0,
				'pst_total'          => $currency->get_currency_display( $totals->pst_total ),
				'has_pst'            => ( $totals->pst_total > 0 ) ? 1 : 0,
				'tip_total'          => $currency->get_currency_display( $totals->tip_total ),
				'discount_total'     => $currency->get_currency_display( ( -1 ) * $totals->discount_total ),
				'has_discount'       => ( 0 != $totals->discount_total ) ? 1 : 0, // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- a number kept as text.
				'grand_total'        => $currency->get_currency_display( $totals->get_converted_grand_total(), false ),
				'grand_total_amt'    => round( $totals->get_converted_grand_total(), 2 ),
				'fees'               => array(),
			);
			if ( isset( $tax->fees ) && is_array( $tax->fees ) ) {
				foreach ( $tax->fees as $fee ) {
					$answer['fees'][] = (object) array(
						'fee_id'    => esc_attr( $fee->fee_id ),
						'fee_label' => esc_attr( $fee->label ),
						'fee_total' => esc_attr( $currency->get_currency_display( $fee->amount, false ) ),
					);
				}
			}
			return $answer;
		}
	}

endif;

if ( ! class_exists( 'wp_easycart_shipping_left_out' ) ) :

	/**
	 * The shipping of totals worked out without it ( ec_get_order_totals() 'without_shipping' ): nothing, and no rates asked for.
	 */
	class wp_easycart_shipping_left_out {

		/**
		 * The price: none.
		 *
		 * @return int
		 */
		public function get_shipping_price() {
			return 0;
		}
	}

endif;
