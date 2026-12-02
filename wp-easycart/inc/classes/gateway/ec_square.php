<?php
// This is a payment gateway basic structure,
// child classes will be based on this class.

class ec_square extends ec_gateway{

	/**
	 * Why the last refund_charge() / refund_charge_payment() did not refund, in words for the merchant ( Square's own reason, or
	 * that Square could not be reached ); '' after a refund that went through. WP EasyCart PRO's refund drawer shows it.
	 *
	 * @since 6.0.4
	 * @var string
	 */
	public $refund_error = '';

	/**
	 * Modifier lists Square sent with the catalog page or item being synced ( related_objects ), by id, so a product's lists
	 * are brought up to date without asking Square for each one. Filled by get_catalog() and get_catalog_object().
	 *
	 * @since 6.0.6
	 * @var array
	 */
	private $modifier_lists = array();

	/**
	 * Option ids of the modifier lists already brought up to date in this request ( list id => option id, 0 = none ).
	 *
	 * @since 6.0.6
	 * @var array
	 */
	private $synced_modifier_lists = array();

	/**
	 * Whether a Square account is connected for the mode the store runs in ( sandbox or live ): its access token and the
	 * location that takes the payments. The same rule as Store Status ( ec_live_payment_missing() ). WP EasyCart PRO's
	 * hourly inventory and product syncs run only while this is true ( 6.0.2 ), whatever the payment gateway is. A saved '0'
	 * ( the panel's "Your default Square location" ) still counts: payment_location_id() turns it into the account's location.
	 *
	 * @since 6.0.2
	 * @return bool
	 */
	public static function is_ready() {
		$sandbox = (bool) get_option( 'ec_option_square_is_sandbox' );
		$token   = (string) get_option( $sandbox ? 'ec_option_square_sandbox_access_token' : 'ec_option_square_access_token' );
		$place   = (string) get_option( $sandbox ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id' );
		return ( '' !== $token && '' !== $place );
	}

	/**
	 * The Square location saved for a mode, or '' when none is. '0' is not a Square location: it is the Square panel's
	 * "Your default Square location" ( WP EasyCart 6.0.3 and older, WP EasyCart PRO 6.0.3 and older ) and the live option's
	 * first value. Before 6.0.4 the checkout printed it into Square's card form ( '0' is not empty ), so Square's
	 * verifyBuyer failed and no card payment could be made.
	 *
	 * @since 6.0.4
	 * @param bool|null $sandbox The sandbox location ( true ), the live one ( false ), or the mode the store runs in ( null ).
	 * @return string
	 */
	public static function saved_location_id( $sandbox = null ) {
		if ( null === $sandbox ) {
			$sandbox = (bool) get_option( 'ec_option_square_is_sandbox' );
		}
		$location_id = trim( (string) get_option( $sandbox ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id' ) );
		return ( '0' === $location_id ) ? '' : $location_id;
	}

	/**
	 * The location that takes the payments and keeps the stock, for the mode the store runs in: the one saved, else the
	 * connected account's own ( get_location_id() saves it for next time ); '' when none is saved and Square does not answer.
	 * Everything that sends a location to Square asks this, in the browser and on the server.
	 *
	 * @since 6.0.4
	 * @return string
	 */
	public function payment_location_id() {
		$location_id = self::saved_location_id();
		if ( '' === $location_id ) {
			$location_id = trim( (string) $this->get_location_id() );
		}
		return ( '0' === $location_id ) ? '' : $location_id;
	}

	/**
	 * Save the location the Square panel posted, for the mode the store runs in. '' or '0' ( the older panels' "Your default
	 * Square location", or a panel that could not list the locations ) saves the account's first active location when Square
	 * lists one, else keeps what is saved: never '0'. WP EasyCart PRO's Square panel saves through it too.
	 *
	 * @since 6.0.4
	 * @param string $location_id The posted location id.
	 * @return string The location saved for the mode ( '' when none ).
	 */
	public function save_location( $location_id ) {
		$option      = get_option( 'ec_option_square_is_sandbox' ) ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id';
		$location_id = trim( (string) $location_id );
		if ( '' !== $location_id && '0' !== $location_id ) {
			update_option( $option, $location_id );
			return $location_id;
		}
		$first = self::first_location( $this->get_locations() );
		if ( $first ) {
			update_option( $option, (string) $first->id );
		}
		return self::saved_location_id();
	}

	/**
	 * A country as Square's payment request takes it ( ISO 3166-1 alpha-2, upper case ), or ''.
	 *
	 * @since 6.0.5
	 * @param mixed $country A country code.
	 * @return string
	 */
	public static function clean_country( $country ) {
		$country = strtoupper( trim( (string) $country ) );
		if ( 'UK' === $country ) {
			$country = 'GB';
		}
		return preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
	}

	/**
	 * The country of the location that takes the payments, for Apple Pay and Google Pay's payment request ( countryCode ):
	 * the one saved, else Square's answer for the location ( get_locations() saves it; Square is asked at most every 15
	 * minutes ), else the store's own country ( wp_easycart_carriers::store_country() ), else ''. Before 6.0.5 the checkout
	 * printed the saved country as it was, and only the Square panel saved one ( a location chosen and saved there ), so a
	 * store whose panel had saved "Your default Square location" ( no country ), or was never saved, printed '' and Square
	 * refused both wallets: "Country code '' is not a valid ISO country code".
	 *
	 * @since 6.0.5
	 * @return string
	 */
	public function location_country() {
		$country = self::clean_country( get_option( 'ec_option_square_location_country' ) );
		if ( '' !== $country ) {
			return $country;
		}
		if ( false === get_transient( 'wpec_square_country_asked' ) ) {
			set_transient( 'wpec_square_country_asked', 1, 15 * MINUTE_IN_SECONDS );
			$this->get_locations();
			$country = self::clean_country( get_option( 'ec_option_square_location_country' ) );
			if ( '' !== $country ) {
				return $country;
			}
		}
		if ( class_exists( 'wp_easycart_carriers' ) && method_exists( 'wp_easycart_carriers', 'store_country' ) ) {
			$country = self::clean_country( wp_easycart_carriers::store_country() );
		}
		return $country;
	}

	/**
	 * Save the country of the location saved for the mode, from Square's list, when it is not the one saved. Called by
	 * get_locations() whenever Square answers, so the country follows the location ( a reconnect, a location changed in the
	 * panel, the first location saved for a store that had none ) without the panel being saved again.
	 *
	 * @since 6.0.5
	 * @param array $locations Square's locations.
	 * @return void
	 */
	private static function save_location_country( $locations ) {
		$location_id = self::saved_location_id();
		if ( '' === $location_id ) {
			return;
		}
		foreach ( (array) $locations as $location ) {
			if ( ! is_object( $location ) || ! isset( $location->id ) || (string) $location->id !== $location_id ) {
				continue;
			}
			$country = self::clean_country( isset( $location->country ) ? $location->country : '' );
			if ( '' !== $country && (string) get_option( 'ec_option_square_location_country' ) !== $country ) {
				update_option( 'ec_option_square_location_country', $country );
			}
			return;
		}
	}

	/**
	 * The location to use when none is chosen: the first active one Square lists ( ListLocations lists inactive locations
	 * too, which take no payments ), else the first.
	 *
	 * @since 6.0.4
	 * @param array $locations Square's locations.
	 * @return object|null
	 */
	private static function first_location( $locations ) {
		$first = null;
		foreach ( (array) $locations as $location ) {
			if ( ! is_object( $location ) || ! isset( $location->id ) || '' === (string) $location->id ) {
				continue;
			}
			if ( ! isset( $location->status ) || 'ACTIVE' === strtoupper( (string) $location->status ) ) {
				return $location;
			}
			if ( null === $first ) {
				$first = $location;
			}
		}
		return $first;
	}

	/****************************************
	* GATEWAY SPECIFIC HELPER FUNCTIONS
	*****************************************/

	function get_gateway_data( ){

		if ( '' == get_option( 'ec_option_square_currency' ) ) {
			$this->set_currency();
		}

		$location_id = $this->payment_location_id();

		$square_order_id = $this->insert_order();

		$json_arr = array(
			"source_id" => ( isset( $_POST['sourceId'] ) ) ? sanitize_text_field( $_POST['sourceId'] ) : sanitize_text_field( $_POST['nonce'] ),
			"amount_money" => array(
				"amount" => (int) number_format( $this->order_totals->grand_total * 100, 0, "", "" ),
				"currency" => get_option( 'ec_option_square_currency' )
			),
			"idempotency_key" => uniqid( ),
			"reference_id" => (string) $this->order_id,
			"note" => 'EasyCart - Order ' . (string) $this->order_id,
			"billing_address" => array(
				"address_line_1" => (string) ( ( '' != $this->user->billing->address_line_1 ) ? $this->user->billing->address_line_1 : $this->user->shipping->address_line_1 ),
				"address_line_2" => (string) ( ( '' != $this->user->billing->address_line_2 ) ? $this->user->billing->address_line_2 : $this->user->shipping->address_line_2 ),
				"locality" => (string) ( ( '' != $this->user->billing->city ) ? $this->user->billing->city : $this->user->shipping->city ),
				"administrative_district_level_1" => (string) ( ( '' != $this->user->billing->state ) ? $this->user->billing->state : $this->user->shipping->state ),
				"postal_code" => (string) ( ( '' != $this->user->billing->zip ) ? $this->user->billing->zip : $this->user->shipping->zip ),
				"country" => strtoupper( (string) ( ( '' != $this->user->billing->country ) ? $this->user->billing->country : $this->user->shipping->country ) )
			),
			"shipping_address" => array(
				"address_line_1" => (string) ( ( '' != $this->user->shipping->address_line_1 ) ? $this->user->shipping->address_line_1 : $this->user->billing->address_line_1 ),
				"address_line_2" => (string) ( ( '' != $this->user->shipping->address_line_2 ) ? $this->user->shipping->address_line_2 : $this->user->billing->address_line_2 ),
				"locality" => (string) ( ( '' != $this->user->shipping->city ) ? $this->user->shipping->city : $this->user->billing->city ),
				"administrative_district_level_1" => (string) ( ( '' != $this->user->shipping->state ) ? $this->user->shipping->state : $this->user->billing->state ),
				"postal_code" => (string) ( ( '' != $this->user->shipping->zip ) ? $this->user->shipping->zip : $this->user->billing->zip ),
				"country" => strtoupper( (string) ( ( '' != $this->user->shipping->country ) ? $this->user->shipping->country : $this->user->billing->country ) ),
			),
			"location_id" => $location_id
		);
		/* 6.0.5: the shopper's email, else the one typed at checkout, and only when it is one: Square refuses the whole payment over a
		   buyer_email_address that is not an email ( INVALID_EMAIL_ADDRESS ), and the field is optional. */
		$buyer_email = self::buyer_email( isset( $this->user->email ) ? $this->user->email : '' );
		if ( '' !== $buyer_email ) {
			$json_arr['buyer_email_address'] = $buyer_email;
		}

		if( $square_order_id ){
			$json_arr['order_id']   = $square_order_id;
		}

		if( isset( $_POST['buyerVerificationToken'] ) ) {
			$json_arr['verification_token'] = sanitize_text_field( $_POST['buyerVerificationToken'] );
		}

		$application_fee = number_format( $this->order_totals->grand_total * 100 * apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 ) * .01, 0, '', '' );
		if( $application_fee > 0 && get_option( 'ec_option_square_currency' ) == 'USD' && !get_option( 'ec_option_square_is_sandbox' ) ){
			//$json_arr["additional_recipients"] = array(
			$json_arr["app_fee_money"] = (object) array(
				//"location_id"		=> "D3G74XXQYM8Y5",
				//"description"		=> "Application Fees",
				//"amount_money"		=> (object) array(
					"amount"		=> (int) $application_fee,
					"currency"		=> get_option( 'ec_option_square_currency' )
				//)
			);
		}

		return $json_arr;

	}

	/**
	 * The email to send Square as buyer_email_address: the one given, else the checkout session's, or '' when neither is an email
	 * ( a guest's session holds "guest" until the details step ).
	 *
	 * @since 6.0.5
	 * @param string $email The shopper's email.
	 * @return string
	 */
	public static function buyer_email( $email ) {
		$email = trim( (string) $email );
		if ( ! is_email( $email ) && isset( $GLOBALS['ec_cart_data']->cart_data->email ) ) {
			$email = trim( (string) $GLOBALS['ec_cart_data']->cart_data->email );
		}
		return is_email( $email ) ? $email : '';
	}

	function get_gateway_url( ){
		return ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/payments" : "https://connect.squareup.com/v2/payments";
	}

	function handle_gateway_response( $response ){
		$response_arr = json_decode( $response );
		$error_text = '';
		if ( isset( $response_arr->errors ) && is_array( $response_arr->errors ) && count( $response_arr->errors ) > 0 ) {
			$this->is_success = 0;
			$error_text = $response_arr->errors[0]->detail;
		} else if ( isset( $response_arr->payment ) && isset( $response_arr->payment->status ) && in_array( strtoupper( $response_arr->payment->status ), array( 'APPROVED', 'PENDING', 'COMPLETED' ) ) ) {
			$this->is_success = 1;
			$ids = array( 
				'payment_id' => $response_arr->payment->id,
				'order_id' => $response_arr->payment->order_id
			);
			$this->mysqli->update_order_transaction_id( $this->order_id, json_encode( $ids ) );

		} else {
			$this->is_success = 0;
			$error_text = ( isset( $response_arr->payment ) && isset( $response_arr->payment->status ) ) ? $response_arr->payment->status : esc_attr__( 'The payment server is currently experiencing a problem, please try again later.', 'wp-easycart' );
		}

		$this->mysqli->insert_response( $this->order_id, !$this->is_success, "Square", print_r( $response, true ) );

		if ( ! $this->is_success ) {
			$this->error_message = $error_text;
		}
	}

	function get_gateway_response( $gateway_url, $gateway_data, $gateway_headers ){

		if( get_option( 'ec_option_square_application_id' ) == '' ){
			$this->renew_token( );
		}

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_location_id' ) : get_option( 'ec_option_square_location_id' );

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 30
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			/* 6.0.4: Square could not be reached. Answer as Square does when it declines, so the shopper is told and can try
			   again ( a card token is single use, so a payment that did go through cannot be charged twice ); reading the
			   body of the failed request was a fatal error on PHP 8. */
			return wp_json_encode(
				array(
					'errors' => array(
						array(
							'code'   => 'CONNECTION_ERROR',
							'detail' => __( 'The payment could not be completed because the payment server could not be reached. Please try again.', 'wp-easycart' ),
						),
					),
				)
			);
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Charge Response", print_r( $response, true ) );
		}

		$response_decode = json_decode( $response['body'] );
		if( isset( $response_decode->payment ) && isset( $response_decode->payment->card_details ) ){
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "UPDATE ec_order SET payment_method = %s, cc_exp_month = %s, cc_exp_year = %s, creditcard_digits = %s WHERE order_id = %d", $response_decode->payment->card_details->card->card_brand, $response_decode->payment->card_details->card->exp_month, $response_decode->payment->card_details->card->exp_year, $response_decode->payment->card_details->card->last_4, $this->order_id ) );
		}

		return $response['body'];

	}

	function insert_order( ){

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations/" . $location_id . "/orders" : "https://connect.squareup.com/v2/locations/" . $location_id . "/orders";

		$gateway_data = $this->get_order_data( );

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 30
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			return false; /* 6.0.4: Square could not be reached ( reading the failed request's body was a fatal error ) */
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Order Response", print_r( $response, true ) );
		}

		return $this->process_order_response( $response['body'] );

	}

	function cancel_order( $transaction_id ){
		$ids = json_decode( $transaction_id );

		// V2
		if( isset( $ids->order_id ) ){
			$order = $this->get_order( $ids->order_id );

			if( !$order ){
				return false;
			}
			/* 6.0.4: only an order with a fulfillment has one to cancel ( reading the first of none printed PHP warnings into the
			   refund's answer, which then failed to read although the refund had gone through ). */
			if ( ! isset( $order->fulfillments ) || ! is_array( $order->fulfillments ) || ! isset( $order->fulfillments[0]->uid ) ) {
				return false;
			}

			$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
			$location_id = $this->payment_location_id();

			$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations/" . $location_id . "/orders/" . $ids->order_id : "https://connect.squareup.com/v2/locations/" . $location_id . "/orders/" . $ids->order_id;

			$gateway_data = array(
				'order' => array(
					'location_id'   => $location_id,
					'version'       => $order->version,
					'fulfillments'  => array(
						array(
							'uid'   => $order->fulfillments[0]->uid,
							'state' => 'CANCELED'
						)
					)
				)
			);

			$headr = array(
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
				'Authorization' => ' Bearer ' . $access_token,
				'Square-Version' => '2022-05-12'
			);

			$request = new WP_Http;
			$response = $request->request( 
				$gateway_url, 
				array( 
					'method' => 'PUT',
					'headers' => $headr,
					'body' => json_encode( $gateway_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			}else{
				$this->mysqli->insert_response( 0, 0, "Square Order UPDATE Response", print_r( $response, true ) );
			}
		}
	}

	function get_order( $order_id ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations/" . $location_id . "/orders/batch-retrieve" : "https://connect.squareup.com/v2/locations/" . $location_id . "/orders/batch-retrieve";

		$gateway_data = array(
			'order_ids' => array(
				$order_id
			)
		);

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 30
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			return false; /* 6.0.4: reading the failed request's body was a fatal error */
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Get Order Response", print_r( $response, true ) );
		}

		$response_arr = json_decode( $response['body'] );

		/* 6.0.4: an error answer has no orders ( count() of nothing is a fatal error on PHP 8 ). */
		if( is_object( $response_arr ) && isset( $response_arr->orders ) && is_array( $response_arr->orders ) && count( $response_arr->orders ) > 0 ){
			return $response_arr->orders[0];
		}

		return false;
	}

	/**
	 * The name a cart line's option goes to Square with, as an order line modifier ( at most 255 characters ). A choice is its
	 * name, as before; a box the customer typed into ( text, text area, number, date ) is "Label: value", the way the cart
	 * shows it, and '' when it was left empty. Square's Orders API has no field for a text modifier's value, so it travels as
	 * an ad hoc modifier's name ( Square's order, its dashboard and receipts show it under the item ). Filter
	 * wp_easycart_square_order_modifier_name.
	 *
	 * @since 6.0.6
	 * @param object $advanced_option A cart line's advanced option ( option_type, option_label, optionitem_name, optionitem_value ).
	 * @return string
	 */
	public static function order_modifier_name( $advanced_option ) {
		$type = isset( $advanced_option->option_type ) ? (string) $advanced_option->option_type : '';
		$name = isset( $advanced_option->optionitem_name ) ? (string) $advanced_option->optionitem_name : '';
		if ( in_array( $type, array( 'text', 'textarea', 'number', 'date' ), true ) ) {
			$value = isset( $advanced_option->optionitem_value ) ? trim( preg_replace( '/\s+/u', ' ', (string) $advanced_option->optionitem_value ) ) : '';
			$label = isset( $advanced_option->option_label ) ? (string) $advanced_option->option_label : '';
			if ( '' !== $label && function_exists( 'wp_easycart_language' ) ) {
				$label = wp_easycart_language()->convert_text( $label );
			}
			$label = trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) );
			$name  = ( '' === $value ) ? '' : ( ( '' !== $label ) ? $label . ': ' . $value : $value );
		}
		$name = (string) apply_filters( 'wp_easycart_square_order_modifier_name', $name, $advanced_option );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $name, 0, 255, 'UTF-8' );
		}
		return substr( $name, 0, 255 );
	}

	function get_order_data( ){
		$location_id = $this->payment_location_id();

		/* Get Shipping Label */
		$shipping_method = "";
		if( !get_option( 'ec_option_use_shipping' ) ){
			$shipping_method = "";

		}else if( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "free" ){
			$shipping_method = wp_easycart_language( )->get_text( "cart_estimate_shipping", "cart_estimate_shipping_free" );

		}else if( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "promo_free" ){
			$promotion = new ec_promotion( );
			$shipping_method = $promotion->get_free_shipping_promo_label( $this->cart );

		}else if( $this->cart->shipping_subtotal <= 0 ){
			$shipping_method = "";

		}else if( $this->shipping->shipping_method == "fraktjakt" ){
			$shipping_method = $this->shipping->get_selected_shipping_method( );

		}else if( $GLOBALS['ec_cart_data']->cart_data->shipping_method != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_method != "standard" ){
			$db = new ec_db( );
			$shipping_method = $db::get_shipping_method_name( $GLOBALS['ec_cart_data']->cart_data->shipping_method );

		}else if( ( $this->shipping->shipping_method == "price" || $this->shipping->shipping_method == "weight" ) && $GLOBALS['ec_cart_data']->cart_data->expedited_shipping != "" ){
			$shipping_method = wp_easycart_language( )->get_text( "cart_estimate_shipping", "cart_estimate_shipping_express" );

		}else{
			$shipping_method = wp_easycart_language( )->get_text( "cart_estimate_shipping", "cart_estimate_shipping_standard" );

		}

		// Check for NULL rate in poor setups
		if( !$shipping_method ){
			$shipping_method = "";
		}

		/* Tax Items */
		$tax_items = $this->tax->get_square_tax_rates( $this->cart->taxable_subtotal, $this->cart->vat_subtotal, ( ( 0 != $this->cart->taxable_subtotal - $this->order_totals->discount_total ) ? ( $this->order_totals->tax_total / ( $this->cart->taxable_subtotal - $this->order_totals->discount_total ) ) : 0 ) );

		/* Line Items */
		$line_items = array( );
		for( $i=0; $i<count( $this->cart->cart ); $i++ ){
			$line_item = array(
				'quantity'          => (string) $this->cart->cart[$i]->quantity,
				'base_price_money'  => array(
					'amount'        => (int) number_format( $this->cart->cart[$i]->unit_price * 100, 0, '', '' ),
					'currency'      => (string) get_option( 'ec_option_square_currency' )
				),
				'name'              => (string) $this->cart->cart[$i]->title,
				'applied_taxes'     => array( )
			);

			for( $j=0; $j<count( $tax_items ); $j++ ){
				if( $tax_items[$j][3] == 'tax' && $this->cart->cart[$i]->is_taxable ){
					$line_item['applied_taxes'][] = array(
						'tax_uid'   => (string) 'tax-'.$j
					);

				}else if( $tax_items[$j][3] == 'vat' && $this->cart->cart[$i]->vat_enabled ){
					$line_item['applied_taxes'][] = array(
						'tax_uid'   => (string) 'tax-'.$j
					);

				}

			}

			$line_item['modifiers'] = array( );

			if( $this->cart->cart[$i]->optionitem1_id || $this->cart->cart[$i]->optionitem2_id || $this->cart->cart[$i]->optionitem3_id || $this->cart->cart[$i]->optionitem4_id || $this->cart->cart[$i]->optionitem5_id ){

				if( $this->cart->cart[$i]->optionitem1_id ){
					$line_item['modifiers'][]  = array(
						'base_price_money'      => array(
							'amount'            => (int) 0,
							'currency'          => (string) get_option( 'ec_option_square_currency' )
						),
						'name'                  => (string) $this->cart->cart[$i]->optionitem1_name
					);
				}

				if( $this->cart->cart[$i]->optionitem2_id ){
					$line_item['modifiers'][]  = array(
						'base_price_money'      => array(
							'amount'            => (int) 0,
							'currency'          => (string) get_option( 'ec_option_square_currency' )
						),
						'name'                  => (string) $this->cart->cart[$i]->optionitem2_name
					);
				}

				if( $this->cart->cart[$i]->optionitem3_id ){
					$line_item['modifiers'][]  = array(
						'base_price_money'      => array(
							'amount'            => (int) 0,
							'currency'          => (string) get_option( 'ec_option_square_currency' )
						),
						'name'                  => (string) $this->cart->cart[$i]->optionitem3_name
					);
				}

				if( $this->cart->cart[$i]->optionitem4_id ){
					$line_item['modifiers'][]  = array(
						'base_price_money'      => array(
							'amount'            => (int) 0,
							'currency'          => (string) get_option( 'ec_option_square_currency' )
						),
						'name'                  => (string) $this->cart->cart[$i]->optionitem4_name
					);
				}

				if( $this->cart->cart[$i]->optionitem5_id ){
					$line_item['modifiers'][]  = array(
						'base_price_money'      => array(
							'amount'            => (int) 0,
							'currency'          => (string) get_option( 'ec_option_square_currency' )
						),
						'name'                  => (string) $this->cart->cart[$i]->optionitem5_name
					);
				}

			}

			if( ( $this->cart->cart[$i]->use_advanced_optionset || $this->cart->cart[$i]->use_both_option_types ) && count( $this->cart->cart[$i]->advanced_options ) > 0 ){

				foreach( $this->cart->cart[$i]->advanced_options as $advanced_option ){
					/* 6.0.6: a text box ( a name to print … ) reaches Square as "Label: what the customer typed", one left empty not at all;
					 * before, Square's order showed the box's hidden choice and never the customer's words. */
					$modifier_name = self::order_modifier_name( $advanced_option );
					if ( '' !== $modifier_name ) {
						$line_item['modifiers'][]  = array(
							'base_price_money'      => array(
								'amount'            => (int) 0,
								'currency'          => (string) get_option( 'ec_option_square_currency' )
							),
							'name'                  => $modifier_name
						);
					}

					if( $advanced_option->optionitem_price_onetime != 0 ){
						$line_item_modifier = array(
							'quantity'          => '1',
							'base_price_money'  => array(
								'amount'        => (int) number_format( $advanced_option->optionitem_price_onetime * 100, 0, '', '' ),
								'currency'      => (string) get_option( 'ec_option_square_currency' )
							),
							'name'              => ( '' !== $modifier_name ) ? $modifier_name : (string) $advanced_option->optionitem_name,
							'applied_taxes'     => $line_item['applied_taxes']
						);
						$line_items[]           =  $line_item_modifier;
					}
				}

			}

			$line_items[]           = $line_item;
		}

		$fee_items = $this->tax->get_square_service_charges();
		foreach ( $fee_items as $fee_item ) {
			$line_items[]  = array(
				'quantity' => '1',
				'base_price_money' => array(
					'amount' => (int) number_format( $fee_item[1] * 100, 0, '', '' ),
					'currency' => (string) get_option( 'ec_option_square_currency' )
				),
				'name' => (string) $fee_item[0],
			);
		}

		$json_arr = array( 	
			"idempotency_key"		    => uniqid( ),
			"order"                     => array(
				'location_id'           => $location_id,
				'line_items'            => $line_items,
				'reference_id'          => (string) $this->order_id,
				'fulfillments'          => array(
					array(
						'shipment_details'  => array(
							'recipient'     => array(
								'address'       => array(
									'address_line_1'	=> (string) $this->user->shipping->address_line_1,
									'address_line_2'	=> (string) $this->user->shipping->address_line_2,
									'locality'			=> (string) $this->user->shipping->city,
									'administrative_district_level_1'	=> (string) $this->user->shipping->state,
									'postal_code'		=> (string) $this->user->shipping->zip,
									'country'			=> strtoupper( (string) $this->user->shipping->country )
								),
								'display_name'  => (string) $this->user->shipping->first_name . ' ' . $this->user->shipping->last_name,
								'email_address' => (string) $this->user->email,
								'phone_number'  => (string) $this->user->shipping->phone
							),
							'shipping_note' => $shipping_method
						),
						'type'              => 'SHIPMENT',
						'state'             => 'PROPOSED'
					)
				)
			)
		);

		$service_charges = array( );

		if( $this->order_totals->shipping_total > 0 ){
			$service_charge = array(
				'amount_money'  => array(
					'amount'        => (int) number_format( $this->order_totals->shipping_total * 100, 0, '', '' ),
					'currency'      => (string) get_option( 'ec_option_square_currency' )
				),
				'name'              => (string) wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ),
				'calculation_phase' => 'SUBTOTAL_PHASE',
				'applied_taxes'     => array(),
				'taxable'           => (bool) ( ! get_option( 'ec_option_no_vat_on_shipping' ) || get_option( 'ec_option_collect_tax_on_shipping' ) )
			);
			if ( ! get_option( 'ec_option_no_vat_on_shipping' ) ){
				$this->cart->vat_subtotal += $this->order_totals->shipping_total;
				for ( $j = 0; $j < count( $tax_items ); $j++ ) {
					if ( 'vat' == $tax_items[ $j ][3] ) {
						$service_charge['applied_taxes'][] = array(
							'tax_uid' => (string) 'tax-' . $j
						);
					}
				}
			}
			if ( get_option( 'ec_option_collect_tax_on_shipping' ) ) {
				for( $j = 0; $j < count( $tax_items ); $j++ ) {
					if ( 'vat' != $tax_items[ $j ][3] ) {
						$service_charge['applied_taxes'][] = array(
							'tax_uid' => (string) 'tax-' . $j
						);
					}
				}
			}
			$service_charges[] = $service_charge;
		}

		if( $this->order_totals->tip_total > 0 ){
			$tip_charge = array(
				'amount_money'  => array(
					'amount'        => (int) number_format( $this->order_totals->tip_total * 100, 0, '', '' ),
					'currency'      => (string) get_option( 'ec_option_square_currency' )
				),
				'name'              => (string) wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tip' ),
				'calculation_phase' => (string)'TOTAL_PHASE',
				'taxable'           => (bool) false
			);
			$service_charges[] = $tip_charge;
		}

		if( count( $service_charges ) ){
			$json_arr['order']['service_charges'] = $service_charges;
		}

		$giftcard_cents = ( is_object( $this->discount ) && isset( $this->discount->giftcard_discount ) ) ? (int) round( (float) $this->discount->giftcard_discount * 100 ) : 0;
		$discount_cents = (int) round( (float) $this->order_totals->discount_total * 100 );
		if ( $giftcard_cents > 0 && $giftcard_cents <= $discount_cents ) {
			/* 6.0.4: the gift card's share is its own line ( "Gift Card" ), so Square shows what the gift card paid apart from the
			   discounts. The card payment still matches the order's total: both lines come off it. */
			$json_arr['order']['discounts'] = array();
			if ( $discount_cents > $giftcard_cents ) {
				$json_arr['order']['discounts'][] = array(
					'name'         => wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_discounts' ),
					'type'         => 'FIXED_AMOUNT',
					'amount_money' => array(
						'amount'   => $discount_cents - $giftcard_cents,
						'currency' => (string) get_option( 'ec_option_square_currency' ),
					),
					'scope'        => 'ORDER',
				);
			}
			$json_arr['order']['discounts'][] = array(
				'name'         => wp_easycart_language()->get_text( 'cart_coupons', 'cart_gift_card_title' ),
				'type'         => 'FIXED_AMOUNT',
				'amount_money' => array(
					'amount'   => $giftcard_cents,
					'currency' => (string) get_option( 'ec_option_square_currency' ),
				),
				'scope'        => 'ORDER',
			);
		} else if( $this->order_totals->discount_total > 0 ){
			$json_arr['order']['discounts'] = array(
				array(
					'name' => wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_discounts' ),
					'type' => 'FIXED_AMOUNT',
					'amount_money'      => array(
						'amount'        => $this->order_totals->discount_total * 100,
						'currency'      => (string) get_option( 'ec_option_square_currency' )
					),
					'scope' => 'ORDER',
				)
			);
		}

		$shipping_taxable_amount = ( get_option( 'ec_option_collect_tax_on_shipping' ) ) ? (int) number_format( $this->order_totals->shipping_total * 100, 0, '', '' ) : 0;
		if( count( $tax_items ) ){
			$taxcount=0;
			$json_arr['order']['taxes']         = array( );
			foreach( $tax_items as $tax_item ){
				$json_arr['order']['taxes'][]   = array(
					'applied_money'             => array(
						'amount'                => ( $tax_item[3] == 'tax' ) ? (int) ( ( $this->cart->taxable_subtotal * 100 ) + $shipping_taxable_amount ) : (int) ( $this->cart->vat_subtotal * 100 ),
						'currency'              => (string) get_option( 'ec_option_square_currency' ),
					),
					'name'                      => (string) $tax_item[0],
					'percentage'                => (string) $tax_item[1],
					'scope'                     => 'LINE_ITEM',
					'type'                      => (string) $tax_item[2],
					'uid'                       => (string) 'tax-'.$taxcount
				);
				$taxcount++;
			}

		}

		return $json_arr;
	}

	function process_order_response( $response ){

		$response_arr = json_decode( $response );

		// Check for errors
		if( ! is_object( $response_arr ) || ! isset( $response_arr->order->total_money->amount ) ){
			return false; /* 6.0.4: no answer, or not an order */

		}else if( isset( $response_arr->errors ) && count( $response_arr->errors ) > 0 ){
			return false;

		// Check for problems between totals
		}else if( $response_arr->order->total_money->amount != (int) number_format( $this->order_totals->grand_total * 100, 0, "", "" ) ){
			return false;

		// Success, send back order id
		}else{
			return $response_arr->order->id;

		}

	}

	/**
	 * The location saved for the mode the store runs in, else the account's first active one, saved for next time ( '' when
	 * none is saved and Square does not answer ). 6.0.4: a saved '0' counts as none ( saved_location_id() ), and a saved
	 * location is answered as it is ( this asked Square every time and answered its first location, whichever was saved ).
	 *
	 * @return string
	 */
	function get_location_id( ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = self::saved_location_id();
		if ( '' !== $location_id ) {
			return $location_id;
		}

		$headr = array(
			'Accept' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations" : "https://connect.squareup.com/v2/locations";

		/* 6.0.2: request the locations URL ( this asked an undefined $gateway_url ), and answer '' when Square answers no
		 * location ( no account connected, a network error ): reading the body of a WP_Error was a fatal error, hourly,
		 * through the product sync. */
		if ( '' === (string) $access_token ) {
			return (string) $location_id;
		}
		$request = new WP_Http;
		$response = $request->request( 
			$url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 30
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			return (string) $location_id;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Location Response", print_r( $response, true ) );
		}

		$response_arr = json_decode( wp_remote_retrieve_body( $response ) );
		$first        = ( is_object( $response_arr ) && isset( $response_arr->locations ) && is_array( $response_arr->locations ) ) ? self::first_location( $response_arr->locations ) : null;
		if ( ! $first ) {
			return (string) $location_id;
		}

		update_option( get_option( 'ec_option_square_is_sandbox' ) ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id', (string) $first->id );

		return (string) $first->id;
	}

	function set_currency( ){
		$locations = $this->get_locations( );
		if( count( $locations ) > 0 ){
			$found = false;
			for( $i=0; $i<count( $locations ); $i++ ){
				/* 6.0.4: the location of the mode in use ( a sandbox store compared its sandbox locations with the live one ), and
				   its country too: Apple Pay and Google Pay's sheet needs it, and "Your default Square location" saved none. */
				if( $locations[$i]->id == self::saved_location_id() ){
					$found = true;
					update_option( 'ec_option_square_currency', $locations[$i]->currency );
					/* 6.0.5: the country is saved by get_locations() ( save_location_country() ) */
				}
			}
			if( !$found ){
				update_option( 'ec_option_square_currency', $locations[0]->currency );
			}
		}else if ( '' === (string) get_option( 'ec_option_square_currency' ) ) {
			/* 6.0.5: only when none is saved. Square not answering ( a network error, no token yet ) used to set a store
			   that sells in pounds or euros to USD. */
			update_option( 'ec_option_square_currency', 'USD' );
		}
	}

	/**
	 * The connected account's locations ( array() when Square does not answer ). 6.0.4: when the location saved for the mode is
	 * none ( '' or '0' ) or not one of them ( saved for another Square account before a reconnect ), the first active location
	 * is saved in its place, so the Square panel shows the location that takes the payments and its save never posts '0'.
	 *
	 * @return array
	 */
	function get_locations( ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = self::saved_location_id();

		if ( '' == $access_token ) {
			return array();
		}

		$headr = array(
			'Accept' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations" : "https://connect.squareup.com/v2/locations";

		$request = new WP_Http;
		$response = $request->request( 
			$url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 30
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			return array( );
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Locations Response", print_r( $response, true ) );
		}

		$response_arr = json_decode( $response['body'] );
		$locations    = ( is_object( $response_arr ) && isset( $response_arr->locations ) && is_array( $response_arr->locations ) ) ? $response_arr->locations : array();
		$first        = self::first_location( $locations );

		if ( $first ) {
			$listed = false;
			foreach ( $locations as $location ) {
				if ( is_object( $location ) && isset( $location->id ) && (string) $location->id === $location_id ) {
					$listed = true;
				}
			}
			if ( ! $listed ) {
				update_option( get_option( 'ec_option_square_is_sandbox' ) ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id', (string) $first->id );
			}
			self::save_location_country( $locations ); /* 6.0.5: the wallets' country follows the location */
		}
		if( count( $locations ) > 0 && isset( $locations[0]->merchant_id ) ){
			if( get_option( 'ec_option_square_is_sandbox' ) ){
				update_option( 'ec_option_square_sandbox_merchant_id', $locations[0]->merchant_id );
			}else{
				update_option( 'ec_option_square_merchant_id', $locations[0]->merchant_id );
			}
		}

		return $locations;
	}

	function refund_charge( $transaction_id, $refund_amount ){
		$this->refund_error = '';

		if( get_option( 'ec_option_square_application_id' ) == '' ){
			$this->renew_token( );
		}

		$ids = json_decode( (string) $transaction_id );

		// V2
		if( is_object( $ids ) && isset( $ids->payment_id ) && '' !== (string) $ids->payment_id ){
			return $this->refund_charge_payment( $ids->payment_id, $refund_amount );
		}

		/* 6.0.4: an order that holds the Square payment id itself, not the JSON checkout saves. */
		if( ! is_object( $ids ) && preg_match( '/^[A-Za-z0-9_-]{8,}$/', trim( (string) $transaction_id ) ) ){
			return $this->refund_charge_payment( trim( (string) $transaction_id ), $refund_amount );
		}

		// V1 ( orders paid through Square's Transactions API )
		if( ! is_object( $ids ) || empty( $ids->transaction_id ) || empty( $ids->tender_id ) ){
			$this->refund_error = __( 'This order has no Square payment to refund here ( its payment details are missing ). Refund it in your Square Dashboard.', 'wp-easycart' );
			$this->mysqli->insert_response( 0, 1, "Square Refund: no payment", (string) $transaction_id );
			return false;
		}
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		/* 6.0.4: the location was never set here ( the address had no location in it ). */
		$location_id = $this->payment_location_id();
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/locations/" . rawurlencode( (string) $location_id ) . "/transactions/" . rawurlencode( (string) $ids->transaction_id ) . "/refund" : "https://connect.squareup.com/v2/locations/" . rawurlencode( (string) $location_id ) . "/transactions/" . rawurlencode( (string) $ids->transaction_id ) . "/refund";
		$gateway_data = array( 	"idempotency_key"	=> uniqid( ),
								"tender_id"			=> $ids->tender_id,
								"amount_money"		=> array(
									"amount"			=> (int) number_format( $refund_amount * 100, 0, "", "" ),
									"currency"			=> get_option( 'ec_option_square_currency' )
								)
						);

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request(
			$gateway_url,
			array(
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 30
			)
		);
		return $this->refund_answer( $response, "Square Refund Response" );
	}

	function refund_charge_payment( $payment_id, $refund_amount ){
		$this->refund_error = '';
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/refunds" : "https://connect.squareup.com/v2/refunds";
		$gateway_data = array( 	"idempotency_key"	=> uniqid( ),
								"payment_id"			=> $payment_id,
								"amount_money"		=> array(
									"amount"			=> (int) number_format( $refund_amount * 100, 0, "", "" ),
									"currency"			=> get_option( 'ec_option_square_currency' )
								)
						);

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request(
			$gateway_url,
			array(
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 30
			)
		);
		return $this->refund_answer( $response, "Square Refund Payment Response" );
	}

	/**
	 * Read a refund request's answer: true when Square refunded, else false with the reason in $refund_error. Before 6.0.4 a
	 * request that never reached Square was a fatal error ( its body was read anyway ), and Square's reason for refusing was
	 * only in the gateway log, so the refund drawer could only say the gateway declined.
	 *
	 * @since 6.0.4
	 * @param array|WP_Error $response WP_Http::request()'s answer.
	 * @param string         $log_title The gateway log entry's title.
	 * @return bool
	 */
	private function refund_answer( $response, $log_title ) {
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE CURL ERROR", $response->get_error_message( ) );
			/* translators: %s: the connection error, e.g. "cURL error 28: Operation timed out". */
			$this->refund_error = sprintf( __( 'Square could not be reached ( %s ), so nothing was refunded. Please try again in a moment.', 'wp-easycart' ), wp_strip_all_tags( $response->get_error_message() ) );
			return false;
		}
		$this->mysqli->insert_response( 0, 0, $log_title, print_r( $response, true ) );

		$response_arr = json_decode( isset( $response['body'] ) ? (string) $response['body'] : '' );
		if( is_object( $response_arr ) && isset( $response_arr->errors ) && is_array( $response_arr->errors ) && count( $response_arr->errors ) > 0 ){
			$error  = $response_arr->errors[0];
			$code   = ( is_object( $error ) && isset( $error->code ) ) ? (string) $error->code : '';
			$detail = ( is_object( $error ) && isset( $error->detail ) && '' !== (string) $error->detail ) ? (string) $error->detail : $code;
			/* translators: %s: Square's own reason, e.g. "The requested refund amount exceeds the amount available to refund." */
			$this->refund_error = sprintf( __( 'Square did not refund this payment: %s', 'wp-easycart' ), trim( wp_strip_all_tags( $detail ) . ( '' !== $code && $code !== $detail ? ' ( ' . $code . ' )' : '' ) ) );
			if( in_array( $code, array( 'UNAUTHORIZED', 'ACCESS_TOKEN_EXPIRED', 'ACCESS_TOKEN_REVOKED', 'INSUFFICIENT_SCOPES', 'FORBIDDEN' ), true ) ){
				$this->refund_error .= ' ' . __( 'Reconnect Square in Settings › Payments, then try again.', 'wp-easycart' );
			}
			return false;
		}
		if( ! is_object( $response_arr ) ){
			$status = (int) wp_remote_retrieve_response_code( $response );
			/* translators: %d: HTTP status code. */
			$this->refund_error = sprintf( __( 'Square answered in a way WP EasyCart could not read ( HTTP %d ), so the refund is not confirmed. Check the payment in your Square Dashboard before trying again.', 'wp-easycart' ), $status );
			return false;
		}
		/* A refund Square turned down without an error ( RefundPayment answers the refund with its status ). */
		if( isset( $response_arr->refund->status ) && in_array( strtoupper( (string) $response_arr->refund->status ), array( 'REJECTED', 'FAILED' ), true ) ){
			/* translators: %s: the refund's status in Square, e.g. "rejected". */
			$this->refund_error = sprintf( __( 'Square did not refund this payment ( the refund was %s ). Check the payment in your Square Dashboard.', 'wp-easycart' ), strtolower( (string) $response_arr->refund->status ) );
			return false;
		}
		return true;
	}

	/**
	 * Renew the access token of the account in use.
	 *
	 * @return bool Whether Square gave a new access token ( 6.0.8; nothing read the answer before ).
	 */
	function renew_token( ){

		$renewed = false;
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_location_id' ) : get_option( 'ec_option_square_location_id' );
		$refresh_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_refresh_token' ) : get_option( 'ec_option_square_refresh_token' );

		/* 6.0.4: WP EasyCart Connect's /square-v3/ takes the token in a POST body ( wp_easycart_square_relay ); the older
		   /square-v2/ and /square-sandbox/ scripts took it in the address, and are only asked while /square-v3/ is missing. */
		$response = wp_easycart_square_relay::refresh( (bool) get_option( 'ec_option_square_is_sandbox' ), (string) $refresh_token, (string) $access_token );
		/* 6.0.4: the log keeps what came back, never a token ( the whole answer held both tokens, and its address the one sent ). */
		if( is_wp_error( $response ) ){
			$message = $response->get_error_message();
			$this->mysqli->insert_response( 0, 1, 'SQUARE RENEW TOKEN ERROR', class_exists( 'ec_logs' ) ? ec_logs::scrub_tokens( $message ) : preg_replace( '/(_token=)[^&\s]+/i', '$1REDACTED', $message ) );
		}else{
			$status = (int) wp_remote_retrieve_response_code( $response );
			$this->mysqli->insert_response( 0, ( $status >= 200 && $status < 300 ) ? 0 : 1, 'Square Renew Token Response', class_exists( 'ec_logs' ) ? ec_logs::token_answer( $status, isset( $response['body'] ) ? $response['body'] : '' ) : '{"status":' . $status . '}' );

			$response_obj = json_decode( $response['body'] );

			if( isset( $response_obj->access_token ) && $response_obj->access_token && strlen( $response_obj->access_token ) > 0 ){
				$access_token = preg_replace( "/[^A-Za-z0-9 \-\._\~\+\/]/", '', $response_obj->access_token );
				( get_option( 'ec_option_square_is_sandbox' ) ) ? update_option( 'ec_option_square_sandbox_access_token', $access_token ) : update_option( 'ec_option_square_access_token', $access_token );
				$renewed = '' !== $access_token;
			}

			if( isset( $response_obj->expires_at ) && $response_obj->expires_at && strlen( $response_obj->expires_at ) > 0 ){
				$expires = preg_replace( "/[^A-Za-z0-9 \:\-]/", '', $response_obj->expires_at );
				( get_option( 'ec_option_square_is_sandbox' ) ) ? update_option( 'ec_option_square_sandbox_token_expires', $expires ) : update_option( 'ec_option_square_token_expires', $expires );
			}

			if( isset( $response_obj->refresh_token ) && $response_obj->refresh_token && strlen( $response_obj->refresh_token ) > 0 ){
				$refresh_token = preg_replace( "/[^A-Za-z0-9 \-\._\~\+\/]/", '', $response_obj->refresh_token );
				( get_option( 'ec_option_square_is_sandbox' ) ) ? update_option( 'ec_option_square_sandbox_refresh_token', $refresh_token ) : update_option( 'ec_option_square_refresh_token', $refresh_token );
			}
		}
		return $renewed;
	}

	function get_modifiers( $cursor = false, $depth = 0 ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/search" : "https://connect.squareup.com/v2/catalog/search";

		$gateway_data = array(
			'object_types'  => array( 'MODIFIER' ),
			'limit'         => 5
		);
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Modifiers CURL ERROR", $response->get_error_message( ) );
			$response = 'error';
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Modifiers Response", print_r( $response, true ) );
		}

		if( $response == 'error' && $depth < 5 ){
			sleep(3);
			return $this->get_modifiers( $cursor, $depth+1 );
		}else if( $response == 'error' ){
			return false;
		}

		return json_decode( $response['body'] );

	}

	function get_modifier_items( $cursor = false, $depth = 0 ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/search" : "https://connect.squareup.com/v2/catalog/search";

		$gateway_data = array(
			'object_types'  => array( 'MODIFIER_LIST' ),
			'limit'         => 5
		);
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Modifier List CURL ERROR", $response->get_error_message( ) );
			$response = 'error';
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Modifier List Response", print_r( $response, true ) );
		}

		if( $response == 'error' && $depth < 5 ){
			sleep(3);
			return $this->get_modifier_items( $cursor, $depth+1 );
		}else if( $response == 'error' ){
			return false;
		}

		return json_decode( $response['body'] );

	}

	function get_catalog( $cursor = false, $depth = 0, $types = array( 'ITEM', 'CATEGORY' ), $limit = 5 ){

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/search" : "https://connect.squareup.com/v2/catalog/search";

		$gateway_data = array(
			'object_types'  => $types,
			'limit'         => $limit
		);
		/* 6.0.6: items come with the modifier lists they use ( related_objects ), so a sync brings each list up to date. */
		if ( in_array( 'ITEM', (array) $types, true ) ) {
			$gateway_data['include_related_objects'] = true;
		}
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2024-02-22'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Catalog CURL ERROR", $response->get_error_message( ) );
			$response = 'error';
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Catalog Response", print_r( $response, true ) );
		}

		if( $response == 'error' && $depth < 5 ){
			sleep(3);
			return $this->get_catalog( $cursor, $depth + 1, $types, $limit );
		}else if( $response == 'error' ){
			return false;
		}

		$catalog = json_decode( $response['body'] );
		if ( is_object( $catalog ) && isset( $catalog->related_objects ) ) {
			$this->remember_modifier_lists( $catalog->related_objects );
		}
		return $catalog;

	}

	function insert_option( $object, $sync = true, $skip_existing = false ){
		/* 6.0.6: an answer without a modifier list ( Square did not answer, or the id is gone ) changes nothing. */
		if ( ! is_object( $object ) || empty( $object->id ) || ! isset( $object->modifier_list_data ) || ! is_object( $object->modifier_list_data ) ) {
			return array( 'error' => 'option-missing' );
		}
		if ( $this->allowed_at_location( $object ) && empty( $object->is_deleted ) ){
			global $wpdb;
			/* 6.0.3: looked up always ( with "Update items already imported" off, a run made everything again ); found = skipped unless updating. */
			$option = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_option WHERE square_id = %s", $object->id ) );
			if( $option ){
				if( $skip_existing || ! $sync ){
					return array( 'success' => 'option-skipped' );
				}
				return $this->update_option( $object, $option, $sync );
			}

			$option_name = ( isset( $object->modifier_list_data->name ) ) ? $object->modifier_list_data->name : '';

			/* 6.0.6: a text modifier ( Square's "Text modifier", e.g. a name to print on a shirt ) is a text box. Square sends no
			 * modifiers for one, so before 6.0.6 it arrived as an empty drop down the product page never drew. */
			if ( self::is_text_modifier_list( $object ) ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO ec_option( option_name, option_label, option_type, option_required, option_meta, square_id ) VALUES( %s, %s, 'text', %d, %s, %s )", $option_name . ' Modifier', $option_name, self::text_modifier_required( $object ), maybe_serialize( self::text_modifier_meta( $object ) ), $object->id ) );
				$this->save_text_modifier_item( $object, (int) $wpdb->insert_id );
				return array( 'success' => 'option-inserted' );
			}

			$selection_type = ( isset( $object->modifier_list_data->selection_type ) ) ? $object->modifier_list_data->selection_type : 'SINGLE';
			$option_type = 'combo';
			if( $selection_type == 'MULTIPLE' ){
				// Some day handle this?
			}

			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_option( option_name, option_label, option_type, square_id ) VALUES( %s, %s, %s, %s )", $option_name . " Variation", $option_name, $option_type, $object->id ) );
			$option_id = $wpdb->insert_id;
			foreach( self::list_modifiers( $object ) as $modifier ){
				$this->insert_option_item( $modifier, $option_id, $sync, $skip_existing );
			}

			return array( 'success' => 'option-inserted' );
		}
	}

	/**
	 * Whether a Square modifier list is a text modifier ( modifier_type TEXT ): the customer types a value, up to max_length
	 * characters, which text_required says they must fill in. Every other list ( LIST, or no modifier_type ) has modifiers.
	 *
	 * @since 6.0.6
	 * @param object $object A MODIFIER_LIST catalog object.
	 * @return bool
	 */
	public static function is_text_modifier_list( $object ) {
		return is_object( $object ) && isset( $object->modifier_list_data->modifier_type ) && 'TEXT' === strtoupper( (string) $object->modifier_list_data->modifier_type );
	}

	/**
	 * A list's modifiers ( none for a text modifier, or an answer without them ).
	 *
	 * @since 6.0.6
	 * @param object $object A MODIFIER_LIST catalog object.
	 * @return array
	 */
	public static function list_modifiers( $object ) {
		if ( ! is_object( $object ) || ! isset( $object->modifier_list_data->modifiers ) || ! is_array( $object->modifier_list_data->modifiers ) ) {
			return array();
		}
		$modifiers = array();
		foreach ( $object->modifier_list_data->modifiers as $modifier ) {
			if ( is_object( $modifier ) && ! empty( $modifier->id ) && isset( $modifier->modifier_data ) && is_object( $modifier->modifier_data ) ) {
				$modifiers[] = $modifier;
			}
		}
		return $modifiers;
	}

	/**
	 * Whether the customer must fill in a text modifier ( Square's text_required, off unless set ).
	 *
	 * @since 6.0.6
	 * @param object $object A MODIFIER_LIST catalog object.
	 * @return int 1 | 0, ec_option.option_required.
	 */
	public static function text_modifier_required( $object ) {
		return ( isset( $object->modifier_list_data->text_required ) && $object->modifier_list_data->text_required ) ? 1 : 0;
	}

	/**
	 * A text box's option_meta for a Square text modifier: the keys the option editor saves, with Square's character limit
	 * ( max_length ) as the box's. A box already saved keeps everything else the store set on it ( placeholder, letter case ).
	 *
	 * @since 6.0.6
	 * @param object $object   A MODIFIER_LIST catalog object.
	 * @param mixed  $existing The option's option_meta as saved, if it has one.
	 * @return array
	 */
	public static function text_modifier_meta( $object, $existing = null ) {
		$meta = array(
			'min'          => '',
			'max'          => '',
			'min_length'   => '',
			'max_length'   => '',
			'step'         => '',
			'url_var'      => '',
			'swatch_size'  => 30,
			'text_case'    => 'none',
			'text_allowed' => 'any',
			'placeholder'  => '',
		);
		$saved = is_string( $existing ) ? maybe_unserialize( $existing ) : $existing;
		if ( is_array( $saved ) ) {
			$meta = array_merge( $meta, $saved );
		}
		$max                = isset( $object->modifier_list_data->max_length ) ? (int) $object->modifier_list_data->max_length : 0;
		$meta['max_length'] = ( $max > 0 ) ? (string) $max : '';
		return $meta;
	}

	/**
	 * The one hidden choice a text box keeps ( the product page and the cart read the box through it, as for a text box made in
	 * the option editor ), named for the list, priced 0. Its Square id is the list's with ":text", since Square has no modifier
	 * for it. Any other choice the option had ( a list turned into a text modifier, or the empty drop down 6.0.5 made ) goes.
	 *
	 * @since 6.0.6
	 * @param object $object    A MODIFIER_LIST catalog object.
	 * @param int    $option_id The option.
	 */
	private function save_text_modifier_item( $object, $option_id ) {
		global $wpdb;
		if ( $option_id <= 0 ) {
			return;
		}
		$name   = isset( $object->modifier_list_data->name ) ? (string) $object->modifier_list_data->name : '';
		$items  = $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', $option_id ) );
		$square = $object->id . ':text';
		if ( count( $items ) ) {
			$keep = (int) array_shift( $items );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitem SET optionitem_name = %s, optionitem_price = 0, optionitem_initially_selected = 0, optionitem_order = 1, square_id = %s WHERE optionitem_id = %d', $name, $square, $keep ) );
			foreach ( $items as $item_id ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitem WHERE optionitem_id = %d', $item_id ) );
			}
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_optionitem( optionitem_name, optionitem_price, optionitem_initially_selected, optionitem_order, option_id, square_id ) VALUES( %s, 0, 0, 1, %d, %s )', $name, $option_id, $square ) );
		}
	}

	function insert_basic_option( $object, $sync = true ){
		if( $this->allowed_at_location( $object ) && ! $object->is_deleted ){
			global $wpdb;
			if( $sync ){
				$option = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_option WHERE square_id = %s", $object->id ) );
				if( $option ){
					return $this->update_basic_option( $object, $option, $sync );
				}
			}

			$option_name = ( isset( $object->item_option_data->name ) ) ? $object->item_option_data->name : '';
			$selection_type = ( isset( $object->item_option_data->selection_type ) ) ? $object->item_option_data->selection_type : 'SINGLE';
			$option_type = 'basic-combo';
			if( $selection_type == 'MULTIPLE' ){
				// Some day handle this?
			}

			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_option( option_name, option_label, option_type, square_id ) VALUES( %s, %s, %s, %s )", $option_name . " Variation", $option_name, $option_type, $object->id ) );
			$option_id = $wpdb->insert_id;
			foreach( $object->item_option_data->values as $item_option ){
				$this->insert_basic_option_item( $item_option, $option_id, $sync );
			}

			return $option_id;
		}
	}

	function insert_basic_option_variants( $object, $sync = true ){
		if ( ! isset( $object->item_data ) || !isset( $object->item_data->variations ) || count( $object->item_data->variations ) <= 1 ) {
			return 0;
		}

		global $wpdb;
		if( $this->allowed_at_location( $object ) && ! $object->is_deleted ){

			$option = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_option WHERE square_id = %s", $object->id ) );
			if ( $option ) {
				return $this->update_basic_option_variations( $object, $option, $sync );
			}

			$option_name = ( isset( $object->item_data->name ) ) ? $object->item_data->name : '';
			$selection_type = ( isset( $object->item_data->selection_type ) ) ? $object->item_data->selection_type : 'SINGLE';
			$option_type = 'basic-combo';
			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_option( option_name, option_label, option_type, square_id ) VALUES( %s, %s, %s, %s )", $option_name . " Variation", $option_name, $option_type, $object->id ) );
			$option_id = $wpdb->insert_id;

			for ( $i=0; $i < count( $object->item_data->variations ); $i++ ) {
				$optionitem = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_optionitem WHERE square_id = %s", $object->item_data->variations[$i]->id ) );
				$optionitem_name = $object->item_data->variations[$i]->item_variation_data->name;
				$optionitem_square_id = $object->item_data->variations[$i]->id;
				$initially_selected = false;
				$sort_order = isset( $object->item_data->variations[$i]->item_variation_data->ordinal ) ? (int) $object->item_data->variations[$i]->item_variation_data->ordinal : $i;
				$wpdb->query( $wpdb->prepare( "INSERT INTO ec_optionitem( optionitem_name, optionitem_price, optionitem_initially_selected, optionitem_order, option_id, square_id ) VALUES( %s, 0, %d, %d, %d, %s )", $optionitem_name, $initially_selected, $sort_order, $option_id, $optionitem_square_id ) );
			}

			return $option_id;
		} else {
			return 0;
		}
	}

	function insert_basic_option_item_images( $object, $option_id_1, $product_id ) {
		if ( ! isset( $object->item_data ) || !isset( $object->item_data->variations ) || count( $object->item_data->variations ) <= 1 ) {
			return 0;
		}

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
		$optionitem_images_enabled = false;
		$optionitem_used_ids = array();
		for ( $i=0; $i < count( $object->item_data->variations ); $i++ ) {
			if ( isset( $object->item_data->variations[$i]->item_variation_data->image_ids ) ) {
				$optionitem_square_id = '';
				if ( isset( $object->item_data->variations[$i]->item_variation_data ) && isset( $object->item_data->variations[$i]->item_variation_data->item_option_values ) && is_array( $object->item_data->variations[$i]->item_variation_data->item_option_values ) && count( $object->item_data->variations[$i]->item_variation_data->item_option_values ) > 0 ) {
					$optionitem_square_id = $object->item_data->variations[$i]->item_variation_data->item_option_values[0]->item_option_value_id;
				} else {
					$optionitem_square_id = $object->item_data->variations[$i]->id;
				}
				if ( ! in_array( $optionitem_square_id, $optionitem_used_ids ) ) {
					$option_item_images = array();
					$optionitem_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE square_id = %s', $optionitem_square_id ) );
					foreach ( $object->item_data->variations[$i]->item_variation_data->image_ids as $image_id ) {
						$option_item_images[] = 'image:' . $this->get_image_url( $image_id );
					}
					$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_optionitemimage( product_images, optionitem_id, product_id ) VALUES( %s, %d, %d )', implode( ',', $option_item_images ), $optionitem_row->optionitem_id, $product_id ) );
					$optionitem_images_enabled = true;
					$optionitem_used_ids[] = $optionitem_square_id;
				}
			}
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_images = %d WHERE product_id = %d', $optionitem_images_enabled, $product_id ) );
	}

	function update_option( $object, $option, $sync ) {
		global $wpdb;
		$name = isset( $object->modifier_list_data->name ) ? (string) $object->modifier_list_data->name : '';

		/* 6.0.6: a text modifier is a text box ( and one imported before 6.0.6 as an empty drop down becomes one ). */
		if ( self::is_text_modifier_list( $object ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE ec_option SET option_name = %s, option_label = %s, option_type = 'text', option_required = %d, option_meta = %s WHERE option_id = %d", $name . ' Modifier', $name, self::text_modifier_required( $object ), maybe_serialize( self::text_modifier_meta( $object, isset( $option->option_meta ) ? $option->option_meta : null ) ), $option->option_id ) );
			$this->save_text_modifier_item( $object, (int) $option->option_id );
			return array( 'success' => 'option-updated' );
		}

		$wpdb->query( $wpdb->prepare( "UPDATE ec_option SET option_name = %s, option_label = %s WHERE option_id = %d", $name . " Modifier", $name, $option->option_id ) );
		/* 6.0.6: a text modifier Square turned back into a list is a drop down again, without the text box's hidden choice. */
		if ( isset( $option->option_type ) && 'text' === $option->option_type ) {
			$wpdb->query( $wpdb->prepare( "UPDATE ec_option SET option_type = 'combo' WHERE option_id = %d", $option->option_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitem WHERE option_id = %d AND square_id = %s', $option->option_id, $object->id . ':text' ) );
		}
		foreach( self::list_modifiers( $object ) as $modifier ){
			$this->insert_option_item( $modifier, $option->option_id, $sync );
		}
		return array( 'success' => 'option-updated' );
	}

	function update_basic_option( $object, $option, $sync ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE ec_option SET option_name = %s, option_label = %s WHERE option_id = %d", $object->item_option_data->name . " Option", $object->item_option_data->name, $option->option_id ) );
		foreach( $object->item_option_data->values as $item_option ){
			$this->insert_basic_option_item( $item_option, $option->option_id, $sync );
		}
		return $option->option_id;
	}

	function update_basic_option_variations( $object, $option, $sync ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE ec_option SET option_name = %s, option_label = %s WHERE option_id = %d", $object->item_data->name . " Option", $object->item_data->name, $option->option_id ) );

		for ( $i=0; $i < count( $object->item_data->variations ); $i++ ) {
			$optionitem = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_optionitem WHERE square_id = %s", $object->item_data->variations[$i]->id ) );
			$optionitem_name = $object->item_data->variations[$i]->item_variation_data->name;
			$optionitem_square_id = $object->item_data->variations[$i]->id;
			$initially_selected = false;
			$sort_order = isset( $object->item_data->variations[$i]->item_variation_data->ordinal ) ? (int) $object->item_data->variations[$i]->item_variation_data->ordinal : $i;
			if( $optionitem ){
				$wpdb->query( $wpdb->prepare( "UPDATE ec_optionitem SET optionitem_name = %s, optionitem_price = 0, optionitem_initially_selected = %d, optionitem_order = %d, option_id = %d WHERE square_id = %s", $optionitem_name, $initially_selected, $sort_order, $option->option_id, $optionitem_square_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( "INSERT INTO ec_optionitem( optionitem_name, optionitem_price, optionitem_initially_selected, optionitem_order, option_id, square_id ) VALUES( %s, 0, %d, %d, %d, %s )", $optionitem_name, $initially_selected, $sort_order, $option->option_id, $optionitem_square_id ) );
			}
		}

		$optionitems = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC', $option->option_id ) );
		foreach ( $optionitems as $optionitem ) {
			$found = false;
			for ( $i=0; $i < count( $object->item_data->variations ); $i++ ) {
				if ( $optionitem->square_id == $object->item_data->variations[$i]->id ) {
					$found = true;
				}
			}
			if ( ! $found ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitem WHERE optionitem_id = %d', $optionitem->optionitem_id ) );
			}
		}

		return $option->option_id;
		
	}

	function insert_option_item( $object, $option_id, $sync = true, $skip_existing = false ) {
		if( $this->allowed_at_location( $object ) && empty( $object->is_deleted ) ){
			global $wpdb;
			/* 6.0.3: looked up always ( with "Update items already imported" off, a run made everything again ); found = skipped unless updating. */
			$optionitem = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_optionitem WHERE square_id = %s", $object->id ) );
			if( $optionitem ){
				if( $skip_existing || ! $sync ){
					return array( 'success' => 'optionitem-skipped' );
				}
				return $this->update_option_item( $object, $optionitem );
			}
			$optionitem_name = $object->modifier_data->name;
			$optionitem_price = ( isset( $object->modifier_data->price_money ) ) ? $object->modifier_data->price_money->amount : 0;
			$initially_selected = ! empty( $object->modifier_data->on_by_default );
			$sort_order = isset( $object->modifier_data->ordinal ) ? (int) $object->modifier_data->ordinal : 0;

			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_optionitem( optionitem_name, optionitem_price, optionitem_initially_selected, optionitem_order, option_id, square_id ) VALUES( %s, %s, %d, %d, %d, %s )", $optionitem_name, $optionitem_price / 100, $initially_selected, $sort_order, $option_id, $object->id ) );
			return array( 'success' => 'optionitem-inserted' );
		}
	}

	function insert_basic_option_item( $object, $option_id, $sync = true ) {
		global $wpdb;
		if( $sync ){
			$optionitem = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_optionitem WHERE square_id = %s", $object->id ) );
			if( $optionitem ){
				return $this->update_basic_option_item( $object, $optionitem );
			}
		}
		$optionitem_name = $object->item_option_value_data->name;
		$optionitem_price = 0;
		$initially_selected = false;
		$sort_order = $object->item_option_value_data->ordinal;

		$wpdb->query( $wpdb->prepare( "INSERT INTO ec_optionitem( optionitem_name, optionitem_price, optionitem_initially_selected, optionitem_order, option_id, square_id ) VALUES( %s, %s, %d, %d, %d, %s )", $optionitem_name, $optionitem_price, $initially_selected, $sort_order, $option_id, $object->id ) );
		return array( 'success' => 'optionitem-inserted' );
	}

	function update_option_item( $object, $optionitem ) {
		global $wpdb;
		$optionitem_name = $object->modifier_data->name;
		$optionitem_price = ( isset( $object->modifier_data->price_money ) ) ? $object->modifier_data->price_money->amount : 0;
		$initially_selected = ! empty( $object->modifier_data->on_by_default );
		$sort_order = isset( $object->modifier_data->ordinal ) ? (int) $object->modifier_data->ordinal : 0;
		$wpdb->query( $wpdb->prepare( "UPDATE ec_optionitem SET optionitem_name = %s, optionitem_price = %s, optionitem_initially_selected = %d, optionitem_order = %d WHERE optionitem_id = %d", $optionitem_name, $optionitem_price / 100, $initially_selected, $sort_order, $optionitem->optionitem_id ) );
		return array( 'success' => 'optionitem-updated' );
	}

	function update_basic_option_item( $object, $optionitem ) {
		global $wpdb;
		$optionitem_name = $object->item_option_value_data->name;
		$optionitem_price = 0;
		$initially_selected = false;
		$sort_order = $object->item_option_value_data->ordinal;
		$wpdb->query( $wpdb->prepare( "UPDATE ec_optionitem SET optionitem_name = %s, optionitem_price = %s, optionitem_initially_selected = %d, optionitem_order = %d WHERE optionitem_id = %d", $optionitem_name, $optionitem_price, $initially_selected, $sort_order, $optionitem->optionitem_id ) );
		return array( 'success' => 'optionitem-updated' );
	}

	function insert_category( $object, $sync = true, $skip_existing = false ) {
		if ( $this->allowed_at_location( $object ) && !$object->is_deleted ) {
			global $wpdb;

			$featured_category = 1;
			$category_name = stripslashes_deep( $object->category_data->name );
			$priority = 0;
			$parent_id = 0;
			$image = "";
			$short_description = "";
			$square_id = $object->id;

			/* 6.0.3: looked up always ( with "Update items already imported" off, a run made everything again ); found = skipped unless updating. */
			$category = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM ec_category WHERE square_id = %s", $square_id ) );
			if( $category ){
				if( $skip_existing || ! $sync ){
					return array( 'success' => 'category-skipped' );
				}
				return $this->update_category( $object, $category );
			}

			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_category( featured_category, category_name, parent_id, image, short_description, priority, square_id ) VALUES( %d, %s, %d, %s, %s, %d, %s )", $featured_category, $category_name, $parent_id, $image, $short_description, $priority, $square_id ) );
			$category_id = $wpdb->insert_id;

			$post = array(
				'post_content' => "[ec_store groupid=\"" . $category_id . "\"]",
				'post_status' => 'publish',
				'post_title' => wp_easycart_language( )->convert_text( $category_name ),
				'post_type' => 'ec_store',
			);
			wp_easycart_post_sync()->insert( 'category', $category_id, $post );
			wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lists show it */
			return array( 'success' => 'category-inserted' );
		}
	}

	function update_category( $object, $category ){
		global $wpdb;

		$featured_category = 1;
		$category_name = stripslashes_deep( $object->category_data->name );
		$priority = 0;
		$parent_id = 0;
		$image = "";
		$short_description = "";
		$square_id = $object->id;

		$wpdb->query( $wpdb->prepare( "UPDATE ec_category SET category_name = %s WHERE square_id = %s", $category_name, $square_id ) );

		$post = array(
			'post_content' => "[ec_store groupid=\"" . $category->category_id . "\"]",
			'post_status' => 'publish',
			'post_title' => wp_easycart_language( )->convert_text( $category_name ),
			'post_type' => 'ec_store',
		);
		wp_easycart_post_sync()->update( 'category', $category->category_id, $category->post_id, $post );
		wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lists show the new name */

		return array( 'success' => 'category-updated' );
	}

	/**
	 * A Square item as a product: the product linked to the item updated, else ( 6.0.8, #907 ) a store product with the item's SKU
	 * linked to it, else a new product. The importer and WP EasyCart PRO's hourly sync both come here.
	 *
	 * @param object $object         Square ITEM.
	 * @param bool   $sync           Update a product already linked to the item.
	 * @param bool   $sync_inventory Copy Square's stock.
	 * @param bool   $skip_existing  Leave a product already linked to the item alone.
	 * @param array  $args           6.0.8: link_sku ( bool, default link_by_sku_on() ), link_takes ( stock | all, default link_takes() ).
	 * @return array|null success product-skipped | product-linked | product-inserted ( with note, sku, count ), or update_product()'s answer.
	 */
	function insert_product( $object, $sync = true, $sync_inventory = true, $skip_existing = false, $args = array() ){
		$args = wp_parse_args(
			(array) $args,
			array(
				'link_sku'   => self::link_by_sku_on(),
				'link_takes' => self::link_takes(),
			)
		);
		$takes = ( 'all' === $args['link_takes'] ) ? 'all' : 'stock';
		if ( $this->allowed_at_location( $object ) && !$object->is_deleted ) {
			global $wpdb;
			$square_id = $object->id;
			$stock_quantity = 0;

			/* 6.0.3: looked up always ( with "Update items already imported" off, a run made everything again ); found = skipped unless updating. */
			$product = $wpdb->get_row( $wpdb->prepare( "SELECT product_id, post_id, option_id_1, model_number FROM ec_product WHERE square_id = %s", $square_id ) );
			if( $product ){
				if( $skip_existing || ! $sync ){
					return array( 'success' => 'product-skipped' );
				}
				/* 6.0.8 ( #907 ): a store product linked by SKU while the store keeps its own listings takes Square's stock only, on every sync. */
				if ( 'stock' === $takes && self::is_stock_only_link( $product->product_id ) ) {
					return $this->update_stock_only( $object, $product, $sync_inventory );
				}
				return $this->update_product( $object, $product, $sync_inventory );
			}

			/* 6.0.8 ( #907, a store with 193 products added a Square Terminal: the import added B66P04-1 beside its own B66P04 ): no product
			 * is linked to the item, so a store product with its SKU that is linked to no Square item is linked to it, once; from then on
			 * the lookup above finds it. A SKU on two or more of the store's products, or an item with several variations, is never guessed:
			 * the item comes in as a new product, as before, and the answer says why ( the importer's report ). */
			$sku_note = '';
			$sku_match = null;
			if ( ! empty( $args['link_sku'] ) ) {
				$sku_match = $this->sku_match( $object );
				if ( 'link' === $sku_match['state'] ) {
					$linked = $this->link_product( $object, $sku_match, $sync_inventory, $takes );
					if ( $linked ) {
						return $linked;
					}
				} elseif ( in_array( $sku_match['state'], array( 'conflict', 'several', 'variations' ), true ) ) {
					$sku_note = $sku_match['state'];
				}
			}

			$location_id = $this->payment_location_id();

			$title = $object->item_data->name;
			if ( isset( $object->item_data->description_html ) ) {
				$description = wp_easycart_escape_html( $object->item_data->description_html );
			} else {
				$description = ( isset( $object->item_data->description ) ) ? nl2br( $object->item_data->description ) : '';
			}
			$product_images = array();
			if ( isset( $object->image_id ) ) {
				$image1 = $this->get_image_url( $object->image_id );
				$product_images[] = 'image1';
			} else if ( isset( $object->item_data->image_ids ) ) {
				$image1 = ( is_array( $object->item_data->image_ids ) && count( $object->item_data->image_ids ) > 0 ) ? $this->get_image_url( $object->item_data->image_ids[0] ) : '';
				foreach ( $object->item_data->image_ids as $image_id ) {
					$product_images[] = 'image:' . $this->get_image_url( $image_id );
				}
			} else {
				$image1 = '';
			}
			$option_items = array( );
			$option_sets = array();
			$option_id_1 = $option_id_2 = $option_id_3 = $option_id_4 = $option_id_5 = 0;
			if( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) ) {
				$option_items = $object->item_data->variations;
			}
			if ( isset( $object->item_data->variations ) && isset( $object->item_data->variations[0] ) && isset( $object->item_data->variations[0]->item_variation_data->item_option_values ) ) {
				for ( $i=0; $i<count( $object->item_data->variations[0]->item_variation_data->item_option_values ) && $i<5; $i++ ) {
					$option_set_object = $this->get_catalog_object( $object->item_data->variations[0]->item_variation_data->item_option_values[$i]->item_option_id );
					${'option_id_' . ($i+1)} = $this->insert_basic_option( $option_set_object, true );
				}
			} else {
				$option_id_1 = $this->insert_basic_option_variants( $object, true );
			}
			$is_giftcard = 0;
			$is_shippable = $is_taxable = 1;
			if ( isset( $object->product_type ) && 'GIFT_CARD' == $object->product_type ) {
				$is_giftcard = 1;
			}
			$model_number = rand( 10000000, 99999999 );
			if ( isset( $object->item_data->variations ) && isset( $object->item_data->variations[0]->item_variation_data->sku ) && '' != $object->item_data->variations[0]->item_variation_data->sku ) {
				$model_number = $object->item_data->variations[0]->item_variation_data->sku;
			}
			$base_price = 0;
			$show_stock_quantity = $use_optionitem_quantity_tracking = 0;

			$activate_in_store = 1;
			if ( isset( $object->item_data->ecom_visibility ) && in_array( $object->item_data->ecom_visibility, array( 'HIDDEN', 'UNAVAILABLE' ), true ) ) {
				$activate_in_store = 0;
			} else if ( isset( $object->item_data->visibility ) && ( 'HIDDEN' == $object->item_data->visibility ) ) {
				$activate_in_store = 0;
			} else if ( isset( $object->item_data->is_archived ) && $object->item_data->is_archived ) {
				$activate_in_store = 0;
			}

			if ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) && count( $object->item_data->variations ) > 0 ) {
				for ( $i = 0; $i < count( $object->item_data->variations ); $i++ ) {
					if ( $this->allowed_at_location( $object->item_data->variations[$i] ) && !$object->item_data->variations[$i]->is_deleted ) {
						if( isset( $object->item_data->variations[$i]->item_variation_data->price_money ) && ( $base_price == 0 || $base_price > $object->item_data->variations[$i]->item_variation_data->price_money->amount ) ){
							$base_price = $object->item_data->variations[$i]->item_variation_data->price_money->amount;
						}
						if ( $this->variation_tracks_inventory( $object->item_data->variations[$i], $location_id ) ) {
							$use_optionitem_quantity_tracking = 1;
						}
					}
				}
			}
			$post_status = ( $activate_in_store ) ? 'publish' : 'private';

			if( isset( $object->product_type ) && ( 'GIFT_CARD' == $object->product_type || 'APPOINTMENTS_SERVICE' == $object->product_type ) ){
				$is_shippable = 0;
			}

			$square_categories = array();
			if ( isset( $object->item_data->categories ) && is_array( $object->item_data->categories ) ) {
				foreach ( $object->item_data->categories as $square_category_item ) {
					$square_categories[] = $square_category_item->id;
				}
			} else if ( isset( $object->item_data->category_id ) ) {
				$square_categories[] = $object->item_data->category_id;
			}

			// Get a default manufacturer
			$manufacturer_id = $wpdb->get_var( "SELECT manufacturer_id FROM ec_manufacturer" );

			// Create Post Slug
			$post_slug = preg_replace( '/(\-+)/', '-', preg_replace( "/[^A-Za-z0-9\-]/", '', str_replace( ' ', '-', stripslashes_deep( strtolower( $title ) ) ) ) );
			while( substr( $post_slug, -1 ) == '-' ){
				$post_slug = substr( $post_slug, 0, strlen( $post_slug ) - 1 );
			}
			while( substr( $post_slug, 0, 1 ) == '-' ){
				$post_slug = substr( $post_slug, 1, strlen( $post_slug ) );
			}
			if( $post_slug == '' ){
				$post_slug = rand( 1000000, 9999999 );
			}

			// Get URL
			$store_page = get_permalink( get_option( 'ec_option_storepage' ) );
			if( strstr( $store_page, '?' ) )									$guid = $store_page . '&model_number=' . $model_number;
			else if( substr( $store_page, strlen( $store_page ) - 1 ) == '/' )	$guid = $store_page . $post_slug;
			else																$guid = $store_page . '/' . $post_slug;

			$guid = strtolower( $guid );
			$post_slug_orig = $post_slug;
			$guid_orig = $guid;
			$guid = $guid . '/';

			/* Fix for Duplicate GUIDs */
			$i=1;
			while( $guid_check = $wpdb->get_row( $wpdb->prepare( "SELECT " . $wpdb->prefix . "posts.guid FROM " . $wpdb->prefix . "posts WHERE " . $wpdb->prefix . "posts.guid = %s", $guid ) ) ){
				$guid = $guid_orig . '-' . $i . '/';
				$post_slug = $post_slug_orig . '-' . $i;
				$i++;
			}

			/* Fix duplicate model number */
			$model_number_orig = $model_number;
			$i=1;
			while( $model_check = $wpdb->get_row( $wpdb->prepare( "SELECT model_number FROM ec_product WHERE ec_product.model_number = %s", $model_number ) ) ){
				$model_number = $model_number_orig . '-' . $i;
				$i++;
			}

			/* Manually Insert Post */
			$wpdb->query( $wpdb->prepare( "INSERT INTO " . $wpdb->prefix . "posts( post_content, post_status, post_title, post_name, guid, post_type, post_excerpt, post_date, post_date_gmt, post_modified, post_modified_gmt, comment_status ) VALUES( %s, %s, %s, %s, %s, %s, %s, NOW( ), UTC_TIMESTAMP( ), NOW( ), UTC_TIMESTAMP( ), 'closed' )", "[ec_store modelnumber=\"" . $model_number . "\"]", $post_status, wp_easycart_language( )->convert_text( $title ), $post_slug, $guid, "ec_store", '' ) );
			$post_id = $wpdb->insert_id;
			clean_post_cache( $post_id );

			// Insert product
			$wpdb->query( $wpdb->prepare( "INSERT INTO ec_product( activate_in_store, show_on_startup, post_id, manufacturer_id, title, model_number, description, price, image1, product_images, is_giftcard, is_shippable, is_taxable, show_stock_quantity, square_id, use_both_option_types ) VALUES( %d, %d, %d, %d, %s, %s, %s, %s, %s, %s, %d, %d, %d, 0, %s, 1 )", $activate_in_store, 1, $post_id, $manufacturer_id, $title, $model_number, $description, $base_price / 100, $image1, implode( ',', $product_images ), $is_giftcard, $is_shippable, $is_taxable, $square_id ) );
			$product_id = $wpdb->insert_id;
			if ( $product_id && class_exists( 'wp_easycart_product_badge' ) ) {
				wp_easycart_product_badge::start_look( $product_id ); /* 6.0.9: the store's hover effect and frame */
			}

			// Maybe Add Option Item Images
			$this->insert_basic_option_item_images( $object, $option_id_1, $product_id );

			/* 6.0.3: the variations are written whether or not stock is imported ( "Only add new items" and a store without
			 * inventory sync turned stock off, and every variable item arrived as one product at its lowest price ). */
			$this->save_variations( $object, $product_id, array( $option_id_1, $option_id_2, $option_id_3, $option_id_4, $option_id_5 ), $sync_inventory, $location_id, true );

			// Maybe add Modifiers
			$this->link_modifier_lists( $object, $product_id );

			// Maybe add product to category
			$categories = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_categoryitem.category_id FROM ec_categoryitem, ec_category WHERE ec_categoryitem.product_id = %d AND ec_category.category_id = ec_categoryitem.category_id AND ec_category.square_id != ""', $product_id ) );
			foreach ( $categories as $category_item ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM ec_categoryitem WHERE category_id = %d AND product_id = %d", $category_item->category_id, $product_id ) );
			}
			if ( count( $square_categories ) > 0 ) {
				foreach ( $square_categories as $category_square_id ) {
					$category_id = $wpdb->get_var( $wpdb->prepare( "SELECT category_id FROM ec_category WHERE square_id = %s", $category_square_id ) );
					if( $category_id ){
						$wpdb->query( $wpdb->prepare( "INSERT INTO ec_categoryitem( category_id, product_id ) VALUES( %d, %d )", $category_id, $product_id ) );
					}
				}
			}
			/* 6.0.8: what was made, and why no store product was linked by SKU ( conflict | several | variations ). */
			return array(
				'success'    => 'product-inserted',
				'product_id' => (int) $product_id,
				'note'       => $sku_note,
				'sku'        => ( $sku_match && '' !== $sku_note ) ? $sku_match['sku'] : '',
				'count'      => ( $sku_match && '' !== $sku_note ) ? (int) $sku_match['count'] : 0,
			);
		}
		return null;
	}

	/**
	 * Link store products to Square items with the same SKU ( 6.0.8, #907 ): ec_option_square_link_by_sku, on unless saved as 0
	 * ( the import's choice saves it; WP EasyCart PRO's hourly product sync follows it ).
	 *
	 * @since 6.0.8
	 * @return bool
	 */
	public static function link_by_sku_on() {
		return '0' !== (string) get_option( 'ec_option_square_link_by_sku', '1' );
	}

	/**
	 * What a store product linked by SKU takes from Square ( 6.0.8, #907 ): stock ( the link and the stock count only, so its title,
	 * description, price, pictures and categories stay the store's; the default ) | all ( everything, as an imported product ).
	 * ec_option_square_link_takes; filter wp_easycart_square_link_takes.
	 *
	 * @since 6.0.8
	 * @return string stock | all
	 */
	public static function link_takes() {
		$takes = (string) apply_filters( 'wp_easycart_square_link_takes', (string) get_option( 'ec_option_square_link_takes', 'stock' ) );
		return ( 'all' === $takes ) ? 'all' : 'stock';
	}

	/**
	 * The store products linked to Square items by SKU ( option wp_easycart_square_sku_links: product id => sku, item, at ).
	 *
	 * @since 6.0.8
	 * @return array
	 */
	public static function sku_links() {
		$links = get_option( 'wp_easycart_square_sku_links', array() );
		return is_array( $links ) ? $links : array();
	}

	/**
	 * A product linked by SKU that takes Square's stock only ( link_takes() stock ): every sync updates its stock alone, and the
	 * product editor leaves its details to the store ( wp_easycart_product_lock::square_manages() ).
	 *
	 * @since 6.0.8
	 * @param int $product_id Product.
	 * @return bool
	 */
	public static function is_stock_only_link( $product_id ) {
		if ( 'stock' !== self::link_takes() ) {
			return false;
		}
		$links = self::sku_links();
		return isset( $links[ (int) $product_id ] );
	}

	/**
	 * The SKUs of an item's variations the location sells.
	 *
	 * @since 6.0.8
	 * @param object $object Square ITEM.
	 * @return array variations ( count ), skus ( unique, trimmed, never empty ).
	 */
	public function item_skus( $object ) {
		$count = 0;
		$skus  = array();
		foreach ( ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) ) ? $object->item_data->variations : array() as $variation ) {
			if ( ! is_object( $variation ) || ! empty( $variation->is_deleted ) || ! $this->allowed_at_location( $variation ) ) {
				continue;
			}
			++$count;
			$sku = isset( $variation->item_variation_data->sku ) ? trim( (string) $variation->item_variation_data->sku ) : '';
			if ( '' !== $sku ) {
				$skus[ strtolower( $sku ) ] = $sku;
			}
		}
		return array(
			'variations' => $count,
			'skus'       => array_values( $skus ),
		);
	}

	/**
	 * The store product a Square item no product is linked to should be linked to by SKU ( 6.0.8, #907 ).
	 *
	 * - link: one store product, linked to no Square item, has the SKU of the item's only variation, and has no variation rows
	 * - none: no SKU, or no unlinked product has it ( a product of that SKU linked to another item counts as none )
	 * - conflict: two or more unlinked products have it
	 * - several: the item has several variations and an unlinked product has one of their SKUs ( not linked yet )
	 * - variations: the store product has variation rows ( not linked: its stock is counted per variation )
	 *
	 * @since 6.0.8
	 * @param object $object Square ITEM.
	 * @return array state, product ( row for link ), sku, count ( products with the SKU ).
	 */
	public function sku_match( $object ) {
		global $wpdb;
		$out  = array( 'state' => 'none', 'product' => null, 'sku' => '', 'count' => 0 );
		$item = $this->item_skus( $object );
		if ( ! $item['skus'] ) {
			return $out;
		}
		$holders = implode( ', ', array_fill( 0, count( $item['skus'] ), '%s' ) );
		$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, post_id, option_id_1, model_number FROM ec_product WHERE model_number IN ( $holders ) AND ( square_id = '' OR square_id IS NULL )", $item['skus'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one %s per SKU.
		if ( ! $rows ) {
			return $out;
		}
		$out['sku']   = (string) $rows[0]->model_number;
		$out['count'] = count( $rows );
		if ( $item['variations'] > 1 ) {
			$out['state'] = 'several';
			return $out;
		}
		if ( count( $rows ) > 1 ) {
			$out['state'] = 'conflict';
			return $out;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d', (int) $rows[0]->product_id ) ) > 0 ) {
			$out['state'] = 'variations';
			return $out;
		}
		$out['state']   = 'link';
		$out['product'] = $rows[0];
		return $out;
	}

	/**
	 * Link a store product to a Square item by SKU ( 6.0.8, #907 ), once: its square_id is set only while it has none ( two items
	 * can never claim one product ), the link is remembered ( sku_links() ), then the product takes Square's stock only or
	 * everything ( update_product() ), as the store chose. Action wp_easycart_square_product_linked( $product_id, $item_id, $sku, $takes ).
	 *
	 * @since 6.0.8
	 * @param object $object         Square ITEM.
	 * @param array  $match          sku_match()'s answer ( state link ).
	 * @param bool   $sync_inventory Copy Square's stock.
	 * @param string $takes          stock | all.
	 * @return array|null product-linked, or null when another request linked the product first.
	 */
	private function link_product( $object, $match, $sync_inventory, $takes ) {
		global $wpdb;
		$product    = $match['product'];
		$product_id = (int) $product->product_id;
		$claimed    = $wpdb->query( $wpdb->prepare( "UPDATE ec_product SET square_id = %s WHERE product_id = %d AND ( square_id = '' OR square_id IS NULL )", (string) $object->id, $product_id ) );
		if ( ! $claimed ) {
			return null;
		}
		$links                = self::sku_links();
		$links[ $product_id ] = array(
			'sku'  => (string) $match['sku'],
			'item' => (string) $object->id,
			'at'   => time(),
		);
		update_option( 'wp_easycart_square_sku_links', $links, false );
		if ( 'all' === $takes ) {
			$this->update_product( $object, $product, $sync_inventory );
		} else {
			$this->update_stock_only( $object, $product, $sync_inventory );
		}
		ec_db::product_cache_changed();
		do_action( 'wp_easycart_square_product_linked', $product_id, (string) $object->id, (string) $match['sku'], $takes );
		return array(
			'success'    => 'product-linked',
			'product_id' => $product_id,
			'sku'        => (string) $match['sku'],
			'takes'      => $takes,
		);
	}

	/**
	 * A product linked by SKU that keeps its own listing ( 6.0.8, #907 ): only the variation id ( while Square counts its stock, so
	 * stock updates and web sales reach it ) and, with $sync_inventory, the stock count. Title, description, price, pictures,
	 * categories and options stay the store's. An item that has several variations by now leaves the stock alone.
	 *
	 * @since 6.0.8
	 * @param object $object         Square ITEM.
	 * @param object $product        Product row ( product_id ).
	 * @param bool   $sync_inventory Copy Square's stock.
	 * @return array
	 */
	private function update_stock_only( $object, $product, $sync_inventory ) {
		global $wpdb;
		$product_id  = (int) $product->product_id;
		$location_id = $this->payment_location_id();
		$usable      = array();
		foreach ( ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) ) ? $object->item_data->variations : array() as $variation ) {
			if ( is_object( $variation ) && isset( $variation->id ) && empty( $variation->is_deleted ) && $this->allowed_at_location( $variation ) ) {
				$usable[] = $variation;
			}
		}
		if ( 1 === count( $usable ) && $this->variation_tracks_inventory( $usable[0], $location_id ) ) {
			if ( $sync_inventory ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET square_variation_id = %s, use_optionitem_quantity_tracking = 0, show_stock_quantity = 1, stock_quantity = %d WHERE product_id = %d', (string) $usable[0]->id, (int) $this->get_variance_stock_quantity( $usable[0]->id ), $product_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET square_variation_id = %s WHERE product_id = %d', (string) $usable[0]->id, $product_id ) );
			}
		} elseif ( 1 === count( $usable ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET square_variation_id = '' WHERE product_id = %d", $product_id ) );
		}
		ec_db::product_cache_changed();
		return array(
			'success'    => 'product-linked',
			'product_id' => $product_id,
			'takes'      => 'stock',
		);
	}

	/**
	 * Keeps the modifier lists among catalog objects Square answered ( a search's or a retrieve's related_objects ).
	 *
	 * @since 6.0.6
	 * @param mixed $objects Catalog objects.
	 */
	public function remember_modifier_lists( $objects ) {
		if ( ! is_array( $objects ) ) {
			return;
		}
		foreach ( $objects as $object ) {
			if ( is_object( $object ) && isset( $object->type ) && 'MODIFIER_LIST' === $object->type && ! empty( $object->id ) && isset( $object->modifier_list_data ) ) {
				$this->modifier_lists[ (string) $object->id ] = $object;
			}
		}
	}

	/**
	 * The option for a Square modifier list, made or brought up to date once a request. A list Square sent with the item is
	 * saved as it is now ( a text modifier, a new name or price ); one it did not send is asked for only when the store does
	 * not have it yet, or has it without a single choice ( a text modifier imported before 6.0.6 ). Before 6.0.6 a list the
	 * store had was never updated by a product sync, so such a list stayed an empty drop down.
	 *
	 * @since 6.0.6
	 * @param string $list_id The modifier list's Square id.
	 * @return int The option id, 0 when there is none.
	 */
	public function sync_modifier_list( $list_id ) {
		global $wpdb;
		$list_id = (string) $list_id;
		if ( '' === $list_id ) {
			return 0;
		}
		if ( isset( $this->synced_modifier_lists[ $list_id ] ) ) {
			return $this->synced_modifier_lists[ $list_id ];
		}
		$option = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_type FROM ec_option WHERE square_id = %s', $list_id ) );
		$list   = isset( $this->modifier_lists[ $list_id ] ) ? $this->modifier_lists[ $list_id ] : null;
		$asked  = false;
		if ( ! $list ) {
			$empty = $option && ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitem WHERE option_id = %d', $option->option_id ) );
			if ( ! $option || $empty ) {
				$list  = $this->get_catalog_object( $list_id );
				$asked = true;
			}
		}
		if ( is_object( $list ) && isset( $list->modifier_list_data ) ) {
			$this->insert_option( $list, true );
		}
		$option_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE square_id = %s', $list_id ) );
		if ( $list || $asked ) {
			$this->synced_modifier_lists[ $list_id ] = $option_id; /* Square asked once a request, its copy saved once */
		}
		return $option_id;
	}

	/**
	 * Links an item's modifier lists to its product, in the item's order. A list's link is on unless Square says enabled is
	 * false ( Square's default is true and it may leave the field out: before 6.0.6 such a list was never linked ); a list the
	 * store does not have and Square could not give is left out ( before, a link to no option was saved ).
	 *
	 * @since 6.0.6
	 * @param object $object     An ITEM catalog object.
	 * @param int    $product_id Its product.
	 */
	public function link_modifier_lists( $object, $product_id ) {
		global $wpdb;
		if ( ! isset( $object->item_data->modifier_list_info ) || ! is_array( $object->item_data->modifier_list_info ) ) {
			return;
		}
		$advanced_option_sort = 1;
		$linked               = array();
		foreach ( $object->item_data->modifier_list_info as $modifier ) {
			if ( ! is_object( $modifier ) || empty( $modifier->modifier_list_id ) || ( isset( $modifier->enabled ) && ! $modifier->enabled ) ) {
				continue;
			}
			$option_id = $this->sync_modifier_list( $modifier->modifier_list_id );
			if ( ! $option_id || isset( $linked[ $option_id ] ) ) {
				continue;
			}
			$linked[ $option_id ] = true;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_option_to_product( option_id, product_id, option_order ) VALUES( %d, %d, %d )', $option_id, $product_id, $advanced_option_sort ) );
			++$advanced_option_sort;
		}
	}

	function update_product( $object, $product, $sync_inventory = true ){
		global $wpdb;
		/* 6.0.3: no item, no update. Square answers nothing for an item it deleted, or when it does not answer at all, and
		 * WP EasyCart PRO's "Sync from Square" passed that on: the product was saved with no title, description, price,
		 * images or variations. */
		if ( ! is_object( $object ) || ! isset( $object->id ) || ! isset( $object->item_data ) || ! is_object( $object->item_data ) || ! is_object( $product ) || empty( $product->product_id ) ) {
			return array( 'error' => 'item-missing' );
		}
		$square_id = $object->id;
		$stock_quantity = 0;

		$location_id = $this->payment_location_id();

		$title = $object->item_data->name;
		if ( isset( $object->item_data->description_html ) ) {
			$description = wp_easycart_escape_html( $object->item_data->description_html );
		} else {
			$description = ( isset( $object->item_data->description ) ) ? nl2br( $object->item_data->description ) : '';
		}
		$product_images = array();
		if ( isset( $object->image_id ) ) {
			$image1 = $this->get_image_url( $object->image_id );
			$product_images[] = 'image1';
		} else if ( isset( $object->item_data->image_ids ) ) {
			$image1 = ( is_array( $object->item_data->image_ids ) && count( $object->item_data->image_ids ) > 0 ) ? $this->get_image_url( $object->item_data->image_ids[0] ) : '';
			foreach ( $object->item_data->image_ids as $image_id ) {
				$product_images[] = 'image:' . $this->get_image_url( $image_id );
			}
		} else {
			$image1 = '';
		}
		$option_items = array( );
		$option_sets = array();
		$option_id_1 = $option_id_2 = $option_id_3 = $option_id_4 = $option_id_5 = 0;
		if( isset( $object->item_data->variations ) && $object->item_data->variations ) {
			$option_items = $object->item_data->variations;
		}
		if ( isset( $object->item_data->variations ) && isset( $object->item_data->variations[0] ) && isset( $object->item_data->variations[0]->item_variation_data->item_option_values ) ) {
			for ( $i=0; $i<count( $object->item_data->variations[0]->item_variation_data->item_option_values ) && $i<5; $i++ ) {
				$option_set_object = $this->get_catalog_object( $object->item_data->variations[0]->item_variation_data->item_option_values[$i]->item_option_id );
				${'option_id_' . ($i+1)} = $this->insert_basic_option( $option_set_object, true );
			}
		} else {
			$option_id_1 = $this->insert_basic_option_variants( $object, true );
		}

		$base_price = 0;
		$show_stock_quantity = $use_optionitem_quantity_tracking = 0;
		$single_variant_id = '';

		/*
		 * 6.0.1: only a Square item with a single variation carries what is really the product's own SKU.
		 * Taking variation #1's SKU for a multi variation item renamed the product on every sync, which
		 * moved it away from the [ec_store modelnumber="…"] shortcode on its store page. An existing SKU
		 * is now left alone unless the item has exactly one variation ( or the product has no SKU yet ).
		 */
		$model_number = $product->model_number;
		$square_variation_count = ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) ) ? count( $object->item_data->variations ) : 0;
		if ( isset( $object->item_data->variations[0]->item_variation_data->sku ) && '' != $object->item_data->variations[0]->item_variation_data->sku
			&& ( 1 == $square_variation_count || '' == trim( (string) $product->model_number ) ) ) {
			$model_number = $object->item_data->variations[0]->item_variation_data->sku;
		}

		$activate_in_store = 1;
		if ( isset( $object->item_data->ecom_visibility ) && in_array( $object->item_data->ecom_visibility, array( 'HIDDEN', 'UNAVAILABLE' ), true ) ) {
			$activate_in_store = 0;
		} else if ( isset( $object->item_data->visibility ) && ( 'HIDDEN' == $object->item_data->visibility ) ) {
			$activate_in_store = 0;
		} else if ( isset( $object->item_data->is_archived ) && $object->item_data->is_archived ) {
			$activate_in_store = 0;
		}
		$post_status = ( $activate_in_store ) ? 'publish' : 'private';

		if ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) && count( $object->item_data->variations ) > 0 ) {
			for ( $i = 0; $i < count( $object->item_data->variations ); $i++ ) {
				if ( $this->allowed_at_location( $object->item_data->variations[$i] ) && !$object->item_data->variations[$i]->is_deleted ) {
					if ( isset( $object->item_data->variations[$i]->item_variation_data->price_money ) && ( $base_price == 0 || $base_price > $object->item_data->variations[$i]->item_variation_data->price_money->amount ) ) {
						$base_price = $object->item_data->variations[$i]->item_variation_data->price_money->amount;
					}
					if ( $this->variation_tracks_inventory( $object->item_data->variations[$i], $location_id ) ) {
						$use_optionitem_quantity_tracking = 1;
					}
				}
			}
		}

		$square_categories = array();
		if ( isset( $object->item_data->categories ) && is_array( $object->item_data->categories ) ) {
			foreach ( $object->item_data->categories as $square_category_item ) {
				$square_categories[] = $square_category_item->id;
			}
		} else if ( isset( $object->item_data->category_id ) ) {
			$square_categories[] = $object->item_data->category_id;
		}

		/* Manually Update Post ( 6.0.4: only the product's own page, never a post a wrong link points at ) */
		$own_post_id = function_exists( 'wp_easycart_post_sync' ) ? wp_easycart_post_sync()->own_post_id( 'product', (int) $product->product_id, (int) $product->post_id, true ) : (int) $product->post_id;
		if ( $own_post_id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE " . $wpdb->prefix . "posts SET post_title = %s, post_status = %s, post_modified = NOW( ), post_modified_gmt = UTC_TIMESTAMP( ) WHERE ID = %d", wp_easycart_language( )->convert_text( $title ), $post_status, $own_post_id ) );
			clean_post_cache( $own_post_id );
		}

		// Update product
		if ( $sync_inventory ) {
			$verify_model = $wpdb->query( $wpdb->prepare( 'SELECT * FROM ec_product WHERE model_number = %s AND product_id != %d', $model_number, $product->product_id ) );
			if ( ! $verify_model ) {
				if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET model_number = %s, title = %s, description = %s, price = %s, image1 = %s, product_images = %s, show_stock_quantity = 0 WHERE product_id = %d", $model_number, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET activate_in_store = %d, model_number = %s, title = %s, description = %s, price = %s, image1 = %s, product_images = %s, show_stock_quantity = 0 WHERE product_id = %d", $activate_in_store, $model_number, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				}
			} else {
				if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET title = %s, description = %s, price = %s, image1 = %s, product_images = %s, show_stock_quantity = 0 WHERE product_id = %d", $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET activate_in_store = %d, title = %s, description = %s, price = %s, image1 = %s, product_images = %s, show_stock_quantity = 0 WHERE product_id = %d", $activate_in_store, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				}
			}
		} else {
			$verify_model = $wpdb->query( $wpdb->prepare( 'SELECT * FROM ec_product WHERE model_number = %s AND product_id != %d', $model_number, $product->product_id ) );
			if ( ! $verify_model ) {
				if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET model_number = %s, title = %s, description = %s, price = %s, image1 = %s, product_images = %s WHERE product_id = %d", $model_number, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET activate_in_store = %d, model_number = %s, title = %s, description = %s, price = %s, image1 = %s, product_images = %s WHERE product_id = %d", $activate_in_store, $model_number, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				}
			} else {
				if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET title = %s, description = %s, price = %s, image1 = %s, product_images = %s WHERE product_id = %d", $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				} else {
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET activate_in_store = %d, title = %s, description = %s, price = %s, image1 = %s, product_images = %s WHERE product_id = %d", $activate_in_store, $title, $description, $base_price / 100, $image1, implode( ',', $product_images ), $product->product_id ) );
				}
			}
		}
		$product_id = $product->product_id;

		/* 6.0.1: the page addresses the product by SKU, so it has to follow a SKU that actually changed. */
		$stored_model_number = $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
		if ( $stored_model_number != $product->model_number ) {
			$this->retarget_store_page( $product->post_id, $product->model_number, $stored_model_number );
		}

		// Maybe Add Option Item Images
		$this->insert_basic_option_item_images( $object, $option_id_1, $product->product_id );

		/* 6.0.3: the variations follow Square with or without stock ( save_variations() ). */
		$this->save_variations( $object, $product_id, array( $option_id_1, $option_id_2, $option_id_3, $option_id_4, $option_id_5 ), $sync_inventory, $location_id, false );

		// Maybe add Modifiers
		$modifiers = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_option_to_product.option_id FROM ec_option_to_product, ec_option WHERE ec_option_to_product.product_id = %d AND ec_option.option_id = ec_option_to_product.option_id AND ec_option.square_id != ""', $product_id ) );
		foreach ( $modifiers as $modifier_item ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $product_id, $modifier_item->option_id ) );
		}
		$this->link_modifier_lists( $object, $product_id );

		// Maybe add product to category
		$categories = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_categoryitem.category_id FROM ec_categoryitem, ec_category WHERE ec_categoryitem.product_id = %d AND ec_category.category_id = ec_categoryitem.category_id AND ec_category.square_id != ""', $product_id ) );
		foreach ( $categories as $category_item ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM ec_categoryitem WHERE category_id = %d AND product_id = %d", $category_item->category_id, $product_id ) );
		}
		if ( count( $square_categories ) > 0 ) {
			foreach ( $square_categories as $category_square_id ) {
				$category_id = $wpdb->get_var( $wpdb->prepare( "SELECT category_id FROM ec_category WHERE square_id = %s", $category_square_id ) );
				if( $category_id ){
					$wpdb->query( $wpdb->prepare( "INSERT INTO ec_categoryitem( category_id, product_id ) VALUES( %d, %d )", $category_id, $product_id ) );
				}
			}
		}

		$final_active = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT activate_in_store FROM ec_product WHERE product_id = %d', $product->product_id ) );
		$target_status = $final_active ? 'publish' : 'private';
		$current_status = $own_post_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT post_status FROM ' . $wpdb->prefix . 'posts WHERE ID = %d', $own_post_id ) ) : null;
		if ( $current_status && $current_status != $target_status && in_array( $current_status, array( 'publish', 'private' ), true ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->prefix . 'posts SET post_status = %s, post_modified = NOW( ), post_modified_gmt = UTC_TIMESTAMP( ) WHERE ID = %d', $target_status, $own_post_id ) );
			clean_post_cache( $own_post_id );
			ec_db::product_cache_changed();
		}
	}

	/**
	 * Write a Square item's variations onto its product ( 6.0.3 ).
	 *
	 * An item with two or more variations: one variant row per variation the location sells, matched to the row it had
	 * by its Square variation id and updated in place ( a row's Google attributes, weight, cost, image and on / off switch
	 * stay; before, every row was deleted and made again ). Price and SKU always follow Square. Stock follows Square only
	 * with $sync_inventory; without it a row keeps its stock, and a new row starts untracked. Rows Square no longer has are
	 * deleted. An item with one variation is the product itself: its variation id goes on the product
	 * ( square_variation_id, which stock updates and the web sale push use ). The product's option sets are set either way.
	 *
	 * Before 6.0.3 the variations were written only when stock was imported, so "Only add new items" and a store without
	 * inventory sync brought every variable item in as one product at its lowest price.
	 *
	 * @since 6.0.3
	 * @param object $object         Square ITEM.
	 * @param int    $product_id     Product.
	 * @param int[]  $option_ids     The product's option sets, slot 1 first.
	 * @param bool   $sync_inventory Copy Square's stock.
	 * @param string $location_id    Square location.
	 * @param bool   $is_new         The product was just made.
	 */
	private function save_variations( $object, $product_id, $option_ids, $sync_inventory, $location_id, $is_new ) {
		global $wpdb;
		$product_id = (int) $product_id;
		$option_ids = array_pad( array_values( array_map( 'intval', (array) $option_ids ) ), 5, 0 );
		$all        = ( isset( $object->item_data->variations ) && is_array( $object->item_data->variations ) ) ? $object->item_data->variations : array();
		$usable     = array();
		foreach ( $all as $variation ) {
			if ( is_object( $variation ) && isset( $variation->id ) && isset( $variation->item_variation_data ) && $this->allowed_at_location( $variation ) && empty( $variation->is_deleted ) ) {
				$usable[] = $variation;
			}
		}
		$slots_sql = $wpdb->prepare( 'option_id_1 = %d, option_id_2 = %d, option_id_3 = %d, option_id_4 = %d, option_id_5 = %d', $option_ids[0], $option_ids[1], $option_ids[2], $option_ids[3], $option_ids[4] );
		/* Variant rows for two or more variations, and for one that uses Square's item options ( its option sets list every
		 * value; the row says which one is sold ). */
		$use_rows = ( count( $all ) > 1 ) || ( 1 === count( $all ) && is_object( $all[0] ) && ! empty( $all[0]->item_variation_data->item_option_values ) );

		if ( $use_rows ) {
			$rows = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitemquantity_id, square_id FROM ec_optionitemquantity WHERE product_id = %d ORDER BY optionitemquantity_id ASC', $product_id ) ) as $row ) {
				if ( '' !== (string) $row->square_id && ! isset( $rows[ (string) $row->square_id ] ) ) {
					$rows[ (string) $row->square_id ] = (int) $row->optionitemquantity_id;
				}
			}
			$kept     = array();
			$tracking = 0;
			foreach ( $usable as $variation ) {
				$data  = $variation->item_variation_data;
				$items = array( 0, 0, 0, 0, 0 );
				if ( isset( $data->item_option_values ) && is_array( $data->item_option_values ) && count( $data->item_option_values ) > 0 ) {
					for ( $i = 0; $i < 5 && $i < count( $data->item_option_values ); $i++ ) {
						$value_id    = isset( $data->item_option_values[ $i ]->item_option_value_id ) ? $data->item_option_values[ $i ]->item_option_value_id : '';
						$items[ $i ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE square_id = %s AND option_id = %d', $value_id, $option_ids[ $i ] ) );
					}
				} elseif ( ! isset( $data->item_option_values ) ) {
					$items[0] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE square_id = %s AND option_id = %d', $variation->id, $option_ids[0] ) );
				}
				$columns = array(
					'optionitem_id_1' => $items[0],
					'optionitem_id_2' => $items[1],
					'optionitem_id_3' => $items[2],
					'optionitem_id_4' => $items[3],
					'optionitem_id_5' => $items[4],
					'price'           => ( isset( $data->price_money ) && isset( $data->price_money->amount ) ) ? $data->price_money->amount / 100 : 0,
					'sku'             => isset( $data->sku ) ? substr( (string) $data->sku, 0, 255 ) : '',
					'square_id'       => (string) $variation->id,
				);
				$tracks  = $this->variation_tracks_inventory( $variation, $location_id );
				$row_id  = isset( $rows[ (string) $variation->id ] ) ? $rows[ (string) $variation->id ] : 0;
				if ( $sync_inventory ) {
					$columns['is_stock_tracking_enabled'] = $tracks ? 1 : 0;
					$columns['quantity']                  = $tracks ? (int) $this->get_variance_stock_quantity( $variation->id ) : 1;
					if ( $tracks ) {
						$tracking = 1;
					}
				} elseif ( ! $row_id ) {
					$columns['is_stock_tracking_enabled'] = 0;
					$columns['quantity']                  = 0;
				}
				if ( $row_id ) {
					$wpdb->update( 'ec_optionitemquantity', $columns, array( 'optionitemquantity_id' => $row_id ) );
				} else {
					$columns['product_id'] = $product_id;
					$wpdb->insert( 'ec_optionitemquantity', $columns );
					$row_id = (int) $wpdb->insert_id;
				}
				if ( $row_id ) {
					$kept[] = $row_id;
				}
			}
			if ( $kept ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d AND optionitemquantity_id NOT IN ( ' . implode( ',', array_map( 'intval', $kept ) ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
			} else {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
			}
			if ( $sync_inventory ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = %d, show_stock_quantity = 0, ' . $slots_sql . " , square_variation_id = '' WHERE product_id = %d", $tracking, $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $slots_sql is prepared above.
				if ( class_exists( 'wp_easycart_variants' ) ) {
					wp_easycart_variants::forget( $product_id );
					wp_easycart_variants::rollup_stock( $product_id );
				}
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET ' . $slots_sql . ( $is_new ? ', use_optionitem_quantity_tracking = 0' : '' ) . " , square_variation_id = '' WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $slots_sql is prepared above.
				if ( class_exists( 'wp_easycart_variants' ) ) {
					wp_easycart_variants::forget( $product_id );
				}
			}
			return;
		}

		/* No variation, or one: the product itself. Its variation id goes on the product only while Square counts its stock
		 * ( web sales are sent to Square for a product carrying one ), as before. */
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $product_id ) );
		$single  = ( 1 === count( $usable ) ) ? $usable[0] : null;
		$tracked = ( $single && $this->variation_tracks_inventory( $single, $location_id ) );
		$link    = $tracked ? $wpdb->prepare( ', square_variation_id = %s', (string) $single->id ) : '';
		if ( $sync_inventory && $tracked ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = 0, show_stock_quantity = 1, stock_quantity = %d, ' . $slots_sql . $link . ' WHERE product_id = %d', (int) $this->get_variance_stock_quantity( $single->id ), $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $slots_sql and $link are prepared above.
		} elseif ( $sync_inventory ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = 0, show_stock_quantity = 0, ' . $slots_sql . ' WHERE product_id = %d', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $slots_sql is prepared above.
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = 0, ' . $slots_sql . $link . ' WHERE product_id = %d', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $slots_sql and $link are prepared above.
		}
		if ( class_exists( 'wp_easycart_variants' ) ) {
			wp_easycart_variants::forget( $product_id );
		}
	}

	/**
	 * Point a product's store page at its new SKU.
	 *
	 * A store page is created as [ec_store modelnumber="<sku>"], and nothing else rewrites it, so a sync
	 * that changes ec_product.model_number used to leave the page looking for a product that no longer
	 * answers to that name. Only that one attribute is touched; anything else the merchant put on the
	 * page is left exactly as it is.
	 *
	 * @since 6.0.1
	 * @param int    $post_id   The product's ec_store post.
	 * @param string $old_model The SKU the page currently names.
	 * @param string $new_model The SKU the product now has.
	 * @return void
	 */
	function retarget_store_page( $post_id, $old_model, $new_model ) {
		global $wpdb;
		$post_id   = (int) $post_id;
		$old_model = (string) $old_model;
		$new_model = (string) $new_model;
		if ( ! $post_id || '' === $new_model || $old_model === $new_model ) {
			return;
		}
		$content = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM $wpdb->posts WHERE ID = %d AND post_type = 'ec_store'", $post_id ) ); /* 6.0.4: store pages only */
		if ( null === $content || '' === $content ) {
			return;
		}
		$pattern = '/(\[ec_store\b[^\]]*\bmodelnumber\s*=\s*)(["\'])' . preg_quote( $old_model, '/' ) . '\2/i';
		$updated = preg_replace_callback(
			$pattern,
			function( $matches ) use ( $new_model ) {
				return $matches[1] . $matches[2] . $new_model . $matches[2];
			},
			$content
		);
		if ( ! is_string( $updated ) || $updated === $content ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_content = %s, post_modified = NOW( ), post_modified_gmt = UTC_TIMESTAMP( ) WHERE ID = %d", $updated, $post_id ) );
		clean_post_cache( $post_id );
		ec_db::product_cache_changed();
	}

	function variation_tracks_inventory( $variation, $location_id ) {
		if ( ! isset( $variation->item_variation_data ) ) {
			return false;
		}
		$data = $variation->item_variation_data;

		if ( isset( $data->location_overrides ) && is_array( $data->location_overrides ) ) {
			foreach ( $data->location_overrides as $override ) {
				if ( isset( $override->location_id ) && $override->location_id == $location_id
					 && isset( $override->track_inventory ) ) {
					return (bool) $override->track_inventory;
				}
			}
		}

		return isset( $data->track_inventory ) && $data->track_inventory;
	}

	function get_catalog_object( $id ){

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/object/" . rawurlencode( $id ) : "https://connect.squareup.com/v2/catalog/object/" . rawurlencode( $id );
		$gateway_url .= '?include_related_objects=true'; /* 6.0.6: an item comes with its modifier lists */

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2024-03-20'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Get Catalog Object " . $id . " CURL ERROR", $response->get_error_message( ) );
			return;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Get Catalog Object " . $id . " Response", print_r( $response, true ) );
		}

		$object = '';
		$response_data = json_decode( $response['body'] );
		if( isset( $response_data->object ) ){
			$object = $response_data->object;
			$this->remember_modifier_lists( array( $object ) );
		}
		if ( isset( $response_data->related_objects ) ) {
			$this->remember_modifier_lists( $response_data->related_objects );
		}
		return $object;

	}

	function get_image_url( $id ){

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/object/" . $id : "https://connect.squareup.com/v2/catalog/object/" . $id;

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Image CURL ERROR", $response->get_error_message( ) );
			return;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Image Response", print_r( $response, true ) );
		}

		$image = '';
		$response_data = json_decode( $response['body'] );
		if( isset( $response_data->object ) ){
			$image = $response_data->object->image_data->url;
		}
		return $image;

	}

	function get_variance_stock_quantity( $id ){

		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id();

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/inventory/" . $id . '?location_ids[]=' . $location_id : "https://connect.squareup.com/v2/inventory/" . $id . '?location_ids[]=' . $location_id;

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Inventory CURL ERROR", $response->get_error_message( ) );
			return 0;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Inventory Response", print_r( $response, true ) );
		}

		$quantity = 0;
		$response_data = json_decode( $response['body'] );
		if ( isset( $response_data->errors ) ) {
			return 0;
		} else if( isset( $response_data->counts ) && count( $response_data->counts ) > 0 ) {
			for ( $i = 0; $i < count( $response_data->counts ); $i++ ) {
				if ( $response_data->counts[ $i ]->location_id == $location_id ) {
					$quantity = $response_data->counts[ $i ]->quantity;
				}
			}
		}
		return $quantity;

	}
	
	function get_option_set_data( $square_option_id ) {
		
	}

	function has_inventory_scope( ){
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );

		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/inventory/batch-retrieve-changes" : "https://connect.squareup.com/v2/inventory/batch-retrieve-changes";

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Inventory CURL ERROR", $response->get_error_message( ) );
			return false;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Inventory Scope Response", print_r( $response, true ) );
		}

		$response_data = json_decode( $response['body'] );

		if( isset( $response_data->errors ) && count( $response_data->errors ) > 0 && $response_data->errors[0]->code == 'INSUFFICIENT_SCOPES' ){
			return false;
		}
		return true;
	}
	
	/**
	 * One page of the location's inventory counts.
	 *
	 * @param string|false $cursor        Square's cursor for the next page.
	 * @param string|false $updated_after RFC 3339 time: only counts calculated after it ( 6.0.2 ). Honored only with
	 *                                    $incremental, because WP EasyCart PRO 6.0.1 and older pass their last sync time
	 *                                    here but move it on even after a failed run: they keep the full fetch.
	 * @param bool         $incremental   6.0.2: the caller keeps its last sync time only after a run that finished.
	 */
	function get_inventory_results( $cursor, $updated_after = false, $incremental = false ) {
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id(); /* 6.0.4: never '0' ( the panel's default location ) */
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/inventory/counts/batch-retrieve" : "https://connect.squareup.com/v2/inventory/counts/batch-retrieve";

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$gateway_data = array(
			'location_ids' => array( $location_id ),
		);
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}
		if ( $incremental && $updated_after ) {
			$gateway_data['updated_after'] = (string) $updated_after;
		}

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => ( count( $gateway_data ) > 0 ) ? json_encode( $gateway_data ) : '',
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Count Batch Inventory CURL ERROR", $response->get_error_message( ) );
			return false;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Count Batch Inventory Response", print_r( $response, true ) );
		}

		$response_data = json_decode( $response['body'] );

		if( isset( $response_data->errors ) && count( $response_data->errors ) > 0 && $response_data->errors[0]->code == 'INSUFFICIENT_SCOPES' ){
			return false;
		}
		return $response_data;
	}
	
	function get_catalog_list_results( $cursor ) {
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_location_id' ) : get_option( 'ec_option_square_location_id' );
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/catalog/list" : "https://connect.squareup.com/v2/catalog/list";

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);

		$gateway_data = array(
			'types' => 'ITEM',
		);
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url . '?' . http_build_query( $gateway_data ),
			array( 
				'method' => 'GET',
				'headers' => $headr,
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE List Catalog CURL ERROR", $response->get_error_message( ) );
			return false;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square List Catalog Response", print_r( $response, true ) );
		}

		$response_data = json_decode( $response['body'] );

		if( isset( $response_data->errors ) && count( $response_data->errors ) > 0 && $response_data->errors[0]->code == 'INSUFFICIENT_SCOPES' ){
			return false;
		}
		return $response_data;
	}
	
	function get_inventory_updates_results( $cursor, $updated_after ) {
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$location_id = $this->payment_location_id(); /* 6.0.4: never '0' ( the panel's default location ) */
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/inventory/changes/batch-retrieve" : "https://connect.squareup.com/v2/inventory/changes/batch-retrieve";

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);
		
		$gateway_data = array(
			'location_ids' => array( $location_id ),
		);
		if( $cursor ){
			 $gateway_data['cursor'] = $cursor;
		}
		if( $updated_after ){
			 $gateway_data['updated_after'] = $updated_after;
		}

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => ( count( $gateway_data ) > 0 ) ? json_encode( $gateway_data ) : '',
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Updates Batch Inventory CURL ERROR", $response->get_error_message( ) );
			return false;
		}else{
			$this->mysqli->insert_response( 0, 0, "Square Updates Batch Inventory Response", print_r( $response, true ) );
		}

		$response_data = json_decode( $response['body'] );

		if( isset( $response_data->errors ) && count( $response_data->errors ) > 0 && $response_data->errors[0]->code == 'INSUFFICIENT_SCOPES' ){
			return false;
		}
		return $response_data;
	}
	
	/**
	 * Tell Square about a stock change EasyCart made ( the hooks wp_easycart_updated_product_stock and
	 * wp_easycart_updated_optionitem_quantity_value ). A positive quantity was sold: IN_STOCK → SOLD. A negative one came back
	 * ( a refund or a cancelled order restocked ): UNLINKED_RETURN → IN_STOCK, Square's move for returned items that can be
	 * sold again. It is "unlinked" because EasyCart's Square orders carry their own lines, not catalog items, and SOLD is
	 * final in Square. Square takes the quantity as a positive decimal string only ( 6.0.4: a restock sent the number -1,
	 * which Square refused with EXPECTED_STRING; a sale only got through when the quantity happened to be text ).
	 *
	 * @param string    $item_id  Square catalog object id ( the item variation ).
	 * @param int|float $quantity Units sold ( positive ) or put back ( negative ).
	 * @return bool|null Whether Square took the change; null when there was nothing to send.
	 */
	function adjust_inventory( $item_id, $quantity ) {
		$quantity = is_numeric( $quantity ) ? (float) $quantity : 0;
		if ( '' === (string) $item_id || abs( $quantity ) < 0.000005 ) {
			return null;
		}
		$access_token = ( get_option( 'ec_option_square_is_sandbox' ) ) ? get_option( 'ec_option_square_sandbox_access_token' ) : get_option( 'ec_option_square_access_token' );
		$gateway_url = ( get_option( 'ec_option_square_is_sandbox' ) ) ? "https://connect.squareupsandbox.com/v2/inventory/changes/batch-create" : "https://connect.squareup.com/v2/inventory/changes/batch-create";
		$location_id = $this->payment_location_id();

		$headr = array(
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'Authorization' => ' Bearer ' . $access_token,
			'Square-Version' => '2022-05-12'
		);
		
		$sold = ( $quantity > 0 );
		$adjustment = array(
			'catalog_object_id' => (string) $item_id,
			'quantity'          => rtrim( rtrim( number_format( abs( $quantity ), 5, '.', '' ), '0' ), '.' ),
			'from_state'        => ( $sold ) ? 'IN_STOCK' : 'UNLINKED_RETURN',
			'to_state'          => ( $sold ) ? 'SOLD' : 'IN_STOCK',
			'location_id'       => $location_id,
			'occurred_at'       => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		/**
		 * The inventory adjustment sent to Square for a stock change EasyCart made ( e.g. NONE → IN_STOCK to count put-back
		 * stock as received rather than returned ). Quantity stays a positive decimal string.
		 *
		 * @since 6.0.4
		 * @param array     $adjustment Square InventoryAdjustment fields.
		 * @param int|float $quantity   Units sold ( positive ) or put back ( negative ).
		 * @param string    $item_id    Square catalog object id.
		 */
		$adjustment = apply_filters( 'wp_easycart_square_inventory_adjustment', $adjustment, $quantity, $item_id );
		$gateway_data = (object) array(
			'idempotency_key' => uniqid(),
			'changes' => array(
				(object) array(
					'type' => 'ADJUSTMENT',
					'adjustment' => (object) $adjustment,
				),
			),
		);

		$request = new WP_Http;
		$response = $request->request( 
			$gateway_url, 
			array( 
				'method' => 'POST',
				'headers' => $headr,
				'body' => json_encode( $gateway_data ),
				'timeout' => 10
			)
		);
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( 0, 1, "SQUARE Batch Adjust Inventory CURL ERROR", $response->get_error_message( ) );
			return false;
		}
		/* 6.0.4: an answer with errors is logged as an error ( it was logged as a success ). */
		$answer = json_decode( (string) wp_remote_retrieve_body( $response ) );
		$refused = ( ! is_object( $answer ) || ( isset( $answer->errors ) && is_array( $answer->errors ) && count( $answer->errors ) > 0 ) || (int) wp_remote_retrieve_response_code( $response ) >= 400 );
		$this->mysqli->insert_response( 0, ( $refused ) ? 1 : 0, "Square Batch Adjust Inventory Response", json_encode( $gateway_data ) . ' ----- ' . print_r( $response, true ) );

		return ! $refused;
	}

	function allowed_at_location( $object ){
		$this_location_id = $this->payment_location_id();

		if( isset( $object->absent_at_location_ids ) && in_array( $this_location_id, $object->absent_at_location_ids ) )
			return false;

		if( isset( $object->present_at_all_locations ) && $object->present_at_all_locations )
			return true;

		if( isset( $object->present_at_location_ids ) && in_array( $this_location_id, $object->present_at_location_ids ) )
			return true;

		return false;
	}

	/**
	 * Apple Pay on the web for a live Square store. The Square panels' saves call this while digital wallets are on in live mode.
	 * Since 6.0.5 wp_easycart_square_apple_pay sets the domain up ( Square's file served or written into .well-known, the address
	 * checked, then the domain registered with Square ) and the Payments page shows the result; this asks for that check now.
	 *
	 * @return bool Whether Apple Pay was already set up on the domain.
	 */
	function register_domain( ){
		if ( class_exists( 'wp_easycart_square_apple_pay' ) ) {
			return wp_easycart_square_apple_pay::recheck_soon();
		}
		return false;
	}

}

add_action( 'wp_easycart_updated_product_stock', 'wp_easycart_square_adjust_stock_levels', 10, 2 );
function wp_easycart_square_adjust_stock_levels( $product_id, $quantity ) {
	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
	if ( ! $product ) {
		return;
	}
	if ( $product->use_optionitem_quantity_tracking ) {
		return;
	}
	if ( '' == $product->square_variation_id ) {
		return;
	}
	$square = new ec_square();
	$square->adjust_inventory( $product->square_variation_id, $quantity );
}
add_action( 'wp_easycart_updated_optionitem_quantity_value', 'wp_easycart_square_adjust_option_stock_levels', 10, 7 );
function wp_easycart_square_adjust_option_stock_levels( $quantity, $product_id, $optionitem_id_1, $optionitem_id_2, $optionitem_id_3, $optionitem_id_4, $optionitem_id_5 ) {
	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
	if ( ! $product ) {
		return;
	}
	if ( ! $product->use_optionitem_quantity_tracking ) {
		return;
	}
	$optionitem = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d AND optionitem_id_1 = %d AND optionitem_id_2 = %d AND optionitem_id_3 = %d AND optionitem_id_4 = %d AND optionitem_id_5 = %d', $product_id, $optionitem_id_1, $optionitem_id_2, $optionitem_id_3, $optionitem_id_4, $optionitem_id_5 ) );
	if ( ! $optionitem ) {
		return;
	}
	if ( '' == $optionitem->square_id ) {
		return;
	}
	$square = new ec_square();
	$square->adjust_inventory( $optionitem->square_id, $quantity );
}
