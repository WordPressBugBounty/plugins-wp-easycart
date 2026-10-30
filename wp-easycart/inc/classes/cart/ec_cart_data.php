<?php
class ec_cart_data {
	protected $mysqli;										// ec_db structure

	public $ec_cart_id;										// VARCHAR 255
	public $cart_data;										// Object from DB
	public $advanced_cart_options;							// Array of Cart Option Rows
	public $product_quantities;								// Array of Cart Product Quantities

	/**
	 * Set when a cart line's advanced options were saved during this request ( ec_db::add_option_to_cart() ): the rows
	 * above were read when the request started, so the next read loads them again.
	 *
	 * @since 6.0.2
	 * @var bool
	 */
	public $advanced_cart_options_stale = false;

	function __construct( $ec_cart_id ) {
		$this->mysqli = new ec_db( );
		$this->ec_cart_id = $ec_cart_id;
		if( $ec_cart_id == 'not-set' ){
			$this->cart_data = (object) array(
				"tempcart_data_id"				=> 0,
				"tempcart_time"					=> time( ),
				"session_id" 					=> 'not-set',
				"user_id"						=> '',
				"email"							=> '',
				"username"						=> '',
				"first_name"					=> '',
				"last_name"						=> '',
				"tip_amount"					=> '0.000',
				"tip_rate"						=> '0.000',
				"coupon_code"					=> '',
				"giftcard"						=> '',
				"billing_first_name"			=> '',
				"billing_last_name"				=> '',
				"billing_company_name"			=> '',
				"billing_address_line_1"		=> '',
				"billing_address_line_2"		=> '',
				"billing_city"					=> '',
				"billing_state"					=> '',
				"billing_zip"					=> '',
				"billing_country"				=> '',
				"billing_phone"					=> '',
				"shipping_selector"				=> '',
				"shipping_first_name"			=> '',
				"shipping_last_name"			=> '',
				"shipping_company_name"			=> '',
				"shipping_address_line_2"		=> '',
				"shipping_address_line_1"		=> '',
				"shipping_city"					=> '',
				"shipping_state"				=> '',
				"shipping_zip"					=> '',
				"shipping_country"				=> '',
				"shipping_phone"				=> '',
				"create_account"				=> '',
				"order_notes"					=> '',
				"shipping_method"				=> '',
				"estimate_shipping_zip"			=> '',
				"expedited_shipping"			=> '',
				"estimate_shipping_country"		=> '',
				"is_guest"						=> '',
				"guest_key"						=> '',
				"subscription_option1"			=> '',
				"subscription_option2"			=> '',
				"subscription_option3"			=> '',
				"subscription_option4"			=> '',
				"subscription_option5"			=> '',
				"subscription_advanced_option"	=> '',
				"subscription_quantity"			=> '',
				"convert_to"					=> '',
				"translate_to"					=> '',
				"taxcloud_tax_amount"			=> '',
				"taxcloud_address_verified"		=> 0,
				"taxcloud_address_last_verified"=> '',
				"taxjar_tax_amount"				=> '',
				"taxjar_address_verified"		=> 0,
				"perpage"						=> '',
				"vat_registration_number"		=> '',
				"card_error"					=> '',
				"payment_type"					=> '',
				"payment_method"				=> '',
				"stripe_paymentintent_id"		=> '',
				"stripe_pi_client_secret"		=> '',
				"amazon_session_id"				=> '',
				"amazon_buyer_id"				=> '',
				"amazon_payment_selection"		=> '',
				"stripe_last_pi_data"			=> '',
				"pickup_date"					=> '',
				"pickup_asap"					=> 1,
				"pickup_time"					=> '',
				"pickup_location"				=> 0,
			);
		}else{
			$this->cart_data = $this->mysqli->get_cart_data( $ec_cart_id );
		}
		
		$this->advanced_cart_options = $this->mysqli->get_advanced_cart_options( $this->ec_cart_id );
		$this->product_quantities = $this->mysqli->get_tempcart_product_quantities( $this->ec_cart_id );

		if ( !$this->product_quantities ) {
			$this->product_quantities = array( );
		}

		if ( $this->cart_data->translate_to != '' ) {
			wp_easycart_language()->update_selected_language( $this->cart_data->translate_to );
		} else {
			wp_easycart_language()->update_selected_language();
		}

		add_action( 'wpeasycart_config_loaded', array( $this, 'init_advanced_cart_options' ) );
	}

	public function save_session_to_db() {
		if( $this->ec_cart_id != '' && $this->ec_cart_id != 'not-set' ){
			$this->mysqli->save_cart_data( $this->ec_cart_id, $this->cart_data );
		}
	}

	public function restore_session_from_db() {
		if( $this->ec_cart_id == 'not-set' ){
			// Do not update from db.
		}else{
			$this->cart_data = $this->mysqli->get_cart_data( $this->ec_cart_id );
		}
	}

	public function clear_db_session() {
		$this->mysqli->remove_cart_data( $this->ec_cart_id );
	}

	public function checkout_session_complete() {
		$old_cart_id = isset( $this->ec_cart_id ) ? (string) $this->ec_cart_id : ''; /* 6.0.5 */
		$is_guest = $this->cart_data->is_guest;
		$guest_key = $this->cart_data->guest_key;
		$user_id = $this->cart_data->user_id;
		$email = $this->cart_data->email;
		$pickup_location = $this->cart_data->pickup_location;

		$this->mysqli->remove_cart_data( $this->ec_cart_id );
		unset( $this->ec_cart_id );

		unset( $this->cart_data );
		$this->generate_new_cart_id( );

		$this->cart_data = new stdClass( );
		$this->cart_data->session_id = $this->ec_cart_id;
		$this->cart_data->is_guest = $is_guest;
		$this->cart_data->guest_key = $guest_key;
		$this->cart_data->user_id = $user_id;
		$this->cart_data->email = $email;
		if ( get_option( 'ec_option_pickup_enable_locations' ) && get_option( 'ec_option_pickup_location_select_enabled' ) ) {
			$this->cart_data->pickup_location = $pickup_location;
		}

		if ( $user_id ) {
			$this->cart_data->first_name = $GLOBALS['ec_user']->first_name;
			$this->cart_data->last_name = $GLOBALS['ec_user']->last_name;
			
			$this->cart_data->billing_first_name = $GLOBALS['ec_user']->billing->first_name;
			$this->cart_data->billing_last_name = $GLOBALS['ec_user']->billing->last_name;
			$this->cart_data->billing_address_line_1 = $GLOBALS['ec_user']->billing->address_line_1;
			$this->cart_data->billing_address_line_2 = $GLOBALS['ec_user']->billing->address_line_2;
			$this->cart_data->billing_city = $GLOBALS['ec_user']->billing->city;
			$this->cart_data->billing_state = $GLOBALS['ec_user']->billing->state;
			$this->cart_data->billing_zip = $GLOBALS['ec_user']->billing->zip;
			$this->cart_data->billing_country = $GLOBALS['ec_user']->billing->country;
			$this->cart_data->billing_phone = $GLOBALS['ec_user']->billing->phone;
			
			$this->cart_data->shipping_selector = "";
			if( $GLOBALS['ec_user']->shipping->first_name != "" ){
				$this->cart_data->shipping_first_name = $GLOBALS['ec_user']->shipping->first_name;
				$this->cart_data->shipping_last_name = $GLOBALS['ec_user']->shipping->last_name;
				$this->cart_data->shipping_address_line_1 = $GLOBALS['ec_user']->shipping->address_line_1;
				$this->cart_data->shipping_address_line_2 = $GLOBALS['ec_user']->shipping->address_line_2;
				$this->cart_data->shipping_city = $GLOBALS['ec_user']->shipping->city;
				$this->cart_data->shipping_state = $GLOBALS['ec_user']->shipping->state;
				$this->cart_data->shipping_zip = $GLOBALS['ec_user']->shipping->zip;
				$this->cart_data->shipping_country = $GLOBALS['ec_user']->shipping->country;
				$this->cart_data->shipping_phone = $GLOBALS['ec_user']->shipping->phone;
			
			}else{
				$this->cart_data->shipping_first_name = $GLOBALS['ec_user']->billing->first_name;
				$this->cart_data->shipping_last_name = $GLOBALS['ec_user']->billing->last_name;
				$this->cart_data->shipping_address_line_1 = $GLOBALS['ec_user']->billing->address_line_1;
				$this->cart_data->shipping_address_line_2 = $GLOBALS['ec_user']->billing->address_line_2;
				$this->cart_data->shipping_city = $GLOBALS['ec_user']->billing->city;
				$this->cart_data->shipping_state = $GLOBALS['ec_user']->billing->state;
				$this->cart_data->shipping_zip = $GLOBALS['ec_user']->billing->zip;
				$this->cart_data->shipping_country = $GLOBALS['ec_user']->billing->country;
				$this->cart_data->shipping_phone = $GLOBALS['ec_user']->billing->phone;
			}
			
			$this->cart_data->is_guest = "";
			$this->cart_data->guest_key = "";
			$this->cart_data->tip_rate = "0.000";
			$this->cart_data->tip_amount = "0.000";
		}
		$this->save_session_to_db( );

		/**
		 * The order is placed and the shopper has a new checkout session ( what was tied to the old one can follow ).
		 *
		 * @since 6.0.5
		 * @param string $old_cart_id The session that placed the order.
		 * @param string $new_cart_id The session that follows.
		 */
		do_action( 'wp_easycart_checkout_session_renewed', $old_cart_id, (string) $this->ec_cart_id );
	}

	public function generate_new_cart_id() {
		if ( function_exists( 'wpeasycart_session' ) ) {
			$session = wpeasycart_session();
			$session->clear_cart_cookie();
			unset( $GLOBALS['ec_cart_id'] );

			$this->ec_cart_id = $session->generate_unique_cart_id();
			$GLOBALS['ec_cart_id'] = $this->ec_cart_id;
			$session->set_cart_cookie( $this->ec_cart_id );
			return;
		}

		global $wpdb;
		$this->ec_cart_id = $this->fallback_generate_unique_cart_id( $wpdb );
		$GLOBALS['ec_cart_id'] = $this->ec_cart_id;
	}

	private function fallback_generate_unique_cart_id( $wpdb ) {
		do {
			$session_cart_id = '';
			for ( $i = 0; $i < 30; $i++ ) {
				$session_cart_id .= chr( 65 + ( function_exists( 'wp_rand' ) ? wp_rand( 0, 25 ) : random_int( 0, 25 ) ) );
			}
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_tempcart WHERE session_id = %s", $session_cart_id ) );
			$exists += $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_tempcart_data WHERE session_id = %s", $session_cart_id ) );
		} while ( $exists );
		return $session_cart_id;
	}

	public function get_tempcart_product_quantity( $product_id ) {
		for ( $i = 0; $i < count( $this->product_quantities ); $i++ ) {
			if ( $this->product_quantities[$i]->product_id == $product_id ) {
				return $this->product_quantities[$i]->quantity;
			}
		}
	}

	public function init_advanced_cart_options() {
		for ( $i = 0; $i < count( $this->advanced_cart_options ); $i++ ) {
			$option = $GLOBALS['ec_advanced_optionsets']->get_advanced_option( $this->advanced_cart_options[$i]->option_id );
			if ( $option ) {
				$this->advanced_cart_options[$i]->option_name = $option->option_name;
				$this->advanced_cart_options[$i]->option_label = wp_easycart_option_names::raw( $option ); /* 6.0.6: the name for the cart and orders, not the product page label */
				$this->advanced_cart_options[$i]->option_type = $option->option_type;
				for( $j=0; $j<count( $option->option_items ); $j++ ){
					if( $option->option_items[$j]->optionitem_id == $this->advanced_cart_options[$i]->optionitem_id ){
						foreach( $option->option_items[$j] as $key=>$value ){
							$this->advanced_cart_options[$i]->{$key} = $value;
						}
					}
				}
			}
		}
	}

	/**
	 * Load the session's advanced option rows again ( after a line's options were saved in this request ).
	 *
	 * @since 6.0.2
	 */
	public function refresh_advanced_cart_options() {
		$this->advanced_cart_options_stale = false;
		$this->advanced_cart_options       = $this->mysqli->get_advanced_cart_options( $this->ec_cart_id );
		if ( ! is_array( $this->advanced_cart_options ) ) {
			$this->advanced_cart_options = array();
		}
		if ( isset( $GLOBALS['ec_advanced_optionsets'] ) && is_object( $GLOBALS['ec_advanced_optionsets'] ) ) {
			$this->init_advanced_cart_options();
		}
	}

	public function get_advanced_cart_options( $tempcart_id ) {
		/* 6.0.2: a line added in this request is read with the options just saved for it. The cart built in the same
		   request ( live carrier quotes, tax services, the Stripe amount on wpeasycart_cart_updated ) otherwise weighed and
		   priced it without them. */
		if ( $this->advanced_cart_options_stale ) {
			$this->refresh_advanced_cart_options();
		}
		$cartitem_optionitems = array();
		for ( $i = 0; $i < count( $this->advanced_cart_options ); $i++ ) {
			if ( $this->advanced_cart_options[$i]->tempcart_id == $tempcart_id ) {
				$cartitem_optionitems[] = $this->advanced_cart_options[$i];
			}
		}
		return $cartitem_optionitems;
	}
}
