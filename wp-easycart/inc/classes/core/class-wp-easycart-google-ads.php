<?php
/**
 * WP EasyCart — Google Ads purchases through the Google tag ( 6.0.7, D9 of the remaining settings plan, as recommended:
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * A store with its Google Ads tag ID ( AW-… ) and the conversion label of its Purchase conversion action counts each order as a
 * conversion through the Google tag ec-store.js already loads for it: gtag( 'event', 'conversion' ) with the order total in the base
 * currency and the order number as the transaction ID ( Google counts an order once however often the page is seen ). The tag waits
 * for consent as Google Analytics does ( ec-store.js: nothing reaches Google before a yes; with Google Consent Mode, Google's own
 * signals ). A store that still saves the older conversion tag's ID keeps that tag ( conversion.js, ec_cart_success.php ) and gets
 * no second conversion; Settings › Analytics & ads moves it to the Google tag. Remarketing only sends no conversion.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_google_ads_conversion' ) ) {
	/**
	 * Where a purchase goes: the conversion's send_to ( "AW-123/label" ), or '' when none should be sent.
	 *
	 * @since 6.0.7
	 * @return string
	 */
	function wp_easycart_google_ads_conversion() {
		$tag   = trim( (string) get_option( 'ec_option_google_adwords_tag_id', '' ) );
		$label = trim( (string) get_option( 'ec_option_google_adwords_label', '' ) );
		if ( '' === $tag || '' === $label || 0 !== stripos( $tag, 'AW-' ) || 'true' === (string) get_option( 'ec_option_google_adwords_remarketing_only', 'false' ) ) {
			return '';
		}
		/* The older conversion tag counts the purchase while its ID is saved ( the consent filter left out: that is a per-shopper answer, not the setting ). */
		$filter = array( 'wp_easycart_consent', 'legacy_conversion_id' );
		$had    = has_filter( 'option_ec_option_google_adwords_conversion_id', $filter );
		if ( false !== $had ) {
			remove_filter( 'option_ec_option_google_adwords_conversion_id', $filter, $had );
		}
		$older = trim( (string) get_option( 'ec_option_google_adwords_conversion_id', '' ) );
		if ( false !== $had ) {
			add_filter( 'option_ec_option_google_adwords_conversion_id', $filter, $had );
		}
		if ( '' !== $older ) {
			return '';
		}
		/**
		 * The Google Ads conversion a purchase is sent to.
		 *
		 * @since 6.0.7
		 * @param string $send_to "AW-…/label", or '' for none.
		 */
		return (string) apply_filters( 'wp_easycart_google_ads_conversion', strtoupper( $tag ) . '/' . $label );
	}
}

if ( ! function_exists( 'wp_easycart_google_ads_purchase' ) ) {
	/**
	 * The order confirmation page's conversion ( once a page; ec_cart_success.php calls it, and the cart page after a store's own copy ).
	 *
	 * @since 6.0.7
	 * @param object $order The order ( ec_orderdisplay ).
	 */
	function wp_easycart_google_ads_purchase( $order ) {
		static $printed = array();
		if ( ! is_object( $order ) || empty( $order->order_id ) || isset( $printed[ (int) $order->order_id ] ) ) {
			return;
		}
		$send_to = wp_easycart_google_ads_conversion();
		if ( '' === $send_to ) {
			return;
		}
		$printed[ (int) $order->order_id ] = true;
		$data                              = array(
			'send_to'        => $send_to,
			'value'          => (float) number_format( (float) $order->grand_total, 2, '.', '' ),
			'currency'       => function_exists( 'wp_easycart_base_currency_code' ) ? wp_easycart_base_currency_code() : 'USD',
			'transaction_id' => (string) (int) $order->order_id,
		);
		/* After the page loads: ec-store.js defines gtag() and can print after this. No less-than sign or double ampersand ( block themes texturize the page ). */
		echo '<script>( function() { var go = function() { if ( \'function\' === typeof window.gtag ) { window.gtag( \'event\', \'conversion\', ' . wp_json_encode( $data ) . ' ); } }; if ( \'loading\' === document.readyState ) { document.addEventListener( \'DOMContentLoaded\', go ); } else { go(); } } )();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON of plain values.
	}
}
