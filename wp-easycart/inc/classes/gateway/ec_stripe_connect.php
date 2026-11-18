<?php
class ec_stripe_connect extends ec_gateway {
	private $account_page;

	function process_credit_card() {
		$gateway_url = $this->get_gateway_url();
		$gateway_response = $this->get_gateway_response( $gateway_url, "", array() );
		if( !$gateway_response ) {
			return false;
		} else {
			if ( $this->is_success ) {
				return true;
			} else {
				return false;
			}
		}
	}

	function get_gateway_response( $gateway_url, $gateway_data, $gateway_headers ) {
		if ( get_option( 'ec_option_stripe_order_create_customer' ) && ! isset( $response->error ) && 0 != $this->user->user_id && '' == $this->user->stripe_customer_id ) {
			$customer_id = $this->insert_customer( $this->user, $this->credit_card );
			$this->user->stripe_customer_id = $customer_id;
			$this->mysqli->update_user_stripe_id( $this->user->user_id, $customer_id );

			$card_id = $this->insert_card( $this->user, $this->credit_card );
			$this->user->stripe_customer_card_id = $card_id;

			$response = $this->insert_charge( $this->order_totals, $this->user, $this->credit_card, $this->order_id, true );

		} else if ( get_option( 'ec_option_stripe_order_create_customer' ) && ! isset( $response->error ) && 0 != $this->user->user_id && '' != $this->user->stripe_customer_id ) {
			$this->update_customer( $this->user );

			$card_id = $this->insert_card( $this->user, $this->credit_card );
			$this->user->stripe_customer_card_id = $card_id;

			$response = $this->insert_charge( $this->order_totals, $this->user, $this->credit_card, $this->order_id, true );

		} else {
			$response = $this->insert_charge( $this->order_totals, $this->user, $this->credit_card, $this->order_id, false );
		}

		$this->handle_gateway_response( $response );

		if ( $this->is_success ) {
			$this->mysqli->update_order_stripe_charge_id( $this->order_id, $response->id );
			return true;
		} else {
			return false;
		}
	}

	function get_gateway_url( $card = '' ) {
		if ( is_string( $card ) && 'pm_' == substr( $card, 0, 3 ) ) {
			return 'https://api.stripe.com/v1/payment_intents';
		}
		return 'https://api.stripe.com/v1/charges';
	}

	function handle_gateway_response( $response ) {
		if( '' == $response || isset( $response->error ) ) {
			$status = $response->error;
			$this->is_success = 0;
		}else{
			$this->is_success = 1;
		}

		$this->mysqli->insert_response( $this->order_id, ! $this->is_success, 'Stripe', print_r( $response, true ) );

		if ( ! $this->is_success ) {
			$this->error_message = $response->error->message;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC CHARGE FUNCTIONS
	////////////////////////////////////////////////
	public function insert_charge( $order_totals, $user, $card, $order_id, $token_used = false ) {
		$gateway_data = $this->get_insert_charge_data( $order_totals, $user, $card, $order_id, $token_used );
		$response = $this->call_stripe( $this->get_gateway_url( $card ), $gateway_data );
		$json = json_decode( $response );
		if( isset( $json->error ) ) {
			$GLOBALS['ec_cart_data']->cart_data->card_error = $json->error->message;
		} else {
			$GLOBALS['ec_cart_data']->cart_data->card_error = '';
		}
		$GLOBALS['ec_cart_data']->save_session_to_db();
		return $json;
	}

	public function get_charge( $charge_id ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/charges/' . $charge_id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	/**
	 * An event as Stripe has it ( the webhook reads an unsigned event back before acting on it ).
	 *
	 * @since 6.0.2
	 * @param string $event_id Event id.
	 * @return object|false
	 */
	public function get_event( $event_id ) {
		if ( ! is_string( $event_id ) || ! preg_match( '/^evt_[A-Za-z0-9_]+$/', $event_id ) ) {
			return false;
		}
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/events/' . $event_id, array() );
		$json = json_decode( $response );
		if ( '' != $response && is_object( $json ) && ! isset( $json->error ) ) {
			return $json;
		}
		return false;
	}

	public function refund_charge( $charge_id, $amount ) {
		$data = $this->get_refund_charge_data( $charge_id, $amount );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/charges/' . $charge_id . '/refund', $data );
		$json = json_decode( $response );

		$this->mysqli->insert_response( $this->order_id, 0, 'Stripe Refund', print_r( $json, true ) );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function capture_charge( $charge_id, $amount ) {
		$data = $this->get_capture_charge_data( $charge_id, $amount );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/charges/' . $charge_id . '/capture', $data );
		$json = json_decode( $response );
		if( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_charge_list( $limit, $offset, $customer_id = 0, $starting_after = NULL ) {
		$data = $this->get_charge_list_data( $limit, $offset, $customer_id, $starting_after );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/charges', $data );
		$json = json_decode( $response );

		if( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	/**
	 * A charge's refunds, newest first ( the webhook reads the reason Stripe records for a refund made outside WP EasyCart;
	 * charges from API 2022-11-15 on no longer carry their refunds list ).
	 *
	 * @since 6.0.2
	 * @param string $charge_id Charge id.
	 * @param int    $limit     How many.
	 * @return object|false Stripe list ( data[] ).
	 */
	public function get_charge_refunds( $charge_id, $limit = 3 ) {
		if ( ! is_string( $charge_id ) || ! preg_match( '/^(ch|py)_[A-Za-z0-9_]+$/', $charge_id ) ) {
			return false;
		}
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/refunds', array( 'charge' => $charge_id, 'limit' => max( 1, min( 10, (int) $limit ) ) ) );
		$json     = json_decode( $response );
		if ( '' != $response && is_object( $json ) && ! isset( $json->error ) ) {
			return $json;
		}
		return false;
	}

	public function get_refund_list( $limit = 100, $starting_after = NULL ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/refunds', array( 'limit' => $limit, 'starting_after' => $starting_after ) );
		$json = json_decode( $response );

		if( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC SUBSCRIPTION FUNCTIONS
	////////////////////////////////////////////////
	public function insert_subscription( $product, $user, $card, $coupon = NULL, $prorate = true, $trial_end = NULL, $quantity = 1, $tax_rate = 0.00, $subscription_options = array(), $tax_rates = array(), $subscription_option_quantities = array(), $shipping_plan_id = false ) {
		$data = $this->get_insert_subscription_data( $product, $user, $card, $coupon, $prorate, $trial_end, $quantity, $tax_rate, $subscription_options, $tax_rates, $subscription_option_quantities, $shipping_plan_id );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/subscriptions', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			$GLOBALS['ec_cart_data']->cart_data->card_error = '';
			$GLOBALS['ec_cart_data']->save_session_to_db();
			return $json;
		} else {
			$GLOBALS['ec_cart_data']->cart_data->card_error = $json->error->message;
			$GLOBALS['ec_cart_data']->save_session_to_db();
			return false;
		}
	}

	public function get_subscription( $customer_id, $subscription_id ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/customers/' . $customer_id . '/subscriptions/' . $subscription_id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_subscription_list( $customer_id = NULL, $product_id = NULL, $ending_before = NULL, $starting_after = NULL, $limit = 10, $status = NULL ) {
		$vars = array(
			'limit' => $limit
		);
		if ( isset( $customer_id ) ) {
			$vars['customer'] = $customer_id;
		}
		if ( isset( $product_id ) ) {
			$vars['plan'] = $product_id;
		}
		if ( isset( $ending_before ) ) {
			$vars['ending_before'] = $ending_before;
		}
		if ( isset( $starting_after ) ) {
			$vars['starting_after'] = $starting_after;
		}
		if ( isset( $status ) ) {
			$vars['status'] = $status;
		}
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/subscriptions', $vars );
		$json = json_decode( $response );

		if( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_subscription( $product, $user, $card = NULL, $subscription_id = NULL, $coupon = NULL, $prorate = true, $trial_end = NULL, $quantity = 1, $subscription_item_id = false ) {
		$data = $this->get_update_subscription_data( $product, $user, $card, $coupon, $prorate, $trial_end, $quantity, $subscription_item_id );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/subscriptions/' . $subscription_id, $data );
		$json = json_decode( $response );

		$this->mysqli->insert_response( $this->order_id, 0, 'Stripe Update Subscription ' . $subscription_id, print_r( $response, true ) );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function cancel_subscription( $user, $subscription_id, $cancel_at_end_of_current_period = 'false' ) {
		$response = $this->call_stripe_delete( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/subscriptions/' . $subscription_id );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	/**
	 * The subscription checkout can take its card in Stripe's Payment Element ( 6.0.3 ): this class attaches a payment method
	 * ( pm_ ) to the customer and bills the subscription to it. ec_cartpage::subscription_payment_element_ready() asks.
	 *
	 * @since 6.0.3
	 * @return bool
	 */
	public function accepts_payment_methods() {
		return true;
	}

	/**
	 * One Stripe API request ( 6.0.3 ): wp_easycart_subscription_changes uses it for invoice previews, pending updates and
	 * subscription schedules.
	 *
	 * @param string $method GET | POST | DELETE.
	 * @param string $path   Path under /v1/, such as 'subscriptions/sub_123'.
	 * @param array  $data   Parameters.
	 * @return object|WP_Error Stripe's answer, or WP_Error with Stripe's code and message.
	 */
	public function api( $method, $path, $data = array() ) {
		$url    = 'https://api.stripe.com/v1/' . ltrim( (string) $path, '/' );
		$method = strtoupper( (string) $method );
		if ( 'GET' === $method ) {
			$response = $this->call_stripe_get( $url, (array) $data );
		} elseif ( 'DELETE' === $method ) {
			$response = $this->call_stripe_delete( $url );
		} else {
			$response = $this->call_stripe( $url, (array) $data );
		}
		$json = json_decode( (string) $response );
		if ( '' === (string) $response || ! is_object( $json ) ) {
			return new WP_Error( 'stripe_unreachable', 'Stripe did not answer.' );
		}
		if ( isset( $json->error ) ) {
			return new WP_Error( ( isset( $json->error->code ) && '' !== (string) $json->error->code ) ? (string) $json->error->code : 'stripe_error', isset( $json->error->message ) ? (string) $json->error->message : 'Stripe refused the request.', $json->error );
		}
		return $json;
	}

	public function get_active_subscription_list( $user, $limit = 25, $offset = 0 ) {
		$data = $this->get_subscription_list_data( $user, $limit, $offset );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/subscriptions', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function set_subscription_payment_method( $payment_method, $stripe_subscription_info, $subscription, $quantity ) {
		$data = array(
			'default_payment_method' => $payment_method,
			'items' => array(
				array(
					'id' => $stripe_subscription_info->items->data[0]->id,
					'quantity' => $quantity,
					//'plan' => $subscription->subscription_unique_id
				)
			)
		);
		$response = $this->call_stripe( 'https://api.stripe.com/v1/subscriptions/' . $subscription->stripe_subscription_id, $data );
		$json = json_decode( $response );

		$this->mysqli->insert_response( $this->order_id, 0, 'Stripe Update Subscription ' . $subscription->stripe_subscription_id, print_r( $response, true ) );

		if( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC CUSTOMER FUNCTIONS
	////////////////////////////////////////////////
	public function insert_customer( $user, $card = NULL, $account_balance = 0 ) {
		$data = $this->get_insert_customer_data( $user, $card, $account_balance );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json->id;
		} else {
			return false;
		}
	}

	public function insert_quick_customer( $payment_id ) {
		$payment_intent = $this->get_payment_intent( $payment_id );
		if ( isset( $payment_intent->charges->data[0]->billing_details ) ) {
			$data = array(
				'description' => $payment_intent->charges->data[0]->billing_details->name,
				'email' => $payment_intent->charges->data[0]->billing_details->email,
				'name' => $payment_intent->charges->data[0]->billing_details->name,
				'payment_method' => $payment_intent->payment_method
			);
		} else {
			$data = array(
				'description' => $GLOBALS['ec_cart_data']->cart_data->billing_first_name . ' ' . $GLOBALS['ec_cart_data']->cart_data->billing_last_name . ' - ' . $order_id,
				'email' => $GLOBALS['ec_cart_data']->cart_data->email,
				'name' => $GLOBALS['ec_cart_data']->cart_data->billing_first_name . ' ' . $GLOBALS['ec_cart_data']->cart_data->billing_last_name,
				'payment_method' => $payment_intent->payment_method
			);
		}
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json->id;
		} else {
			return false;
		}
	}

	public function insert_guest_customer( $payment_id, $order_id ) {
		$payment_intent = $this->get_payment_intent( $payment_id );
		if ( isset( $payment_intent->charges->data[0]->billing_details ) ) {
			$data = array(
				'description' => $payment_intent->charges->data[0]->billing_details->name . ' - ' . $order_id,
				'email' => $payment_intent->charges->data[0]->billing_details->email,
				'name' => $payment_intent->charges->data[0]->billing_details->name,
				'payment_method' => $payment_intent->payment_method
			);
		} else {
			$data = array(
				'description' => $GLOBALS['ec_cart_data']->cart_data->billing_first_name . ' ' . $GLOBALS['ec_cart_data']->cart_data->billing_last_name . ' - ' . $order_id,
				'email' => $GLOBALS['ec_cart_data']->cart_data->email,
				'name' => $GLOBALS['ec_cart_data']->cart_data->billing_first_name . ' ' . $GLOBALS['ec_cart_data']->cart_data->billing_last_name,
				'payment_method' => $payment_intent->payment_method
			);
		}
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json->id;
		} else {
			return false;
		}
	}

	public function get_customer( $user ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_customer( $user, $account_balance = 0, $default_source = NULL ) {
		$data = $this->get_update_customer_data( $user, $account_balance, $default_source );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function delete_customer( $user ) {
		$response = $this->call_stripe_delete( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_customer_list( $limit = 25, $offset = 0 ) {
		$data = $this->get_customer_list_data( $limit, $offset );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/customers', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC PRODUCT FUNCTIONS
	////////////////////////////////////////////////
	public function insert_product( $product ) {
		$data = $this->get_insert_product_data( $product );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/products', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_product( $product ) {
		$data = $this->get_update_product_data( $product );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/products/' . $product->stripe_product_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_product( $product_id ){
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/products/' . $product_id, array() );
		$json = json_decode( $response );

		if ( ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC PRICE FUNCTIONS
	////////////////////////////////////////////////
	public function insert_price( $product, $nickname = '' ){
		$data = $this->get_insert_price_data( $product, $nickname );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/prices', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_price( $product ){
		$data = $this->get_update_price_data( $product );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/prices/' . $product->stripe_default_price_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_price( $price_id ){
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/prices/' . $price_id, array() );
		$json = json_decode( $response );

		if ( ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC PLAN FUNCTIONS
	////////////////////////////////////////////////
	public function insert_plan( $product ) {
		$data = $this->get_insert_plan_data( $product );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/plans', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_plan( $product ) {
		$data = $this->get_get_plan_data( $product );
		if ( ! isset( $product->subscription_unique_id ) ) {
			return false;
		}
		$response = $this->call_stripe( 'https://api.stripe.com/v1/plans/' . $product->subscription_unique_id, $data );
		$json = json_decode( $response );

		if ( ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_plan( $product ) {
		$data = $this->get_update_plan_data( $product );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/plans/' . $product->subscription_unique_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function delete_plan( $product ) {
		$response = $this->call_stripe_delete( 'https://api.stripe.com/v1/plans/' . $product->subscription_unique_id );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_plan_list( $limit = 25, $offset = 0 ) {
		$data = $this->get_plan_list_data( $product );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/plans', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function insert_shipping_as_plan( $product, $shipping_rate ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		if ( isset( $product->stripe_product_id ) && '' != $product->stripe_product_id ) {
			$product_id = $product->stripe_product_id;
		} else if ( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}
		$data = array(
			'id' => rand( 1000000, 9999999 ),
			'amount' => number_format( $shipping_rate * 100, 0, '', '' ),
			'currency' => $currency,
			'interval' => $this->convert_period_to_name( $product->subscription_bill_period ), //week, month, or year
			'interval_count' => $product->subscription_bill_length,
			'product' => $product_id,
			'nickname' => wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ),
			'trial_period_days' => $product->trial_period_days
		);
		$response = $this->call_stripe( 'https://api.stripe.com/v1/plans', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function insert_option_as_plan( $product, $option_item ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		$option = $GLOBALS['ec_options']->get_option( $option_item->option_id );
		$optionitem_name = $option->option_label;
		$name_types = array( 'basic-swatch', 'basic-combo', 'checkbox', 'combo', 'swatch', 'grid', 'radio' );
		if ( in_array( $option->option_type, $name_types ) ) {
			$optionitem_name = $option_item->optionitem_name;
		}
		$price = 0;
		if ( $option_item->optionitem_price > 0 ) {
			$price = $option_item->optionitem_price;
		} else if ( $option_item->optionitem_price_onetime > 0 ) {
			$price = $option_item->optionitem_price_onetime;
		} else if ( $option_item->optionitem_price_override > 0 ) {
			$price = $option_item->optionitem_price_override;
		}
		if ( isset( $product->stripe_product_id ) && '' != $product->stripe_product_id ) {
			$product_id = $product->stripe_product_id;
		} else if ( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}
		$data = array(
			'id' => rand( 1000000, 9999999 ),
			'amount' => number_format( $price * 100, 0, '', '' ),
			'currency' => $currency,
			'interval' => $this->convert_period_to_name( $product->subscription_bill_period ), //week, month, or year
			'interval_count' => $product->subscription_bill_length,
			'product' => $product_id,
			'nickname' => wp_easycart_language( )->convert_text( $optionitem_name ),
			'trial_period_days' => $product->trial_period_days
		);
		$response = $this->call_stripe( 'https://api.stripe.com/v1/plans', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC CARDS FUNCTIONS
	////////////////////////////////////////////////
	public function insert_card( $user, $card ) {
		$data = $this->get_insert_card_data( $user, $card );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/cards', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json->id;
		} else {
			return false;
		}
	}

	public function get_card( $user, $card_id ) {
		$data = $this->get_get_card_data( $user, $card_id );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/cards/' . $card_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_card( $user, $exp_month = NULL, $exp_year = NULL, $card_name = NULL ) {
		$data = $this->get_update_card_data( $user, $exp_month, $exp_year, $card_name );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/cards/' . $card_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function delete_card( $user, $card_id ) {
		$response = $this->call_stripe_delete( 'https://api.stripe.com/v1/customers/' . $user->stripe_customer_id . '/cards/' . $card_id );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_card_list( $customer_id, $limit = 25, $offset = 0 ) {
		$data = $this->get_card_list_data( $customer_id, $limit, $offset );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/payment_methods', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_payment_method( $payment_method_id ) {
		$data = array();
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/payment_methods/' . $payment_method_id, $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC SUBSCRIPTION COUPONS FUNCTIONS
	////////////////////////////////////////////////
	public function insert_coupon( $coupon ) {
		$data = $this->get_insert_coupon_data( $coupon );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/coupons', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json->id;
		} else {
			return false;
		}
	}

	public function get_coupon( $coupon_id ) {
		$response = $this->call_stripe( 'https://api.stripe.com/v1/coupons/' . $coupon_id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function delete_coupon( $coupon_id ) {
		$response = $this->call_stripe_delete( 'https://api.stripe.com/v1/coupons/' . $coupon_id );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return true;
		} else {
			return false;
		}
	}

	public function get_coupon_list( $limit, $offset ) {
		$data = $this->get_coupon_list_data( $limit, $offset );
		$response = $this->call_stripe( 'https://api.stripe.com/v1/coupons', $data );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC EVENT FUNCTIONS
	////////////////////////////////////////////////
	public function get_event_list( $type, $limit ) {
		$data = $this->get_event_list_data( $type, $limit );
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/events', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC BALANCE FUNCTIONS
	////////////////////////////////////////////////
	public function get_balance() {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/balance', array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_balance_history( $transfer_id, $starting_after = false ) {
		$data = array( 
			'payout' => $transfer_id,
			'limit' => '100',
		);
		if ( $starting_after ) {
			$data['starting_after'] = $starting_after;
		}
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/balance/history', $data );
		$json = json_decode( $response );

		if ( '' != $response && !isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_balance_transaction( $id ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/balance/history/' . $id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC TRANSFERS FUNCTIONS
	////////////////////////////////////////////////
	public function get_transfer( $id ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/payouts/' . $id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_transfer_list( $status = NULL, $limit = 100, $starting_after = NULL, $ending_before = NULL ) {
		$response = $this->call_stripe_get(
			'https://api.stripe.com/v1/payouts',
			array(
				'status' => $status,
				'limit' => $limit,
				'starting_after' => $starting_after,
				'ending_before' => $ending_before
			)
		);
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC TRANSFERS FUNCTIONS
	////////////////////////////////////////////////
	public function get_dispute( $id ) {
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/disputes/' . $id, array() );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function get_dispute_list( $limit = 100, $starting_after = NULL ) {
		$response = $this->call_stripe_get(
			'https://api.stripe.com/v1/disputes',
			array(
				'limit' => $limit,
				'starting_after' => $starting_after
			)
		);
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function update_customer_payment_method( $token_id, $customer_id ) {
		$response = $this->call_stripe( 'https://api.stripe.com/v1/customers/' . $customer_id, array( 'source' => $token_id ) );
		$json = json_decode( $response );

		if ( '' != $response && ! isset( $json->error ) ) {
			return $json;
		} else {
			return false;
		}
	}

	public function attach_payment_method( $payment_id, $customer ) {
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_methods/" . $payment_id . '/attach', array( 'customer' => $customer->stripe_customer_id ) );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function detach_payment_method( $payment_id ){
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_methods/" . $payment_id . '/detach', array( ) );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function set_default_payment_method( $payment_id, $customer ){
		$response = $this->call_stripe( 
			"https://api.stripe.com/v1/customers/" . $customer->stripe_customer_id, 
			array( 
				'invoice_settings' => array(
					'default_payment_method' => $payment_id
				)
			)
		);
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function subscription_update_default_card( $subscription_id, $payment_id ){
		$response = $this->call_stripe( 
			"https://api.stripe.com/v1/subscriptions/" . $subscription_id, 
			array( 
				'default_payment_method' => $payment_id,
				"expand" => array(
					"latest_invoice.payment_intent"
				)
			)
		);
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}


	////////////////////////////////////////////////
	// PUBLIC PAYMENT INTENT FUNCTIONS
	////////////////////////////////////////////////
	/**
	 * True when Stripe rejected the request because the customer id we sent
	 * does not exist on the connected account ( "No such customer: cus_..." ).
	 * Happens after a merchant reconnects to a different Stripe account or
	 * flips test <-> live while ec_user still holds the old customer id.
	 */
	private function is_missing_customer_error( $json ) {
		return is_object( $json ) && isset( $json->error ) && isset( $json->error->code ) && 'resource_missing' == $json->error->code && isset( $json->error->param ) && 'customer' == $json->error->param;
	}

	/**
	 * Re-create the Stripe customer for the current shopper and store the new
	 * id on ec_user. Returns the
	 * new customer id, or '' when the shopper is a guest or Stripe refused, in
	 * which case the caller should retry without the customer param.
	 */
	private function recover_missing_customer() {
		$user = isset( $GLOBALS['ec_user'] ) ? $GLOBALS['ec_user'] : false;
		if ( ! $user || ! isset( $user->user_id ) || 0 == $user->user_id ) {
			return '';
		}
		$db = new ec_db();
		$db->insert_response( 0, 1, 'STRIPE Customer', 'Stored Stripe customer ' . $user->stripe_customer_id . ' does not exist on the connected Stripe account. Re-creating the customer for user ' . $user->user_id . '.' );
		$new_customer_id = $this->insert_customer( $user );
		$new_customer_id = $new_customer_id ? $new_customer_id : '';
		$user->stripe_customer_id = $new_customer_id;
		$db->update_user_stripe_id( $user->user_id, $new_customer_id );
		return $new_customer_id;
	}

	/**
	 * Retry a payment-intent request once after a missing-customer error:
	 * with a freshly created customer when possible, otherwise without one.
	 * Returns the decoded retry response, or false when Stripe returned nothing.
	 */
	private function retry_without_missing_customer( $url, $data ) {
		$new_customer_id = $this->recover_missing_customer();
		if ( '' != $new_customer_id ) {
			$data['customer'] = $new_customer_id;
		} else {
			unset( $data['customer'] );
		}
		$response = $this->call_stripe( $url, $data );
		return ( '' != $response ) ? json_decode( $response ) : false;
	}

	public function create_payment_intent( $order_totals ){
		$data = $this->get_create_payment_intent_data( $order_totals );
		$data['capture_method'] = apply_filters( 'wp_easycart_stripe_capture_method', "automatic" );
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_intents", $data );
		if( '' != $response ) {
			$json = json_decode( $response );
			if ( isset( $data['customer'] ) && $this->is_missing_customer_error( $json ) ) {
				$json = $this->retry_without_missing_customer( "https://api.stripe.com/v1/payment_intents", $data );
				if ( ! $json ) {
					return false;
				}
			}
			if ( isset( $json->error ) && ( isset( $json->error->code ) && 'payment_intent_invalid_parameter' == $json->error->code ) || ( isset( $json->error->type ) && 'invalid_request_error' == $json->error->type ) ) {
				if ( apply_filters( 'wp_easycart_stripe_payment_methods_type_enabled', true ) ) {
					$data['payment_method_types'] = array( 'card' );
				}
				$response2 = $this->call_stripe( "https://api.stripe.com/v1/payment_intents", $data );
				if( '' != $response2 ) {
					return json_decode( $response2 );
				} else {
					return false;
				}
			} else {
				return $json;
			}
		} else {
			return false;
		}
	}

	public function update_payment_intent_total( $id, $order_totals ){
		if ( ! isset( $id ) || '' == $id ) {
			return false;
		}
		$data = $this->get_create_payment_intent_data( $order_totals );
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_intents/" . $id, $data );
		if( '' != $response ) {
			$json = json_decode( $response );
			if ( isset( $data['customer'] ) && $this->is_missing_customer_error( $json ) ) {
				$json = $this->retry_without_missing_customer( "https://api.stripe.com/v1/payment_intents/" . $id, $data );
				if ( ! $json ) {
					return false;
				}
			}
			if ( isset( $json->error ) && ( isset( $json->error->code ) && 'payment_intent_invalid_parameter' == $json->error->code ) || ( isset( $json->error->type ) && 'invalid_request_error' == $json->error->type ) ) {
				if ( apply_filters( 'wp_easycart_stripe_payment_methods_type_enabled', true ) ) {
					$data['payment_method_types'] = array( 'card' );
				}
				/* 6.0.2: the retry updates the same intent. It posted to the create endpoint, which left a new intent with no order
				   description behind on every refused update ( and a pay link could hand that one to the shopper ). */
				$response2 = $this->call_stripe( "https://api.stripe.com/v1/payment_intents/" . $id, $data );
				$json2     = ( '' != $response2 ) ? json_decode( $response2 ) : null;
				return ( is_object( $json2 ) && ! isset( $json2->error ) ) ? $json2 : false;
			} else {
				return $json;
			}
		} else {
			return false;
		}
	}

	public function confirm_payment_intent( $id, $return_url ){
		if ( ! isset( $id ) || '' == $id ) {
			return false;
		}
		$data = $this->get_confirm_payment_intent_data( $id, $return_url );
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_intents/" . $id . "/confirm", $data );
		$json = json_decode( $response );

		if( $response != "" && ! isset( $json->error ) ) {
			$GLOBALS['ec_stripe_payment_intent'] = $json;
			return $json;
		} else {
			return false;
		}
	}

	public function update_payment_intent_description( $id, $description ){
		if ( ! isset( $id ) || '' == $id ) {
			return false;
		}
		$data = $this->get_update_payment_intent_description_data( $description );
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_intents/" . $id, $data );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) ) {
			$GLOBALS['ec_stripe_payment_intent'] = $json;
			return $json;
		} else {
			return false;
		}
	}

	public function update_payment_intent_customer( $id, $customer_id ){
		if ( ! isset( $id ) || '' == $id ) {
			return false;
		}
		$data = $this->get_update_payment_intent_customer_data( $customer_id );
		$response = $this->call_stripe( "https://api.stripe.com/v1/payment_intents/" . $id, $data );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) ) {
			$GLOBALS['ec_stripe_payment_intent'] = $json;
			return $json;
		} else {
			return false;
		}
	}

	public function get_payment_intent( $id ){
		if ( ! isset( $id ) || '' == $id ) {
			return false;
		}
		if ( isset( $GLOBALS['ec_stripe_payment_intent'] ) && $GLOBALS['ec_stripe_payment_intent']->id == $id ) {
			return $GLOBALS['ec_stripe_payment_intent'];
		}
		$response = $this->call_stripe_get( "https://api.stripe.com/v1/payment_intents/" . $id, array( ) );
		$json = json_decode( $response );
		if( $response != "" && !isset( $json->error ) ) {
			$GLOBALS['ec_stripe_payment_intent'] = $json;
			return $json;
		} else {
			return false;
		}
	}

	/**
	 * Cancel a payment intent, so a client secret already on a page can no longer confirm a card
	 * ( checkout protection pauses a session this way ).
	 *
	 * @since 6.0.2
	 * @param string $id Payment intent id.
	 * @return bool Cancelled.
	 */
	public function cancel_payment_intent( $id ) {
		if ( '' == (string) $id ) {
			return false;
		}
		$response = $this->call_stripe( 'https://api.stripe.com/v1/payment_intents/' . rawurlencode( (string) $id ) . '/cancel', array( 'cancellation_reason' => 'abandoned' ) );
		$json     = json_decode( $response );
		if ( isset( $GLOBALS['ec_stripe_payment_intent'] ) && is_object( $GLOBALS['ec_stripe_payment_intent'] ) && isset( $GLOBALS['ec_stripe_payment_intent']->id ) && $GLOBALS['ec_stripe_payment_intent']->id == $id ) {
			unset( $GLOBALS['ec_stripe_payment_intent'] );
		}
		return ( '' != $response && is_object( $json ) && ! isset( $json->error ) );
	}

	/**
	 * Fetch a setup intent ( checkout protection reads its last_setup_error ).
	 *
	 * @since 6.0.2
	 * @param string $id Setup intent id.
	 * @return object|false
	 */
	public function get_setup_intent( $id ) {
		if ( '' == (string) $id ) {
			return false;
		}
		$response = $this->call_stripe_get( 'https://api.stripe.com/v1/setup_intents/' . rawurlencode( (string) $id ), array() );
		$json     = json_decode( $response );
		return ( '' != $response && is_object( $json ) && ! isset( $json->error ) ) ? $json : false;
	}

	/**
	 * Cancel a setup intent, so a client secret already on the My Account card form can no longer check cards.
	 *
	 * @since 6.0.2
	 * @param string $id Setup intent id.
	 * @return bool Cancelled.
	 */
	public function cancel_setup_intent( $id ) {
		if ( '' == (string) $id ) {
			return false;
		}
		$response = $this->call_stripe( 'https://api.stripe.com/v1/setup_intents/' . rawurlencode( (string) $id ) . '/cancel', array( 'cancellation_reason' => 'abandoned' ) );
		$json     = json_decode( $response );
		return ( '' != $response && is_object( $json ) && ! isset( $json->error ) );
	}

	public function create_setup_intent( $customer_id = false ){
		$data = array(
			'payment_method_types' => array( 'card' )
		);
		if( $customer_id ){
			$data['customer'] = $customer_id;
		}
		$response = $this->call_stripe( "https://api.stripe.com/v1/setup_intents", $data );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function update_setup_intent( $setup_intent_id, $customer_id ){
		$data = array(
			'customer' => $customer_id
		);
		$response = $this->call_stripe( "https://api.stripe.com/v1/setup_intents/" . $setup_intent_id, $data );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function get_connect_account() {
		$is_sandbox = get_option( 'ec_option_stripe_connect_use_sandbox' );
		$account_id = ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_user_id' ) : get_option( 'ec_option_stripe_connect_production_user_id' );
		$response = $this->call_stripe_get( "https://api.stripe.com/v1/accounts/" . $account_id, array() );
		if( '' != $response ) {
			return json_decode( $response );
		} else {
			return false;
		}
	}

	////////////////////////////////////////////////
	// PUBLIC TAX RATE FUNCTIONS
	////////////////////////////////////////////////
	public function add_taxrate( $display_name, $tax_rate, $jurisdiction = '', $inclusive = false ){
		$data = $this->get_add_taxrate_data( $display_name, $tax_rate, $jurisdiction, $inclusive );
		$response = $this->call_stripe( "https://api.stripe.com/v1/tax_rates", $data );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	public function get_taxrate( $taxrate_id ){
		$response = $this->call_stripe_get( "https://api.stripe.com/v1/tax_rates/" . $taxrate_id, array( ) );
		$json = json_decode( $response );

		if( $response != "" && !isset( $json->error ) )
			return $json;
		else
			return false;
	}

	////////////////////////////////////////////////
	// PRIVATE MAIN STRIPE CALL
	////////////////////////////////////////////////
	private function call_stripe( $gateway_url, $gateway_data ){

		$app_info = array(
			'name' 		=> 'WordPress EasyCart',
			'version' 	=> EC_CURRENT_VERSION,
			'url' 		=> 'https://www.wpeasycart.com'
		);

		$is_sandbox = get_option( 'ec_option_stripe_connect_use_sandbox' );
		$api_key = apply_filters( 'wp_easycart_stripe_connect_api_key', ( ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_access_token' ) : get_option( 'ec_option_stripe_connect_production_access_token' ) ) );
		$account_id = ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_user_id' ) : get_option( 'ec_option_stripe_connect_production_user_id' );

		$headr = array( 
			'User-Agent' => $this->_formatAppInfo( $app_info ),
			'Authorization' => 'Bearer ' . $api_key,
			'Stripe-Account' => $account_id,
			'Stripe-Version' => '2022-11-15'
		);

		$request = new WP_Http;
		$request_args = array( 
			'method' => 'POST',
			'headers' => $headr,
			'body' => http_build_query( $gateway_data ),
			'timeout' => 30
		);
		$response = $request->request( $gateway_url, $request_args );
		if( is_wp_error( $response ) && $this->is_stripe_ssl_failure_message( $response->get_error_message( ) ) && $this->get_stripe_fallback_ca_bundle( ) ){
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe SSL Retry", "Primary CA bundle failed (" . $response->get_error_message( ) . "), retrying with plugin fallback CA bundle." );
			$request_args['sslcertificates'] = $this->get_stripe_fallback_ca_bundle( );
			$response = $request->request( $gateway_url, $request_args );
		}
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( $this->order_id, 1, "STRIPE CURL ERROR", $response->get_error_message( ) );
			$this->log_stripe_connection_error( $response->get_error_code( ) . ': ' . $response->get_error_message( ) );
			$response = array( 'body' => '', "error" => $response->get_error_message( ) );
		}else{
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe Response", print_r( $response, true ) );
			$this->clear_stripe_connection_error( );
		}

		return $response['body'];

	}

	private function call_stripe_get( $gateway_url, $gateway_data ){

		$app_info = array(
			'name' 		=> 'WordPress EasyCart',
			'version' 	=> EC_CURRENT_VERSION,
			'url' 		=> 'https://www.wpeasycart.com'
		);

		$is_sandbox = get_option( 'ec_option_stripe_connect_use_sandbox' );
		$api_key = apply_filters( 'wp_easycart_stripe_connect_api_key', ( ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_access_token' ) : get_option( 'ec_option_stripe_connect_production_access_token' ) ) );
		$account_id = ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_user_id' ) : get_option( 'ec_option_stripe_connect_production_user_id' );

		$headr = array( 
			'User-Agent' => $this->_formatAppInfo( $app_info ),
			'Authorization' => 'Bearer ' . $api_key,
			'Stripe-Account' => $account_id,
			'Stripe-Version' => '2022-11-15'
		);

		$request = new WP_Http;
		$request_args = array( 
			'method' => 'GET',
			'headers' => $headr,
			'timeout' => 30
		);
		$response = $request->request( $gateway_url . "?" . http_build_query( $gateway_data ), $request_args );
		if( is_wp_error( $response ) && $this->is_stripe_ssl_failure_message( $response->get_error_message( ) ) && $this->get_stripe_fallback_ca_bundle( ) ){
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe SSL Retry", "Primary CA bundle failed (" . $response->get_error_message( ) . "), retrying with plugin fallback CA bundle." );
			$request_args['sslcertificates'] = $this->get_stripe_fallback_ca_bundle( );
			$response = $request->request( $gateway_url . "?" . http_build_query( $gateway_data ), $request_args );
		}
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( $this->order_id, 1, "STRIPE GET CURL ERROR", $response->get_error_message( ) );
			$this->log_stripe_connection_error( $response->get_error_code( ) . ': ' . $response->get_error_message( ) );
			$response = array( 'body' => '', "error" => $response->get_error_message( ) );
		}else{
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe Get Response", print_r( $response, true ) );
			$this->clear_stripe_connection_error( );
		}

		return $response['body'];

	}

	private function call_stripe_delete( $gateway_url ){

		$app_info = array(
			'name' 		=> 'WordPress EasyCart',
			'version' 	=> EC_CURRENT_VERSION,
			'url' 		=> 'https://www.wpeasycart.com'
		);

		$is_sandbox = get_option( 'ec_option_stripe_connect_use_sandbox' );
		$api_key = apply_filters( 'wp_easycart_stripe_connect_api_key', ( ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_access_token' ) : get_option( 'ec_option_stripe_connect_production_access_token' ) ) );
		$account_id = ( $is_sandbox ) ? get_option( 'ec_option_stripe_connect_sandbox_user_id' ) : get_option( 'ec_option_stripe_connect_production_user_id' );

		$headr = array( 
			'User-Agent' => $this->_formatAppInfo( $app_info ),
			'Authorization' => 'Bearer ' . $api_key,
			'Stripe-Account' => $account_id,
			'Stripe-Version' => '2022-11-15'
		);

		$request = new WP_Http;
		$request_args = array( 
			'method' => 'DELETE',
			'headers' => $headr,
			'timeout' => 30
		);
		$response = $request->request( $gateway_url, $request_args );
		if( is_wp_error( $response ) && $this->is_stripe_ssl_failure_message( $response->get_error_message( ) ) && $this->get_stripe_fallback_ca_bundle( ) ){
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe SSL Retry", "Primary CA bundle failed (" . $response->get_error_message( ) . "), retrying with plugin fallback CA bundle." );
			$request_args['sslcertificates'] = $this->get_stripe_fallback_ca_bundle( );
			$response = $request->request( $gateway_url, $request_args );
		}
		if( is_wp_error( $response ) ){
			$this->mysqli->insert_response( $this->order_id, 1, "STRIPE DELETE CURL ERROR", $response->get_error_message( ) );
			$this->log_stripe_connection_error( $response->get_error_code( ) . ': ' . $response->get_error_message( ) );
			$response = array( 'body' => '', "error" => $response->get_error_message( ) );
		}else{
			$this->mysqli->insert_response( $this->order_id, 0, "Stripe Delete Response", print_r( $response, true ) );
			$this->clear_stripe_connection_error( );
		}

		return $response['body'];

	}

	private function get_stripe_fallback_ca_bundle( ){
		$fallback = apply_filters( 'wp_easycart_stripe_fallback_ca_bundle', dirname( __FILE__ ) . '/cert/cacert.pem' );
		if( $fallback && file_exists( $fallback ) ){
			return $fallback;
		}
		return false;
	}

	private function is_stripe_ssl_failure_message( $error_message ){
		return ( stripos( $error_message, 'ssl' ) !== false || stripos( $error_message, 'certificate' ) !== false );
	}

	private function log_stripe_connection_error( $error_message ){
		update_option( 'ec_option_stripe_last_connection_error', $error_message );
		update_option( 'ec_option_stripe_last_connection_error_time', time( ) );
	}

	private function clear_stripe_connection_error( ){
		if( '' != get_option( 'ec_option_stripe_last_connection_error', '' ) ){
			update_option( 'ec_option_stripe_last_connection_error', '' );
		}
	}

	private function _formatAppInfo( $appInfo ){
		if( $appInfo !== null ){
			$string = $appInfo['name'];
			if( $appInfo['version'] !== null ){
				$string .= '/' . $appInfo['version'];
			}
			if( $appInfo['url'] !== null ){
				$string .= ' (' . $appInfo['url'] . ')';
			}
			return $string;
		} else {
			return null;
		}
	}

	////////////////////////////////////////////////
	// PRIVATE CHARGES DATA FUNCTIONS
	////////////////////////////////////////////////

	private function get_insert_charge_data( $order_totals, $user, $card, $order_id, $token_used ){

		$amount = number_format( $order_totals->grand_total * 100, 0, "", "" );
		$application_fee = number_format( $amount * apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 ) * .01, 0, '', '' );

		$currency = get_option( 'ec_option_stripe_currency' );

		if( isset( $_POST['stripeToken'] ) && $token_used ){
			$gateway_data = array( 	"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"customer"			=> $user->stripe_customer_id,
									"source"			=> $user->stripe_customer_card_id,
									"application_fee"	=> $application_fee );

		}else if( isset( $_POST['stripeToken'] ) ){
			$gateway_data = array( 	"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"source"			=> sanitize_text_field( $_POST['stripeToken'] ),
									"application_fee"	=> $application_fee );

		}else if( is_object( $card ) ){
			$card_array = array( 	"number" 			=> $card->card_number,
									"exp_month"			=> $card->expiration_month,
									"exp_year"			=> $card->get_expiration_year( 2 ),
									"cvc"				=> $card->security_code,
									"name"				=> $card->card_holder_name,
									"address_line1"		=> $user->billing->address_line_1,
									"address_city"		=> $user->billing->city,
									"address_zip"		=> $user->billing->zip,
									"address_state"		=> $user->billing->state,
									"address_country"	=> $user->billing->country );

			$gateway_data = array( 	"amount"			=> $amount,
									"currency"			=> $currency,
									"card"				=> $card_array,
									"description"		=> $order_id,
									"application_fee"	=> $application_fee );

		}else if( is_string( $card ) && substr( $card, 0, 4 ) == "tok_" ){
			$gateway_data = array( 	"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"source"			=> $card,
									"application_fee"	=> $application_fee );

		}else if( is_string( $card ) && substr( $card, 0, 4 ) == "src_" ){
			$gateway_data = array( 	"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"source"			=> $card,
									"application_fee"	=> $application_fee );
		}else if( is_string( $card ) && substr( $card, 0, 3 ) == "pm_" ){
			$gateway_data = array( 	"customer"			=> $user->stripe_customer_id,
									"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"payment_method"	=> $card,
									"off_session"       => "true",
									"confirm"           => "true",
									"application_fee"	=> $application_fee );
		}else{
			$gateway_data = array( 	"customer"			=> $user->stripe_customer_id,
									"amount"			=> $amount,
									"currency"			=> $currency,
									"description"		=> $order_id,
									"application_fee"	=> $application_fee );
		}

		return $gateway_data;
	}

	private function get_get_charge_data( $charge_id ){

		return array( "id" => $charge_id );

	}

	private function get_refund_charge_data( $charge_id, $amount ){

		return array( 
			"amount" => number_format( $amount * 100, 0, "", "" )
		);

	}

	private function get_capture_charge_data( $charge_id, $amount ){

		return array( "id" => $charge_id, "amount" => number_format( $amount * 100, 0, "", "" ) );

	}

	private function get_charge_list_data( $limit, $offset, $customer_id, $starting_after ){

		$gateway_data = array( 	"count" 	=> $limit,
								"offset"	=> $offset,
								"starting_after" => $starting_after );

		if( $customer_id > 0 ){
			$gateway_data["customer"] = $customer_id;
		}

		return $gateway_data;

	}

	////////////////////////////////////////////////
	// PRIVATE SUBSCRIPTION DATA FUNCTIONS
	////////////////////////////////////////////////

	private function get_insert_subscription_data( $product, $user, $card, $coupon, $prorate, $trial_end, $quantity, $tax_rate = 0.00, $subscription_options = array(), $tax_rates = array(), $subscription_option_quantities = array(), $shipping_plan_id = false ){
		$trial_end = apply_filters( 'wp_easycart_stripe_subscription_trial_end', $trial_end, $product, $subscription_options, $user );
		$price_id = false;
		if ( isset( $product->stripe_product_id ) && isset( $product->stripe_default_price_id ) && '' != $product->stripe_product_id && '' != $product->stripe_default_price_id ) {
			$product_id = $product->stripe_product_id;
			$price_id = $product->stripe_default_price_id;
		} else if ( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}
	
		if ( ! $prorate ) {
			$proration_behavior = 'none';
		} else {
			$proration_behavior = 'create_prorations';
		}

		$shipping_tax_rates = array();
		$regular_tax_rates = array();
		for ( $i = 0; $i < count( $tax_rates ); $i++ ) {
			if ( isset( $tax_rates[ $i ]->id ) && '' != $tax_rates[ $i ]->id ) {
				$regular_tax_rates[] = $tax_rates[ $i ]->id;
				if ( $tax_rates[ $i ]->is_tax && get_option( 'ec_option_collect_tax_on_shipping' ) ) {
					$shipping_tax_rates[] = $tax_rates[ $i ]->id;
				} else if ( $tax_rates[ $i ]->is_vat && ! get_option( 'ec_option_no_vat_on_shipping' ) ) {
					$shipping_tax_rates[] = $tax_rates[ $i ]->id;
				}
			}
		}
		if ( 0 == count( $shipping_tax_rates ) ) {
			$shipping_tax_rates = '';
		}

		if( isset( $_POST['stripeToken'] ) ){
			$gateway_data = array(	
				"items" => array(
					array(
						"quantity" => $quantity,
						"tax_rates" => $regular_tax_rates,
					)
				),
				"coupon" => $coupon,
				"default_source" => $card,
				'proration_behavior' => $proration_behavior,
				"expand" => array(
					"latest_invoice.payment_intent"
				),
				"trial_end" => $trial_end,
				"application_fee_percent" => apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 )
			);
			if ( $price_id ) {
				$gateway_data['items'][0]['price'] = $price_id;
			} else {
				$gateway_data['items'][0]['plan'] = $product_id;
			}

			if ( $billing_cycle_anchor = apply_filters( 'wp_easycart_stripe_subscription_billing_cycle_anchor', false, $product, $subscription_options, $user ) ) {
				$gateway_data['billing_cycle_anchor'] = $billing_cycle_anchor;
			}

			for( $i=0; $i<count( $subscription_options ); $i++ ){
				$gateway_data['items'][] = array(
					"plan"					=> $subscription_options[$i],
					"quantity"				=> ( isset( $subscription_option_quantities[$i] ) && (int) $subscription_option_quantities[$i] > 0 ) ? (int) $subscription_option_quantities[$i] : $quantity,
					"tax_rates"				=> $regular_tax_rates,
				);
			}

			if ( $shipping_plan_id ) {
				$gateway_data['items'][] = array(
					"plan"					=> $shipping_plan_id,
					"quantity"				=> 1,
					"tax_rates"				=> $shipping_tax_rates,
				);
			}

			if( is_string( $card ) && substr( $card, 0, 5 ) == 'card_' ){
				$gateway_data["default_payment_method"]	= $card;
			}
			/* 6.0.3: a payment method from the Payment Element ( pm_ ) is billed as one, never as a source. */
			if ( is_string( $card ) && 0 === strpos( $card, 'pm_' ) ) {
				$gateway_data['default_payment_method'] = $card;
				unset( $gateway_data['default_source'] );
			}

		}else{
			if( is_object( $card ) ){
				$card_array = array( 	
					"number" 					=> $card->card_number,
					"exp_month"					=> $card->expiration_month,
					"exp_year"					=> $card->get_expiration_year( 2 ),
					"cvc"						=> $card->security_code,
					"name"						=> $card->card_holder_name,
					"address_line1"				=> $user->billing->address_line_1,
					"address_city"				=> $user->billing->city,
					"address_zip"				=> $user->billing->zip,
					"address_state"				=> $user->billing->state,
					"address_country"			=> $user->billing->country 
				);
				$gateway_data = array(	
					"coupon"					=> $coupon,
					"trial_end"					=> $trial_end,
					"card"						=> $card_array,
					"quantity"					=> $quantity,
					"tax_percent"				=> $tax_rate,
					"application_fee_percent"	=> apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 )
				);
				if ( $price_id ) {
					$gateway_data['price'] = $price_id;
				} else {
					$gateway_data['plan'] = $product_id;
				}
			}else{
				$gateway_data = array(	
					"coupon"					=> $coupon,
					"trial_end"					=> $trial_end,
					"default_payment_method"	=> $card,
					"quantity"					=> $quantity,
					"tax_percent"				=> $tax_rate,
					"application_fee_percent"	=> apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 )
				);
				if ( $price_id ) {
					$gateway_data['price'] = $price_id;
				} else {
					$gateway_data['plan'] = $product_id;
				}
			}
		}

		$gateway_data = apply_filters( 'wp_easycart_stripe_subscription_insert_data', $gateway_data, $product, $user, $subscription_options );
		return $gateway_data;
	}

	private function get_update_subscription_data( $product, $user, $card, $coupon, $prorate, $trial_end, $quantity, $subscription_item_id ) {
		if ( ! $prorate ) {
			$prorate = 'none';
		} else {
			$prorate = 'create_prorations';
		}

		$price_id = false;
		if ( isset( $product->stripe_product_id ) && isset( $product->stripe_default_price_id ) && '' != $product->stripe_product_id && '' != $product->stripe_default_price_id ) {
			$product_id = $product->stripe_product_id;
			$price_id = $product->stripe_default_price_id;
		} else if ( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}

		$gateway_data = array(
			'coupon' => $coupon,
			'proration_behavior' => $prorate,
			'trial_end' => $trial_end,
		);
		if ( $price_id ) {
			$gateway_data['items'] = array(
				(object) array(
					'id' => $subscription_item_id,
					'price' => $price_id,
					'quantity' => $quantity,
				),
			);
		} else {
			$gateway_data['plan'] = $product_id;
			$gateway_data['quantity'] = $quantity;
		}

		if( isset( $_POST['stripeToken'] ) ) {
			$gateway_data['source'] = sanitize_text_field( $_POST['stripeToken'] );
		}

		$gateway_data = apply_filters( 'wp_easycart_stripe_subscription_update_data', $gateway_data, $product, $user, $subscription_item_id );
		return $gateway_data;
	}

	private function get_subscription_list_data( $user, $limit, $offset ){

		$gateway_data = array(	"count"					=> $limit,
								"offset"				=> $offset );

		return $gateway_data;

	}

	////////////////////////////////////////////////
	// PRIVATE CUSTOMER DATA FUNCTIONS
	////////////////////////////////////////////////

	private function get_insert_customer_data( $user, $card, $account_balance = 0 ){

		if( $card == NULL || isset( $_POST['stripeToken'] ) ){
			$card_array = NULL;
		}else if( $card != NULL ){
			$card_array = array("number" 				=> $card->card_number,
								"exp_month"				=> $card->expiration_month,
								"exp_year"				=> $card->get_expiration_year( 2 ),
								"cvc"					=> $card->security_code,
								"name"					=> $card->card_holder_name,
								"address_line1"			=> $user->billing->address_line_1,
								"address_city"			=> $user->billing->city,
								"address_zip"			=> $user->billing->zip,
								"address_state"			=> $user->billing->state,
								"address_country"		=> $user->billing->country );
		}

		$meta_data = array(		"first_name"			=> $user->billing->first_name,
								"last_name"				=> $user->billing->last_name,
								"address_line1"			=> $user->billing->address_line_1,
								"city"					=> $user->billing->city,
								"state"					=> $user->billing->state,
								"zip"					=> $user->billing->zip,
								"country"				=> $user->billing->country,
								"phone"					=> $user->billing->phone );

		$gateway_data = array(	"card"					=> $card_array,
								"name"					=> $user->billing->first_name . " " . $user->billing->last_name,
								"description"			=> $user->billing->first_name . " " . $user->billing->last_name,
								"email"					=> $user->email,
								"balance"				=> number_format( $account_balance * 100, 0, '', '' ),
								"metadata"				=> $meta_data );

		return $gateway_data;

	}

	private function get_update_customer_data( $user, $account_balance = 0, $default_source = NULL ){

		$meta_data = array(		"first_name"			=> $user->billing->first_name,
								"last_name"				=> $user->billing->last_name,
								"address_line1"			=> $user->billing->address_line_1,
								"city"					=> $user->billing->city,
								"state"					=> $user->billing->state,
								"zip"					=> $user->billing->zip,
								"country"				=> $user->billing->country,
								"phone"					=> $user->billing->phone );

		$gateway_data = array(	"default_source"		=> $default_source,
								"name"					=> $user->billing->first_name . " " . $user->billing->last_name,
								"description"			=> $user->billing->first_name . " " . $user->billing->last_name,
								"email"					=> $user->email,
								"balance"				=> number_format( $account_balance * 100, 0, '', '' ),
								"metadata"				=> $meta_data );

		return $gateway_data;

	}

	private function get_customer_list_data( $limit, $offset ){

		return array( "count" => $limit, "offset" => $offset );

	}

	////////////////////////////////////////////////
	// PRIVATE PRODUCT DATA FUNCTIONS
	////////////////////////////////////////////////
	private function get_insert_product_data( $product ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		$gateway_data = array(
			'name' => wp_easycart_language( )->convert_text( $product->title ),
			'default_price_data' => (object) array(
				'currency' => $currency,
				'unit_amount' => number_format( $product->price * 100, 0, "", "" ),
				'recurring' => (object) array(
					'interval' => $this->convert_period_to_name( $product->subscription_bill_period ),
					'interval_count' => $product->subscription_bill_length,
				),
			),
		);
		return $gateway_data;
	}

	private function get_update_product_data( $product ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		$gateway_data = array(
			'name' => wp_easycart_language( )->convert_text( $product->title ),
			'default_price' => $product->stripe_default_price_id,
		);
		return $gateway_data;
	}

	////////////////////////////////////////////////
	// PRIVATE PRICE DATA FUNCTIONS
	////////////////////////////////////////////////
	private function get_insert_price_data( $product, $nickname = '' ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		if ( isset( $product->stripe_product_id ) && '' != $product->stripe_product_id ) {
			$product_id = $product->stripe_product_id;
		} else if ( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}
		$gateway_data = array(
			'currency' => $currency,
			'nickname' => wp_easycart_language( )->convert_text( ( ( '' != $nickname ) ? $nickname : $product->title ) ),
			'product' => $product_id,
			'recurring' => (object) array(
				//'aggregate_usage' => null, // last_during_period, last_ever, max, sum (default)
				'interval' => $this->convert_period_to_name( $product->subscription_bill_period ),
				'interval_count' => $product->subscription_bill_length,
				//'usage_type' => 'licensed', // metered or licensed
			),
			'unit_amount' => number_format( $product->price * 100, 0, "", "" ),
			//'billing_scheme' => 'per_unit', // tiered or per_unit
			// 'tiers' => array( (object) array( 'flat_amount' => 2.99, 'unit_amount' => '1.99', 'up_to' => 5 ) ),
			// 'tiers_mode' => 'volume' // graduated or volume
			// 
		);
		return $gateway_data;
	}

	private function get_update_price_data( $product ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		$gateway_data = array(
			'nickname' => wp_easycart_language( )->convert_text( $product->title ),
		);
		return $gateway_data;
	}

	////////////////////////////////////////////////
	// PRIVATE PLAN DATA FUNCTIONS
	////////////////////////////////////////////////

	private function get_insert_plan_data( $product ) {
		if( isset( $product->subscription_unique_id ) && $product->subscription_unique_id ) {
			$product_id = $product->subscription_unique_id;
		} else {
			$product_id = $product->product_id;
		}

		$currency = get_option( 'ec_option_stripe_currency' );
		$gateway_data = array(	"id"						=> $product_id,
								"amount"					=> number_format( $product->price * 100, 0, "", "" ),
								"currency"					=> $currency,
								"interval"					=> $this->convert_period_to_name( $product->subscription_bill_period ), //week, month, or year
								"interval_count"			=> $product->subscription_bill_length,
								"product"					=> array(
									"name"					=> wp_easycart_language( )->convert_text( $product->title )
								),
								"nickname"					=> wp_easycart_language( )->convert_text( $product->title ),
								"trial_period_days"			=> $product->trial_period_days
							);

		return $gateway_data;
	}

	private function get_get_plan_data( $product ) {
		$gateway_data = array( );
		return $gateway_data;
	}

	private function get_update_plan_data( $product ) {
		$gateway_data = array(	
			"nickname" => $product->title
		);
		if( isset( $product->trial_period_days ) ) {
			$gateway_data['trial_period_days'] = $product->trial_period_days;
		}
		return $gateway_data;
	}

	private function get_plan_list_data( $limit, $offset ) {
		$gateway_data = array(
			"count" => $limit,
			"offset" => $offset
		);
		return $gateway_data;
	}

	////////////////////////////////////////////////
	// PRIVATE PLAN DATA FUNCTIONS
	////////////////////////////////////////////////
	private function get_insert_card_data( $user, $card ) {
		if ( isset( $_POST['stripeToken'] ) ) {
			return array(
				"source" => sanitize_text_field( $_POST['stripeToken'] )
			);
		} else {
			$card_array = array(
				"number" => $card->card_number,
				"exp_month" => $card->expiration_month,
				"exp_year" => $card->get_expiration_year( 2 ),
				"cvc" => $card->security_code,
				"name" => $card->card_holder_name,
				"address_line1" => $user->billing->address_line_1,
				"address_city" => $user->billing->city,
				"address_zip" => $user->billing->zip,
				"address_state" => $user->billing->state,
				"address_country" => $user->billing->country
			);
			return array( "card" => $card_array );
		}
	}

	private function get_get_card_data( $user, $card_id ) {
		return array(
			"id" => $card_id,
			"customer" => $user->user_id
		);
	}

	private function get_update_card_data( $user, $exp_month, $exp_year, $card_name ) {
		$gateway_data = array(
			"exp_month" => $exp_month,
			"exp_year" => $exp_year,
			"name" => $card->card_holder_name,
			"address_line1" => $user->billing->address_line_1,
			"address_city" => $user->billing->city,
			"address_zip" => $user->billing->zip,
			"address_state" => $user->billing->state,
			"address_country" => $user->billing->country
		);
		return $gateway_data;
	}

	private function get_card_list_data( $customer_id, $limit, $offset ) {
		return array(
			"customer" => $customer_id,
			"type" => "card",
			"limit" => $limit,
			"starting_after" => ( ( $offset == 0 ) ? NULL : $offset )
		);
	}

	////////////////////////////////////////////////
	// PRIVATE COUPON DATA FUNCTIONS
	////////////////////////////////////////////////
	private function get_insert_coupon_data( $coupon ) {
		$currency = get_option( 'ec_option_stripe_currency' );
		$gateway_data = array(
			"id" => $coupon['promocode_id'],
			"duration"				=> $coupon['duration'], //forever, once, or repeating
			"currency"				=> $currency
		);

		if( $coupon['is_amount_off'] ) {
			$gateway_data['amount_off'] = number_format( $coupon['amount_off'], 0, '', '' );
		} else {
			$gateway_data['percent_off'] = rtrim( rtrim( number_format( (float) $coupon['percent_off'], 2, '.', '' ), '0' ), '.' ); /* 6.0.2: Stripe takes two decimals ( 12.5% was sent as 13% ); whole percents as before */
		}

		if( $coupon['redeem_by'] ) {
			$gateway_data['redeem_by'] = (int)$coupon['redeem_by'];
		}
		if( $coupon['max_redemptions'] != "999" ) {
			$gateway_data['max_redemptions'] = (int)$coupon['max_redemptions'];
		}
		if( $coupon['duration'] == "repeating" ) {
			$gateway_data[ "duration_in_months" ] = $coupon['duration_in_months'];
		}
		/* 6.0.2: what Stripe's invoices and receipts show ( a subscription's coupon id also carries a hash of its terms ). */
		if ( ! empty( $coupon['name'] ) ) {
			$gateway_data['name'] = substr( (string) $coupon['name'], 0, 40 );
		}
		return $gateway_data;
	}

	private function get_update_coupon_data( $coupon ) {
		return array(
			$id = $coupon->promocode_id
		);
	}

	private function get_coupon_list_data( $limit, $offset ) {
		return array(
			"count" => $limit,
			"offset" => $offset
		);
	}

	private function get_event_list_data( $type, $limit ) {
		return array(
			"type" => $type,
			"limit" => $limit
		);
	}

	public function get_create_payment_intent_data( $order_totals ) {
		$amount = number_format( $order_totals->grand_total * 100, 0, "", "" );
		$application_fee = number_format( $amount * apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 ) * .01, 0, '', '' );
		$currency = get_option( 'ec_option_stripe_currency' );
		$payment_method_types = array();
		$payment_method_types_list = apply_filters( 'wp_easycart_stripe_payment_methods', array( 'card' ) );
		$min_purchase = 5000;
		$min_afterpay = 100;
		$subtotal_amount = number_format( $order_totals->sub_total * 100, 0, "", "" );
		$grand_total_amount = number_format( $order_totals->grand_total * 100, 0, "", "" );
		if ( get_option( 'ec_option_stripe_pay_later_minimum' ) && (int) get_option( 'ec_option_stripe_pay_later_minimum' ) >= 50 ) {
			$min_purchase = $min_afterpay = (int) get_option( 'ec_option_stripe_pay_later_minimum' ) * 100;
		}
		foreach ( $payment_method_types_list as $payment_method_item ) {
			if ( in_array( $payment_method_item, array( 'klarna', 'affirm' ) ) ) {
				if ( $grand_total_amount >= $min_purchase ) {
					$payment_method_types[] = $payment_method_item;
				}

			} else if ( in_array( $payment_method_item, array( 'afterpay_clearpay' ) ) ) {
				if ( $subtotal_amount >= $min_afterpay ) {
					$payment_method_types[] = $payment_method_item;
				}
			} else {
				$payment_method_types[] = $payment_method_item;
			}
		}

		$data = array( 
			"amount" 					=> $amount,
			"currency" 					=> $currency,
		);
		if ( apply_filters( 'wp_easycart_stripe_payment_methods_type_enabled', true ) ) {
			$data['payment_method_types'] = $payment_method_types;
		}

		if( $application_fee > 0 )
			$data["application_fee_amount"] = $application_fee;

		if( get_option( 'ec_option_stripe_order_create_customer' ) ){
			if( $GLOBALS['ec_user']->user_id != 0 && $GLOBALS['ec_user']->stripe_customer_id != '' ){
				$data["customer"] = $GLOBALS['ec_user']->stripe_customer_id;
			}
			$data["setup_future_usage"] = 'off_session';
		}

		/**
		 * A checkout PaymentIntent's data as created or moved to a new total ( 6.0.8: a booking's deposit with the rest charged later
		 * keeps the card for it: setup_future_usage ).
		 *
		 * @since 6.0.8
		 * @param array  $data         Data.
		 * @param object $order_totals Totals.
		 * @param object $gateway      This gateway.
		 */
		return (array) apply_filters( 'wp_easycart_stripe_payment_intent_data', $data, $order_totals, $this );
	}

	private function get_confirm_payment_intent_data( $payment_intent_id, $return_url = '' ) {
		return array(
			'return_url' => $return_url,
		);
	}

	private function get_update_payment_intent_description_data( $description ) {
		$data = array( 
			"description"				=> $description,
		);
		return $data;
	}

	private function get_update_payment_intent_customer_data( $customer_id ) {
		$data = array( 
			"customer"				=> $customer_id,
		);
		return $data;
	}

	private function get_add_taxrate_data( $display_name, $tax_rate, $jurisdiction, $inclusive ) {
		$data = array(
			"display_name" => $display_name,
			"inclusive" => ( $inclusive ) ? 'true' : 'false',
			"percentage" => $tax_rate
		);
		if( $jurisdiction ) {
			$data['jurisdiction'] = $jurisdiction;
		}
		return $data;
	}

	////////////////////////////////////////////////
	// PRIVATE SUBSCRIPTION HELPER FUNCTIONS
	////////////////////////////////////////////////
	private function convert_period_to_name( $period ) {
		if( $period == "M" ) {
			return "month";
		} else if( $period == "D" ) {
			return "day";	
		} else if( $period == "Y" ) {
			return "year";
		} else if( $period == "W" ) {
			return "week";
		}
	}

}

add_action( 'wpeasycart_cart_updated', 'wpeasycart_stripe_connect_update_intent', 100 );
add_action( 'wp_easycart_display_stripe_payment_pre', 'wpeasycart_stripe_connect_update_intent', 100 );
function wpeasycart_stripe_connect_update_intent( ){
	if ( isset( $GLOBALS['ec_cart_data']->cart_data->stripe_paymentintent_id ) && '' != $GLOBALS['ec_cart_data']->cart_data->stripe_paymentintent_id ){
		$stripe = new ec_stripe_connect( );
		$cart = new ec_cart( $GLOBALS['ec_cart_data']->ec_cart_id );
		$order_totals = ec_get_order_totals( $cart );
		$payment_intent_data = json_encode( $stripe->get_create_payment_intent_data( $order_totals ) );
		if ( $payment_intent_data != $GLOBALS['ec_cart_data']->cart_data->stripe_last_pi_data ) {
			$stripe->update_payment_intent_total( $GLOBALS['ec_cart_data']->cart_data->stripe_paymentintent_id, $order_totals );
			$GLOBALS['ec_cart_data']->cart_data->stripe_last_pi_data = $payment_intent_data;
			$GLOBALS['ec_cart_data']->save_session_to_db();
			wp_easycart_cache::cart_changed();
		}
	}
}

/* 6.0.4: wp_easycart_stripe_mode answers wp_easycart_is_stripe_sandbox for both Stripe gateways ( this file only loads for Stripe
   Connect ). The test-mode customer's flag no longer applies in admin AJAX. Kept for code that calls it. */
function wp_easycart_filter_stripe_is_sandbox( $is_sandbox ) {
	if ( class_exists( 'wp_easycart_stripe_mode' ) ) {
		return wp_easycart_stripe_mode::filter_is_sandbox( $is_sandbox );
	}
	if ( get_option( 'ec_option_stripe_connect_use_sandbox' ) ) {
		return true;
	}
	if ( wp_doing_ajax() && $GLOBALS['ec_user']->user_id && isset( $GLOBALS['ec_user']->is_stripe_test_user ) && $GLOBALS['ec_user']->is_stripe_test_user ) {
		return true;
	}
	if ( ! is_admin() && $GLOBALS['ec_user']->user_id && isset( $GLOBALS['ec_user']->is_stripe_test_user ) && $GLOBALS['ec_user']->is_stripe_test_user ) {
		return true;
	}
	return $is_sandbox;
}