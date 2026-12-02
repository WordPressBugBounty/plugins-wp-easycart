<?php
if( get_option( 'ec_option_amazon_bucket' ) != "" && version_compare( phpversion( ), "5.3" ) >= 0 ){
	require EC_PLUGIN_DIRECTORY . '/inc/aws/aws-autoloader.php';
}

include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/wpeasycart_session.php' );

 
// Verified post ownership layer for ec_store posts. Loaded unconditionally and
// instantiated immediately so the before_delete_post safety hook is always armed.
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-post-sync.php' );
wp_easycart_post_sync();

add_action( 'wp', 'wp_easycart_maybe_convert_language' );
function wp_easycart_maybe_convert_language() {
	if ( isset( $_POST['ec_language_conversion'] ) ) {
		$wpeasycart_language = htmlspecialchars( sanitize_text_field( $_POST['ec_language_conversion'] ), ENT_QUOTES );
		setcookie( 'ec_translate_to', '', time( ) - 300, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' ); 
		setcookie( 'ec_translate_to', $wpeasycart_language, time( ) + ( 3600 * 24 * 30 ), defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
		wp_easycart_language()->update_selected_language( $wpeasycart_language );
		$GLOBALS['ec_cart_data']->cart_data->translate_to = $wpeasycart_language;
		$GLOBALS['ec_cart_data']->save_session_to_db( );
		header( 'Location: ' . sanitize_text_field( $_SERVER['REQUEST_URI'] ) );
		die();

	} else if ( isset( $_GET['eclang'] ) ) {
		$wpeasycart_language = htmlspecialchars( sanitize_text_field( $_GET['eclang'] ), ENT_QUOTES );
		setcookie( 'ec_translate_to', '', time( ) - 300, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' ); 
		setcookie( 'ec_translate_to', $wpeasycart_language, time() + ( 3600 * 24 * 30 ), defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
		wp_easycart_language()->update_selected_language( $wpeasycart_language );
		$GLOBALS['ec_cart_data']->cart_data->translate_to = $wpeasycart_language;
		$GLOBALS['ec_cart_data']->save_session_to_db( );
		header( 'Location: ' . strtok( sanitize_text_field( $_SERVER['REQUEST_URI'] ), '?' ) );
		die();
	}
}

add_action( 'wp', 'wp_easycart_maybe_change_currency' );
function wp_easycart_maybe_change_currency() {
	if ( isset( $_POST['ec_currency_conversion'] ) ) {
		setcookie( "ec_convert_to", "", time( ) - 300, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' ); 
		setcookie( 'ec_convert_to', htmlspecialchars( sanitize_text_field( $_POST['ec_currency_conversion'] ), ENT_QUOTES ), time( ) + ( 3600 * 24 * 30 ), defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
		header( 'Location: ' . sanitize_text_field( $_SERVER['REQUEST_URI'] ) );
		die;

	} else if( isset( $_GET['eccurrency'] ) ) {
		setcookie( 'ec_convert_to', '', time( ) - 300, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' ); 
		setcookie( 'ec_convert_to', htmlspecialchars( sanitize_text_field( $_GET['eccurrency'] ), ENT_QUOTES ), time( ) + ( 3600 * 24 * 30 ), defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
		header( 'Location: ' . preg_replace( "/eccurrency\=[a-zA-Z]+/m", "", sanitize_text_field( $_SERVER['REQUEST_URI'] ) ) );
		die;

	}
}

include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_api_routes.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-cart-link.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-add-to-cart-links.php' ); /* 6.0.5: ?ec_add_to_cart= and ?ec_action=addtocart links: a quantity, and nothing added for bots or prefetches */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-text-input-rules.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-customer-uploads.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-inquiry-guard.php' ); /* 6.0.0: product inquiry form abuse protection */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-email-design.php' ); /* 6.0.0: shared email design used by every email template */

add_action( 'plugins_loaded', 'wp_easycart_maybe_load_elementor' );
function wp_easycart_maybe_load_elementor( ){
	include( EC_PLUGIN_DIRECTORY . '/admin/elementor/class-wp-easycart-elementor.php' );
}

// LIVE GATEWAY CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_gateway.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_square.php' );

/* 6.0.6: ec_3ds.php and ec_cardinal.php ( NMI's Cardinal Centinel 3-D Secure, retired ) are no longer loaded: nothing here uses them. */

/* 6.0.6: direct Affirm is retired ( wp_easycart_direct_affirm_retired() ), but the orders it took still refund through it while its keys are saved. */
if ( '' !== (string) get_option( 'ec_option_affirm_private_key' ) ) {
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_affirm.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_affirm.php' );
	}
}

if( get_option( 'ec_option_amazonpay_enable' ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_amazonpay.php' ) ){ 
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_amazonpay.php' );
	}
}

if( get_option( 'ec_option_payment_process_method' ) == 'authorize' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_authorize.php' ) ){ 
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_authorize.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'beanstream' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_beanstream.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_beanstream.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'braintree' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_braintree.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_braintree.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'cardpointe' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_cardpointe.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_cardpointe.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'chronopay' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_chronopay.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_chronopay.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'eway' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_eway.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_eway.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'firstdata' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_firstdata.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_firstdata.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'goemerchant' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_goemerchant.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_goemerchant.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'intuit' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/oAuthSimple.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/oAuthSimple.php' );
	}
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_intuit.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_intuit.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'migs' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_migs.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_migs.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'moneris_ca' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_moneris_ca.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_moneris_ca.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'moneris_us' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_moneris_us.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_moneris_us.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'nmi' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_nmi.php' ) ){
	   include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_nmi.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'payline' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payline.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payline.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'paymentexpress' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paymentexpress.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paymentexpress.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'paypal_payments_pro' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_payments_pro.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_payments_pro.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'paypal_pro' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_pro.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_pro.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'paypoint' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypoint.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypoint.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'paytrace' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paytrace.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paytrace.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'realex' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_realex.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_realex.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'sagepay' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepay.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepay.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'sagepayus' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepayus.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepayus.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'securenet' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_securenet.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_securenet.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'securepay' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_securepay.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_securepay.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'stripe' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_stripe.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_stripe.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'stripe_connect' ){
	include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_stripe_connect.php' );
}else if( get_option( 'ec_option_payment_process_method' ) == 'virtualmerchant' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_virtualmerchant.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_virtualmerchant.php' );
	}
}else if( get_option( 'ec_option_payment_process_method' ) == 'custom' && file_exists( EC_PLUGIN_DATA_DIRECTORY . '/ec_customgateway.php' ) ){
	include( EC_PLUGIN_DATA_DIRECTORY . '/ec_customgateway.php' );
}

// THIRD PARTY GATEWAYS
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_third_party.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/class-wp-easycart-stripe-connect-relay.php' ); /* 6.0.4: Connect Stripe through WP EasyCart Connect's /stripe-v2/ ( the account's keys come back as a one-time claim, never in an address ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/class-wp-easycart-square-relay.php' ); /* 6.0.4: every call to WP EasyCart Connect's Square relay ( /square-v3/: tokens never in an address ) and its Connect Square links */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/class-wp-easycart-square-apple-pay.php' ); /* 6.0.5: Apple Pay on a live Square store: Square's domain file served or written, checked and the domain registered */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-docs-index.php' ); /* 6.0.5: the help articles the admin search looks through ( bundled, refreshed weekly ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-trial-again.php' ); /* 6.0.9: Connect's answer to whether a store that tried Pro long ago may try it again */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-trial-offer.php' ); /* 6.0.9: a Pro trial's first-year offer, Connect's answer kept and shown */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/class-wp-easycart-paypal-connect.php' ); /* 6.0.2: every call to WP EasyCart Connect's PayPal relay ( /paypal-v3/ ) and its Connect PayPal links, whatever the gateway in use */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/class-wp-easycart-paypal-ipn.php' ); /* 6.0.6: PayPal Standard's IPN, confirmed with PayPal, marks its order paid */

if( get_option( 'ec_option_payment_third_party' ) == '2checkout_thirdparty' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_2checkout_thirdparty.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_2checkout_thirdparty.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'cashfree' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_cashfree.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_cashfree.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'dwolla_thirdparty' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_dwolla_thirdparty.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_dwolla_thirdparty.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'payfast_thirdparty' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payfast_thirdparty.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payfast_thirdparty.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'payfort' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payfort.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_payfort.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'paymentexpress_thirdparty' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paymentexpress_thirdparty.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paymentexpress_thirdparty.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'paypal' ){
	include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_paypal.php' );
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_ipnlistener.php' ) ){
	   include_once( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_ipnlistener.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'sagepay_paynow_za' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepay_paynow_za.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_sagepay_paynow_za.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'paypal_advanced' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_advanced.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_paypal_advanced.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'nets' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_nets.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_nets.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'realex_thirdparty' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_realex_thirdparty.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_realex_thirdparty.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'redsys' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/Tpv.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/Tpv.php' );
	}
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_redsys.php' ) ){
	   include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_redsys.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'skrill' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_skrill.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/gateway/ec_skrill.php' );
	}
}else if( get_option( 'ec_option_payment_third_party' ) == 'custom_thirdparty' && file_exists( EC_PLUGIN_DATA_DIRECTORY . '/ec_custom_thirdparty.php' ) ){
	include( EC_PLUGIN_DATA_DIRECTORY . '/ec_custom_thirdparty.php' );
}else{
	include( EC_PLUGIN_DIRECTORY . '/inc/classes/gateway/ec_paypal.php' );
}

// INCLUDE SHIPPER CLASSES
$use_auspost = false; $use_dhl = false; $use_fedex = false; $use_ups = false; $use_usps = false; $use_canadapost = false;
if( get_option( 'ec_option_is_installed' ) ){
	global $wpdb;
	$rates = wp_cache_get( 'wpeasycart-config-get-rates', 'wpeasycart-shipping' );
	if( !$rates ){
		$rates = $wpdb->get_results( "SELECT shippingrate_id, is_ups_based, is_usps_based, is_fedex_based, is_auspost_based, is_dhl_based, is_canadapost_based FROM ec_shippingrate" );
		wp_cache_set( 'wpeasycart-config-get-rates', $rates, 'wpeasycart-shipping' );
	}
	$shipping_method = wp_cache_get( 'wpeasycart-config-get-shipping-method', 'wpeasycart-settings' );
	if( !$shipping_method ){
		$shipping_method = $wpdb->get_var( "SELECT shipping_method FROM ec_setting WHERE setting_id = 1" );
		wp_cache_set( 'wpeasycart-config-get-shipping-method', $shipping_method, 'wpeasycart-settings' );
	}
}else{
	$rates = array( );
	$shipping_method = "";
}

foreach( $rates as $rate ){
	if( $rate->is_auspost_based )
		$use_auspost = true;
	else if( $rate->is_dhl_based )
		$use_dhl = true;
	else if( $rate->is_fedex_based )
		$use_fedex = true;
	else if( $rate->is_ups_based )
		$use_ups = true;
	else if( $rate->is_usps_based )
		$use_usps = true;
	else if( $rate->is_canadapost_based )
		$use_canadapost = true;
}

if( ( $shipping_method == 'live' && $use_auspost ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_auspost.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_auspost.php' );
	}
}
if( ( $shipping_method == 'live' && $use_dhl ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_dhl.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_dhl.php' );
	}
}
if( ( $shipping_method == 'live' && $use_fedex ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_fedex.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_fedex.php' );
	}
}
if( $shipping_method == 'fraktjakt' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_fraktjakt.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_fraktjakt.php' );
	}
}
if( $shipping_method == 'live' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_live_shipping.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_live_shipping.php' );
	}
}
if( $shipping_method == 'live' ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_shipper.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_shipper.php' );
	}
}
if( ( $shipping_method == 'live' && $use_ups ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_ups.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_ups.php' );
	}
}
if( ( $shipping_method == 'live' && $use_usps ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_usps.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_usps.php' );
	}
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_usps_v3.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_usps_v3.php' );
	}
}
if( ( $shipping_method == 'live' && $use_canadapost ) || is_admin( ) ){
	if( file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_canadapost.php' ) ){
		include( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_canadapost.php' );
	}
}

// INCLUDE CORE CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_address.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_address_form.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_advanced_optionsets.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_categories.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_category.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_categorylist.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_countries.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_coupons.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_credit_card.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_customer_reviews.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_currency.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_googleanalytics.php' ); 
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_db.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_db_admin.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-cache.php' ); /* 6.0.4: storefront changes forget only the cached keys they change ( no whole-site cache flush ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-collation.php' ); /* 6.0.7: one collation for WP EasyCart's tables ( FREE #697 ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_db_manager.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_discount.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_language.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_license.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_manufacturer.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_manufacturers.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_menu.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_menuitem.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_stock.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_notifications.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_optionimage.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_optionitem.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_options.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_optionset.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_order.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_order_totals.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-documents.php' ); /* 6.0.1: order documents ( profiles for the receipt, shipped email and packing slip ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-payments.php' ); /* 6.0.2: what each order has been paid, and its balance */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-ledger.php' ); /* 6.0.2: payments, refunds and order facts for Reports */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-refunds.php' ); /* 6.0.2: each payment of an order and how it is refunded */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-refund-email.php' ); /* 6.0.8: one refund, as its email tells it */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-return-instructions.php' ); /* 6.0.8: how to send items back ( a Pro document ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-discounts.php' ); /* 6.0.4: the codes and promotions an order used ( classic coupons and Offers ), for exports */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-activity.php' ); /* 6.0.2: daily store activity counts for Reports ( views, adds, visits, checkout steps, searches ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-reports.php' ); /* 6.0.2: the Reports engine ( tabs, kept days, the summary email on WP-Cron ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-pay.php' ); /* 6.0.2: pay an existing order from its link ( ec_page=invoice ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-third-party-payment.php' ); /* 6.0.6: what a third party's notification or return marks paid ( once, for the order's amount ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-stripe-mode.php' ); /* 6.0.4: Stripe live / test keys for each request ( test-mode customers ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-stripe-unavailable.php' ); /* 6.0.5: the card form's place when Stripe cannot start a payment ( no developer alert ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-paypal-webhooks.php' ); /* 6.0.2: PayPal notifications ( registration, status, the Payments drawer's Notifications group ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-gateway.php' ); /* 6.0.2: subscriptions need Stripe; what to tell the merchant and the shopper when they can't be sold */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-prices.php' ); /* 6.0.3: the Stripe price a subscription bills, checked before every use; one way to change a subscription's product */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-reminders.php' ); /* 6.0.3: reminders before a yearly renewal and before a free trial ends */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-changes.php' ); /* 6.0.3: plan changes now or at renewal, previewed, paid first, cancellable */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-cards.php' ); /* 6.0.5: the card each Stripe subscription bills, shown on its page; a card change moves only the subscriptions chosen */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-payment-methods.php' ); /* 6.0.6: My Account's Payment methods page ( Stripe subscriptions ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-options.php' ); /* 6.0.3: the options a subscription is bought with belong to that product, and the required ones are there */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-email-lookups.php' ); /* 6.0.5: how often the storefront may say whether an email has an account ( limits and the human check ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-signup.php' ); /* 6.0.5: the subscription page asks for the email first; a new subscriber may choose a password after paying */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-checkout-signup.php' ); /* 6.0.5: the checkout asks for the email first when the order needs an account; the account can be made at purchase */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-checkout-policies.php' ); /* 6.0.7: the terms, privacy and returns pages, linked at the foot of checkout */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-renewal-consent.php' ); /* 6.0.7: a separate yes to a subscription's renewals, kept with the order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-checkout-needs.php' ); /* 6.0.6: the phone and terms box every order needs, the express buttons too */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-pickup.php' ); /* 6.0.7: the preorder pickup day and hour and the restaurant time, checked before every order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-locations.php' ); /* 6.0.8: the pickup locations a cart can use, open or closed, checked before every order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-pickup.php' ); /* 6.0.8: where and when an order is collected, for every place that shows an order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-kitchen.php' ); /* 6.0.8: a pickup order in the kitchen ( accepted, ready ), for the order board */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-staff-locations.php' ); /* 6.0.8: the store locations each person works at, the Kitchen staff role */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-kitchen-pace.php' ); /* 6.0.8: a kitchen's busy and pause ( checkout reads them; the order board changes them ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-pickup-slots.php' ); /* 6.0.8: orders per pickup slot ( checkout counts them; wp_easycart_pickup asks ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-sold-out.php' ); /* 6.0.8: sold out here ( the store page, add to cart and checkout read it; the order board marks items ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-pickup-ready.php' ); /* 6.0.8: the Ready for pickup email */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-pickup-arrival.php' ); /* 6.0.8: I'm here ( the customer says they arrived; the order board shows it ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-hours.php' ); /* 6.0.7: [ec_store_hours], the store schedule's hours on any page */
wp_easycart_store_hours::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-bookings.php' ); /* 6.0.8: the booking tables read back ( words, .ics, privacy ); WP EasyCart PRO's engine finds, prices and holds times */
wp_easycart_bookings::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-cart.php' ); /* 6.0.8: bookings in the cart, at checkout and on the order */
wp_easycart_booking_cart::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-policy.php' ); /* 6.0.8: a booking's changes and cancellations policy, what a customer may do now */
wp_easycart_booking_policy::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-account.php' ); /* 6.0.8: My Account › Bookings and a booking's card ( WP EasyCart PRO adds Move and Cancel ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-emails.php' ); /* 6.0.8: the emails a booking gets after it is placed ( a Pro document; WP EasyCart PRO sends them ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-schema.php' ); /* 6.0.8: a sessions product's upcoming sessions as schema.org Events on its page */
wp_easycart_booking_schema::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-deposits.php' ); /* 6.0.8: a booking's deposit ( the rest of its price due later ) on the cart and the order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-tickets.php' ); /* 6.0.8: tickets ( a code per guest ) and check-in */
wp_easycart_booking_tickets::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-passes.php' ); /* 6.0.8: class passes ( credits ) and members' prices, read back on the account, the cart and the order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-booking-waitlist.php' ); /* 6.0.8: waitlists for full sessions and times, read back ( words, emails, privacy ); WP EasyCart PRO's engine offers the places */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-clock.php' ); /* 6.0.7: the store's clock ( WordPress's time zone ): when it can't be the store's, the zone that fits, the change */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-short.php' ); /* 6.0.5: the short subscription checkout ( the name, the place and the payment on one screen ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-cart-fit.php' ); /* 6.0.5: the cart and checkout laid out for the space the theme gives them */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-levels.php' ); /* 6.0.5: usage-based levels ( a flat price per level, or a price per unit ), chosen on a pricing table and changed in My Account */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-choices.php' ); /* 6.0.5: the subscription page's choices ( billing, the level ) under the item in its summary */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-gift.php' ); /* 6.0.2: gift orders on the storefront, in emails and on the order screen ( asked by WP EasyCart PRO ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-consent.php' ); /* 6.0.2: cookie consent ( WP Consent API, Google Consent Mode, Cookiebot, CookieYes, Complianz ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-meta.php' ); /* 6.0.2: Meta content IDs, the browser Pixel and storefront event announcements */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-events.php' ); /* 6.0.9: the subscription page's Google Analytics 4 and Meta checkout events */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-google-ads.php' ); /* 6.0.7: Google Ads purchases through the Google tag */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-packages.php' ); /* 6.0.2: box library and packing */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipments.php' ); /* 6.0.2: an order's packages, labels, tracking and delivery */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipping-test.php' ); /* 6.0.7: shipping test carts priced as checkout prices them */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipping-rates.php' ); /* 6.0.7: the one writer for shipping rate rows and places, with Undo */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipping-wait.php' ); /* 6.0.7: shipping left out of the totals shown before a rate is chosen */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipping-receipts.php' ); /* 6.0.6: shipping receipts on orders and packages */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-carriers.php' ); /* 6.0.3: the carriers the order screens offer, and their tracking pages */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-regions.php' ); /* 6.0.5: whether a country's region is required, and its address labels */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-address.php' ); /* 6.0.5: addresses written the way each country writes them */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-checkout-address.php' ); /* 6.0.8: the checkout address checked on the server before an order is placed ( region, postcode ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-statuses.php' ); /* 6.0.5: built-in order status names in the admin's language */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-business.php' ); /* 6.0.5: business details on receipts and invoices */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-bank-details.php' ); /* 6.0.5: Bill later bank details by country */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-dates.php' ); /* 6.0.5: admin dates in the store's order and language ( wp_easycart_admin_date() ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-tax-classes.php' ); /* 6.0.5: VAT / GST rates by product ( tax classes ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-vat.php' ); /* 6.0.5: EU VAT rates ( the setup wizard, Settings › Taxes ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-price-history.php' ); /* 6.0.5: price history, the 30-day lowest price */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-unit-price.php' ); /* 6.0.5: the price per kg, l, m … ( unit prices ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-pricing.php' ); /* 6.0.5: what the cart charges, for the product page's price */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-currency.php' ); /* 6.0.5: an order keeps the currency it was placed in */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-safety.php' ); /* 6.0.6: EU product safety details ( GPSR ) on product pages */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-sections.php' ); /* 6.0.9: the product page's sections ( collapsible, tabs or open ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-filters.php' ); /* 6.0.9: the store page's filter panel ( chips, groups, the phone drawer ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-facets.php' ); /* 6.0.9: the filter engine ( counts, AND across option sets, price, In stock ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-page-editor.php' ); /* 6.0.9: the design panel store managers see on store pages */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-option-names.php' ); /* 6.0.6: an option's name in the cart, emails and orders */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-size-option.php' ); /* 6.0.5: the size add-on's width and height, read safely ( an empty size is no size ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-tax-setup.php' ); /* 6.0.5: recommended tax settings by store country */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-checkout-guard.php' ); /* 6.0.2: checkout protection ( card-testing defence ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-fields.php' ); /* 6.0.2: checkout field answers kept on orders ( asked by WP EasyCart PRO ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-forms.php' ); /* 6.0.8: a product's form ( Gravity Forms first ), its answers on cart and order lines */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-source.php' ); /* 6.0.2: where each order came from */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-schema.php' ); /* 6.0.2: product data for search engines and AI assistants */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-views.php' ); /* 6.0.7: a product page's view events in one place ( the Elementor Product Tracking widget decides for its page ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-image.php' ); /* 6.0.3: the picture a product shows first, from its row ( the products export ) */
require_once EC_PLUGIN_DIRECTORY . '/inc/storefront/class-wp-easycart-photo-frame.php'; /* 6.0.8: 6.1's photo frame, shared unchanged ( measures old picsN files ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photos.php' ); /* 6.0.8: the right copy of a product photo for each place it shows */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-display.php' ); /* 6.0.8: card shape, fit and focus points */
wp_easycart_product_photo_display::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-sizes.php' ); /* 6.0.8: how wide this store really shows its product photos ( measured ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-scan.php' ); /* 6.0.8: every product photo measured and checked ( Diagnostics › Product photos ) */
wp_easycart_product_photo_scan::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-fixes.php' ); /* 6.0.8: one-click fixes for the product photo checks, with Undo */
wp_easycart_product_photo_fixes::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-framing.php' ); /* 6.0.8: a photo fitted to the store's shape ( extend, crop, trim ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-photo-check.php' ); /* 6.0.8: one photo checked the moment it's chosen ( editor, builder, Quick edit, the products list ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-records.php' ); /* 6.0.7: orders, customers, subscriptions and products as other systems read them ( WP EasyCart API ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-writer.php' ); /* 6.0.7: corrections to a placed order ( addresses, email, notes ): the order screen and the WP EasyCart API */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-schema.php' ); /* 6.0.2: store return and shipping policy for search engines */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-wordpress-users.php' ); /* 6.0.2: store accounts and WordPress users ( WordPress User Sync ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscribers.php' ); /* 6.0.2: newsletter subscribers: one event for every change, and a consent record */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-privacy.php' ); /* 6.0.2: WordPress personal data export and erase for accounts, orders, the newsletter and saved carts */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-variants.php' ); /* 6.0.2: a product's variant rows, kept when its option sets change */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-storefront-access.php' ); /* 6.0.2: what a shopper may add to the cart, download and open ( memberships ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-page-access.php' ); /* 6.0.5: Limit Access rules: who may open a page, where everyone else goes */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-writer.php' ); /* 6.0.2: create and update products from code ( importers, catalog extensions ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-catalog-writer.php' ); /* 6.0.7: categories and manufacturers from code ( WP EasyCart API ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-option-set-writer.php' ); /* 6.0.7: option sets from code, the option set editor's save ( WP EasyCart API ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-inventory.php' ); /* 6.0.7: the one way to change stock from code ( Products › Inventory's helper ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-customer-writer.php' ); /* 6.0.7: customer accounts from code ( WP EasyCart API, Users › Customers ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-role-writer.php' ); /* 6.0.7: customer roles from code ( WP EasyCart API, Users › Customer roles ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-subscription-writer.php' ); /* 6.0.7: cancel a Stripe subscription now or at its period's end, or take that back ( WP EasyCart API ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-country-writer.php' ); /* 6.0.7: the countries and regions the store ships to, and the region rule ( WP EasyCart API, Settings › Countries & Regions ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-review-writer.php' ); /* 6.0.7: show or hide a customer review ( WP EasyCart API, Products › Reviews, the product editor ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-drafts.php' ); /* 6.0.4: the product editor's hidden new-product drafts */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/import/class-wp-easycart-import.php' ); /* 6.0.3: the import framework ( WooCommerce, Square ), its WP-Cron runner and old address redirects */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-fulfillment.php' ); /* 6.0.2: fulfillment partners ( print on demand ): order lines, release, state */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-returns.php' ); /* 6.0.3: a cancelled order's stock and gift card balance go back */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-withdrawals.php' ); /* 6.0.4: the EU withdrawal button ( Article 11a ): eligibility, statements, emails, the page */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-lookup.php' ); /* 6.0.4: guest order lookup ( order number + email, the order's link emailed ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-account-lists.php' ); /* 6.0.6: paged and searchable lists in My Account ( orders, downloads ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-order-confirmation.php' ); /* 6.0.4: the order confirmation page's items, totals, details and addresses */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-buyer-notes.php' ); /* 6.0.7: a product's notes for buyers, without the shortcodes that draw a whole page */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-notes.php' ); /* 6.0.7: store-wide notes for buyers, printed once an order */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-cart-quantity.php' ); /* 6.0.4: cart quantity limits and what the cart says about them */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-shipping-groups.php' ); /* 6.0.2: checkout shipping for lines a fulfillment partner ships */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_page_options.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_payment.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_perpages.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_pricepoints.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_pricetiers.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_product.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_product_filter.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_productlist.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_products.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_promotion.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_promotion_item.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_promotions.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_rating.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_review.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_roleprices.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_scriptaction.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_selectedoptions.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_setting.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_shipping.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_subscription.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_tax.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-tax-providers.php' ); /* 6.0.2: tax services ( Avalara AvaTax ) answer the engine */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-tax-test.php' ); /* 6.0.7: tax test addresses priced as checkout prices them */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-tax-rates.php' ); /* 6.0.7: tax rates by state, by country and VAT by country, written with Undo */
wp_easycart_tax_rates::init();
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-vatlayer.php' ); /* 6.0.2: the Vatlayer VAT number check ( checkout and Settings › Taxes › Test Vatlayer ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_taxcloud.php' );
// 6.0.2: TaxJar is PRO code and runs only while PRO is active ( it was loaded from the PRO folder even when PRO was
// deactivated ). PRO 6.0.2+ loads it itself; this covers an active older PRO, once every plugin has loaded.
add_action(
	'plugins_loaded',
	function () {
		if ( ! function_exists( 'wpeasycart_taxjar' ) && defined( 'WP_EASYCART_ADMIN_PRO_PLUGIN_DIR' ) && file_exists( WP_EASYCART_ADMIN_PRO_PLUGIN_DIR . 'inc/classes/tax/ec_taxjar.php' ) ) {
			include( WP_EASYCART_ADMIN_PRO_PLUGIN_DIR . 'inc/classes/tax/ec_taxjar.php' );
		}
	},
	1
);
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_user.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_user_activity.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_url_redirects.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-store-links.php' ); /* 6.0.8: why a store link says Page not found, and the fixes ( Diagnostics › Store links ) */
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_smart_categories_support.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_reviews.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_email.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_abandoned_carts.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_logs.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_validation.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_wpoption.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_wpoptionset.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_wpstyle.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/wpeasycart_links.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/wpeasycart_cache_management.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/core/wpeasycart_mailer.php' );

// INCLUDE ACCOUNT CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/account/ec_accountpage.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/account/ec_orderdetail.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/account/ec_orderdisplay.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/account/ec_orderlist.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/account/ec_subscription_list.php' );

// INCLUDE CART CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/cart/ec_cart.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/cart/ec_cart_data.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/cart/ec_cartitem.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/cart/ec_cartpage.php' );

// INCLUDE STORE CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_featuredproducts.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_filter.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_giftcard.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_paging.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_perpage.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_prodimages.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_prodimageset.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_prodmenu.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_prodoptions.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_social_media.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/store/ec_storepage.php' );

//INCLUDE WIDGET CLASSES
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_breadcrumbwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_cartwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_categorywidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_colorwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_currencywidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_donationwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_groupwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_languagewidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_loginwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_manufacturerwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_menuwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_newsletterwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_pricepointwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_productwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_searchwidget.php' );
include( EC_PLUGIN_DIRECTORY . '/inc/classes/widget/ec_specialswidget.php' );

if( get_option( 'ec_option_is_installed' ) && !defined( 'WPEASYCART_ACCESSING_AMFPHP' ) ){

	$GLOBALS['ec_cart_data'] = new ec_cart_data( ( ( isset( $GLOBALS['ec_cart_id'] ) ) ? $GLOBALS['ec_cart_id'] : 'not-set' ) );
	$GLOBALS['ec_cart_data']->restore_session_from_db( );
	if ( class_exists( 'wp_easycart_order_source' ) ) {
		wp_easycart_order_source::sync_session(); /* 6.0.2: the checkout session keeps where the shopper came from */
	}

	$GLOBALS['ec_advanced_optionsets'] = new ec_advanced_optionsets( );
	$GLOBALS['ec_categories'] = new ec_categories( );
	$GLOBALS['ec_countries'] = new ec_countries( );
	$GLOBALS['ec_coupons'] = new ec_coupons( );
	if( !is_admin( ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( isset( $_GET['action'] ) && $_GET['action'] == 'elementor' ) ){
	   $GLOBALS['ec_customer_reviews'] = new ec_customer_reviews( );
	}
	$GLOBALS['ec_manufacturers'] = new ec_manufacturers( );
	$GLOBALS['ec_menu'] = new ec_menu( );
	$GLOBALS['ec_notifications'] = new ec_notifications( );
	$GLOBALS['ec_options'] = new ec_options( );
	$GLOBALS['ec_perpages'] = new ec_perpages( );
	$GLOBALS['ec_pricepoints'] = new ec_pricepoints( );
	$GLOBALS['ec_pricetiers'] = new ec_pricetiers( );
	$GLOBALS['ec_products'] = new ec_products( );
	$GLOBALS['ec_promotions'] = new ec_promotions( );
	$GLOBALS['ec_roleprices'] = new ec_roleprices( );
	$GLOBALS['ec_setting'] = new ec_setting( );

	$GLOBALS['currency'] = new ec_currency( );
	$GLOBALS['ec_user'] = new ec_user( "" );

	global $wpdb;

	$vat_included = wp_cache_get( 'wpeasycart-config-vat-included' );
	if ( !$vat_included ) {
		$vat_included = $wpdb->get_var( "SELECT ec_taxrate.vat_included FROM ec_taxrate WHERE ec_taxrate.vat_included = 1" );
		if( !$vat_included ) {
			$vat_included = 'EMPTY';
		}
		wp_cache_set( 'wpeasycart-config-vat-included', $vat_included );
	}
	if ( 'EMPTY' == $vat_included ) {
		$vat_included = false;
	}
	$GLOBALS['ec_vat_included'] = $vat_included;

	$vat_added = wp_cache_get( 'wpeasycart-config-vat-added' );
	if ( ! $vat_added ) {
		$vat_added = $wpdb->get_var( "SELECT ec_taxrate.vat_added FROM ec_taxrate WHERE ec_taxrate.vat_added = 1" );
		if ( ! $vat_added ) {
			$vat_added = 'EMPTY';
		}
		wp_cache_set( 'wpeasycart-config-vat-added', $vat_added );
	}
	if ( 'EMPTY' == $vat_added ) {
		$vat_added = false;
	}
	$GLOBALS['ec_vat_added'] = $vat_added;

	do_action( 'wpeasycart_config_loaded' );
}

if( get_option( 'ec_option_is_installed' ) ){

	$GLOBALS['currency'] = new ec_currency( );

}

/* Gated download endpoint + URL helper for customer file uploads ( admin order email and order details ). Loaded on every request: the
   email helper runs on the frontend and the admin-post.php endpoint must exist for staff who are not yet logged in. */
require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_order_uploads.php';
if ( class_exists( 'wp_easycart_admin_order_uploads' ) ) {
	wp_easycart_admin_order_uploads::init();
}

add_action( 'init', 'wpeasycart_load_admin', 10 );
function wpeasycart_load_admin( ){
	/* 6.0.8: Kitchen staff ( wpec_order_board ) get the admin too, for Orders › Order board only. */
	if( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) || current_user_can( 'wpec_order_board' ) ) && is_admin( ) ){
		include( EC_PLUGIN_DIRECTORY . '/admin/admin-init.php' );
	}
}

/* 6.0.7: the site's look ( global styles, header, footer, menus, store templates, drafted pages ), written for AI assistants the way
   the Site Editor saves it; its template, publishing, cart icon and Undo hooks run on every request. */
require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-site-look.php';

/* 6.0.7: Match my theme for the Classic store ( Settings › Design ), on 6.1's theme reader shared unchanged ( inc/storefront ). */
require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-classic-theme.php';
wp_easycart_classic_theme::init();

/* 6.0.9: a product's badge ( words, shape, colours that read ) and its picture's hover effect and frame on store cards. */
require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-product-badge.php';

/* 6.0.7: what AI assistants can do in the store ( WordPress's Abilities API, 6.9+ ) and the store's own MCP server ( with the MCP
   Adapter plugin ). Nothing loads on an older WordPress. */
if ( function_exists( 'wp_register_ability' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-setup.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-store.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-orders.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-shipping.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-returns.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-catalog.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-products.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-media.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-marketing.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-site.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-payments.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-tax.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-abilities-option-sets.php';
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/abilities/class-wp-easycart-oauth.php';
	wp_easycart_abilities::init();
	wp_easycart_abilities_catalog::init();
	wp_easycart_abilities_products::init();
	wp_easycart_abilities_media::init();
	wp_easycart_abilities_shipping::init();
	wp_easycart_abilities_payments::init();
	wp_easycart_abilities_tax::init();
	wp_easycart_abilities_option_sets::init();
	wp_easycart_oauth::init();
}

/* 6.0.4: WP-CLI commands ( wp easycart ). Checked with defined(), never class_exists( 'WP_CLI' ): the test kit defines a WP_CLI
   stand-in during admin requests. */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/cli/class-wp-easycart-cli.php';
	wp_easycart_cli::init();
}
