<?php
class ec_paypal extends ec_third_party{

	/**
	 * A PayPal answer for the gateway log ( 6.0.9 ): the status, the address asked, PayPal-Debug-Id and the body once
	 * ( ec_logs::http_answer() ). print_r() of the whole answer stored the body three times, with the buyer's name, email
	 * and address in each.
	 *
	 * @since 6.0.9
	 * @param array|WP_Error $response What WP_Http answered.
	 * @return string
	 */
	public static function log_answer( $response ) {
		return ( class_exists( 'ec_logs' ) && method_exists( 'ec_logs', 'http_answer' ) ) ? ec_logs::http_answer( $response ) : print_r( $response, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- gateway log entry, without ec_logs ( an older copy ).
	}

	public $available_url;

	/** @var string 6.0.2: why the last refund_express_charge() was refused, for the merchant ( '' = declined, or nothing said ). */
	public $refund_error = '';

	/**
	 * The last capture_order() was not tried: another request was still capturing that PayPal order.
	 *
	 * @since 6.0.4
	 * @var bool
	 */
	public $capture_busy = false;

	/**
	 * The order the last capture made.
	 *
	 * @since 6.0.4
	 * @var int
	 */
	private $captured_order_id = 0;

	/**
	 * The last capture_order() was not tried: this checkout did not start that PayPal order.
	 *
	 * @since 6.0.9
	 * @var bool
	 */
	public $capture_refused = false;

	/** How long the PayPal order a checkout started is kept for its capture ( 6.0.9 ). */
	const STARTED_SECONDS = 86400;

	public function get_available_url() {
		if ( ! isset( $this->available_url ) ) {
			$this->available_url = "https://connect.wpeasycart.com";
			// Backup removed: $this->available_url = "https://connect.wpeasycart.com";
		}
		return $this->available_url;
	}

	/**
	 * The order's weight as PayPal Standard takes it: lbs or kgs ( an ounce store's weight ÷ 16, a gram store's ÷ 1000 ).
	 *
	 * @since 6.0.5
	 * @param float $weight Weight in the store's unit.
	 * @return array weight ( two decimals ), unit ( lbs | kgs ).
	 */
	public static function weight_fields( $weight ) {
		if ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'carrier_unit' ) ) {
			return array(
				'weight' => number_format( wp_easycart_packages::to_carrier( $weight ), 2, '.', '' ),
				'unit'   => 'kg' === wp_easycart_packages::carrier_unit() ? 'kgs' : 'lbs',
			);
		}
		return array(
			'weight' => number_format( (float) $weight, 2, '.', '' ),
			'unit'   => (string) get_option( 'ec_option_paypal_weight_unit' ),
		);
	}

	public function display_form_start( ){
		$paypal_use_sandbox = get_option( 'ec_option_paypal_use_sandbox' );
		$paypal_email = get_option( 'ec_option_paypal_email' );
		$paypal_currency_code = get_option( 'ec_option_paypal_currency_code' );
		$paypal_charset = get_option( 'ec_option_paypal_charset' );
		$paypal_lc = get_option( 'ec_option_paypal_lc' );
		$paypal_weight_unit = get_option( 'ec_option_paypal_weight_unit' );

		//this is actionscript version in flash
		if( $paypal_use_sandbox )			$paypal_request = "https://www.sandbox.paypal.com/cgi-bin/webscr";
		else								$paypal_request = "https://www.paypal.com/cgi-bin/webscr";

		$tax = new ec_tax( 0.00, 0.00, 0.00, $this->order->billing_state, $this->order->billing_country );
		$tax_total = number_format( $this->order->tax_total + $this->order->duty_total + $this->order->gst_total + $this->order->pst_total + $this->order->hst_total, 2 );
		if( !$tax->vat_included )
			$tax_total = number_format( $tax_total + $this->order->vat_total, 2 );

		echo "<form action=\"" . esc_attr( $paypal_request ) . "\" method=\"post\">";
		echo "<input name=\"cmd\" id=\"cmd\" type=\"hidden\" value=\"_cart\" />";
		echo "<input name=\"upload\" id=\"upload\" type=\"hidden\" value=\"1\" />";
		echo "<input name=\"custom\" id=\"custom\" type=\"hidden\" value=\"" . esc_attr( $this->order_id ) . "\" />";
		echo "<input name=\"bn\" id=\"bn\" type=\"hidden\" value=\"LevelFourDevelopmentLLC_Cart\" />";
		echo "<input name=\"business\" id=\"business\" type=\"hidden\" value=\"" . esc_attr( $paypal_email ) . "\" />";
		if( get_option( 'ec_option_paypal_use_selected_currency' ) ){
			$selected_currency = $paypal_currency_code;
			if( isset( $_COOKIE['ec_convert_to'] ) ){
				$selected_currency = substr( preg_replace( '/[^A-Z]/', '', strtoupper( sanitize_text_field( $_COOKIE['ec_convert_to'] ) ) ), 0, 3 );
			}
			echo "<input name=\"currency_code\" id=\"currency_code\" type=\"hidden\" value=\"" . esc_attr( strtoupper( $selected_currency ) ) . "\" />";
			if( $this->order->discount_total < $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
				echo "<input name=\"handling_cart\" id=\"handling_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->shipping_total ) ) . "\" />";
			}
			echo "<input name=\"discount_amount_cart\" id=\"discount_amount_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->discount_total ) ) . "\" />";
			echo "<input name=\"tax_cart\" id=\"tax_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $tax_total ) ) . "\" />";
			echo "<input name=\"amount\" id=\"amount\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ) ) . "\" />";
		}else{
			echo "<input name=\"currency_code\" id=\"currency_code\" type=\"hidden\" value=\"" . esc_attr( strtoupper( $paypal_currency_code ) ) . "\" />";
			if( $this->order->discount_total < $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
				echo "<input name=\"handling_cart\" id=\"handling_cart\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->shipping_total, 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"discount_amount_cart\" id=\"discount_amount_cart\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->discount_total, 2, '.', '' ) ) . "\" />";
			echo "<input name=\"tax_cart\" id=\"tax_cart\" type=\"hidden\" value=\"" . esc_attr( $tax_total ) . "\" />";
			echo "<input name=\"amount\" id=\"amount\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->sub_total + $this->order->fee_total + $this->order->tip_total, 2, '.', '' ) ) . "\" />";
		}
		$paypal_weight = self::weight_fields( $this->order->order_weight ); /* 6.0.5: PayPal takes lbs or kgs */
		echo "<input name=\"weight_cart\" id=\"weight_cart\" type=\"hidden\" value=\"" . esc_attr( $paypal_weight['weight'] ) . "\" />";
		echo "<input name=\"weight_unit\" id=\"weight_unit\" type=\"hidden\" value=\"" . esc_attr( $paypal_weight['unit'] ) . "\" />";
		if( get_option( 'ec_option_paypal_collect_shipping' ) ){
			echo "<input name=\"no_shipping\" id=\"no_shipping\" type=\"hidden\" value=\"2\" />";
		}else{
			echo "<input name=\"no_shipping\" id=\"no_shipping\" type=\"hidden\" value=\"1\" />";
		}
		echo "<input name=\"lc\" id=\"lc\" type=\"hidden\" value=\"" . esc_attr( $paypal_lc ) . "\" />";
		echo "<input name=\"charset\" id=\"charset\" type=\"hidden\" value=\"" . esc_attr( $paypal_charset ) . "\" />";
		echo "<input name=\"rm\" id=\"rm\" type=\"hidden\" value=\"2\" />";
		echo "<input name=\"notify_url\" id=\"notify_url\" type=\"hidden\" value=\"". esc_url( wp_easycart_hook_url( 'paypal-webhook' ) ) ."\" />";
		echo "<input type=\"hidden\" name=\"return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $this->order_id ) ) ) . "\" />";
		echo "<input type=\"hidden\" name=\"cancel_return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_payment' ) ) . "\" />";

		//customer billing information and address info
		if( get_option( 'ec_option_paypal_send_shipping_address' ) ){
			echo "<input name=\"first_name\" id=\"first_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_first_name, ENT_QUOTES ) ) . "\" />";	
			echo "<input name=\"last_name\" id=\"last_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_last_name, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address1\" id=\"address1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_address_line_1, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address2\" id=\"address2\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_address_line_2, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"city\" id=\"city\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_city, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"state\" id=\"state\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( strtoupper($this->order->shipping_state ), ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"zip\" id=\"zip\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_zip, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"country\" id=\"country\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_country, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"email\" id=\"email\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->user_email, ENT_QUOTES ) ) . "\" />";
		}else{
			echo "<input name=\"first_name\" id=\"first_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_first_name, ENT_QUOTES ) ) . "\" />";	
			echo "<input name=\"last_name\" id=\"last_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_last_name, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address1\" id=\"address1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_address_line_1, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address2\" id=\"address12\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_address_line_2, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"city\" id=\"city\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_city, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"state\" id=\"state\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( strtoupper($this->order->billing_state ), ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"zip\" id=\"zip\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_zip, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"country\" id=\"country\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_country, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"email\" id=\"email\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->user_email, ENT_QUOTES ) ) . "\" />";
		}
		//add the cart contents to paypal
		for( $i = 0; $i<count( $this->order_details ); $i++ ){
			$paypal_counter = $i+1;
			echo "<input name=\"item_name_" . esc_attr( $paypal_counter ) . "\" id=\"item_name_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $this->order_details[$i]->title ) . "\" />";
			echo "<input name=\"item_number_" . esc_attr( $paypal_counter ) . "\" id=\"item_number_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( substr( $this->order_details[$i]->model_number, 0, 127 ) ) . "\" />";
			if( get_option( 'ec_option_paypal_use_selected_currency' ) ){

				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price(  ( $this->order_details[$i]->total_price/$this->order_details[$i]->quantity ) ) ) . "\" />";
			}else{
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( number_format( ( $this->order_details[$i]->total_price/$this->order_details[$i]->quantity ), 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"quantity_". esc_attr( $paypal_counter ) . "\" id=\"quantity_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $this->order_details[$i]->quantity ) . "\" />";
			echo "<input name=\"shipping_" . esc_attr( $paypal_counter ) . "\" id=\"shipping_" . esc_attr( $paypal_counter ) ."\" type=\"hidden\" value=\"0.00\" />";
			echo "<input name=\"shipping2_" . esc_attr( $paypal_counter ) . "\" id=\"shipping2_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"0.00\" />";
		}
		if( $this->order->discount_total >= $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
			$paypal_counter = $i+1;
			echo "<input name=\"item_name_" . esc_attr( $paypal_counter ) . "\" id=\"item_name_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ) ) . "\" />";
			echo "<input name=\"item_number_" . esc_attr( $paypal_counter ) . "\" id=\"item_number_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( substr( strtolower( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ) ), 0, 127 ) ) . "\" />";
			if( get_option( 'ec_option_paypal_use_selected_currency' ) ){
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->shipping_total ) ) . "\" />";
			}else{
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( number_format( $this->order->shipping_total, 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"quantity_". esc_attr( $paypal_counter ) . "\" id=\"quantity_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"1\" />";
			echo "<input name=\"shipping_" . esc_attr( $paypal_counter ) . "\" id=\"shipping_" . esc_attr( $paypal_counter ) ."\" type=\"hidden\" value=\"0.00\" />";
			echo "<input name=\"shipping2_" . esc_attr( $paypal_counter ) . "\" id=\"shipping2_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"0.00\" />";
		}

	}

	public function display_auto_forwarding_form( ){
		$paypal_use_sandbox = get_option( 'ec_option_paypal_use_sandbox' );
		$paypal_email = get_option( 'ec_option_paypal_email' );
		$paypal_currency_code = get_option( 'ec_option_paypal_currency_code' );
		$paypal_charset = get_option( 'ec_option_paypal_charset' );
		$paypal_lc = get_option( 'ec_option_paypal_lc' );
		$paypal_weight_unit = get_option( 'ec_option_paypal_weight_unit' );

		//this is actionscript version in flash
		if( $paypal_use_sandbox )			$paypal_request = "https://www.sandbox.paypal.com/cgi-bin/webscr";
		else								$paypal_request = "https://www.paypal.com/cgi-bin/webscr";

		$tax = new ec_tax( 0.00, 0.00, 0.00, $this->order->billing_state, $this->order->billing_country );
		$tax_total = number_format( $this->order->tax_total + $this->order->duty_total + $this->order->gst_total + $this->order->pst_total + $this->order->hst_total, 2 );
		if( !$tax->vat_included )
			$tax_total = number_format( $tax_total + $this->order->vat_total, 2 );

		echo "<style>
		.ec_third_party_submit_button{ width:100%; text-align:center; }
		.ec_third_party_submit_button > input{ margin-top:150px; width:300px; height:45px; background-color:#38E; color:#FFF; font-weight:bold; text-transform:uppercase; border:1px solid #A2C0D8; cursor:pointer; }
		.ec_third_party_submit_button > input:hover{ background-color:#7A99BF; }
		.ec_third_party_loader{ display:block !important; position:absolute; top:50%; left:50%; }
		@-webkit-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);

			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@-moz-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@-o-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		/* Styles for old versions of IE */
		.ec_third_party_loader {
		  font-family: sans-serif;
		  font-weight: 100;
		}

		/* :not(:required) hides this rule from IE9 and below */
		.ec_third_party_loader:not(:required) {
		  -webkit-animation: ec_third_party_loader 1250ms infinite linear;
		  -moz-animation: ec_third_party_loader 1250ms infinite linear;
		  -ms-animation: ec_third_party_loader 1250ms infinite linear;
		  -o-animation: ec_third_party_loader 1250ms infinite linear;
		  animation: ec_third_party_loader 1250ms infinite linear;
		  border: 8px solid #3388ee;
		  border-right-color: transparent;
		  border-radius: 16px;
		  box-sizing: border-box;
		  display: inline-block;
		  position: relative;
		  overflow: hidden;
		  text-indent: -9999px;
		  width: 32px;
		  height: 32px;
		}
		</style>";

		echo "<div style=\"display:none;\" class=\"ec_third_party_loader\">Loading...</div>";

		echo "<form name=\"ec_paypal_standard_auto_form\" action=\"" . esc_attr( $paypal_request ) . "\" method=\"post\">";
		echo "<input name=\"cmd\" id=\"cmd\" type=\"hidden\" value=\"_cart\" />";
		echo "<input name=\"upload\" id=\"upload\" type=\"hidden\" value=\"1\" />";
		echo "<input name=\"custom\" id=\"custom\" type=\"hidden\" value=\"" . esc_attr( $this->order_id ) . "\" />";
		echo "<input name=\"bn\" id=\"bn\" type=\"hidden\" value=\"LevelFourDevelopmentLLC_Cart\" />";
		echo "<input name=\"business\" id=\"business\" type=\"hidden\" value=\"" . esc_attr( $paypal_email ) . "\" />";
		if( get_option( 'ec_option_paypal_use_selected_currency' ) ){
			$selected_currency = $paypal_currency_code;
			if( isset( $_COOKIE['ec_convert_to'] ) ){
				$selected_currency = substr( preg_replace( '/[^A-Z]/', '', strtoupper( sanitize_text_field( $_COOKIE['ec_convert_to'] ) ) ), 0, 3 );
			}
			echo "<input name=\"currency_code\" id=\"currency_code\" type=\"hidden\" value=\"" . esc_attr( strtoupper( $selected_currency ) ) . "\" />";
			if( $this->order->discount_total < $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
				echo "<input name=\"handling_cart\" id=\"handling_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->shipping_total ) ) . "\" />";
			}
			echo "<input name=\"discount_amount_cart\" id=\"discount_amount_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->discount_total ) ) . "\" />";
			echo "<input name=\"tax_cart\" id=\"tax_cart\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $tax_total ) ) . "\" />";
			echo "<input name=\"amount\" id=\"amount\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ) ) . "\" />";
		}else{
			echo "<input name=\"currency_code\" id=\"currency_code\" type=\"hidden\" value=\"" . esc_attr( strtoupper( $paypal_currency_code ) ) . "\" />";
			if( $this->order->discount_total < $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
				echo "<input name=\"handling_cart\" id=\"handling_cart\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->shipping_total, 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"discount_amount_cart\" id=\"discount_amount_cart\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->discount_total, 2, '.', '' ) ) . "\" />";
			echo "<input name=\"tax_cart\" id=\"tax_cart\" type=\"hidden\" value=\"" . esc_attr( $tax_total ) . "\" />";
			echo "<input name=\"amount\" id=\"amount\" type=\"hidden\" value=\"" . esc_attr( number_format($this->order->sub_total + $this->order->fee_total + $this->order->tip_total, 2, '.', '' ) ) . "\" />";
		}
		$paypal_weight = self::weight_fields( $this->order->order_weight ); /* 6.0.5: PayPal takes lbs or kgs */
		echo "<input name=\"weight_cart\" id=\"weight_cart\" type=\"hidden\" value=\"" . esc_attr( $paypal_weight['weight'] ) . "\" />";
		echo "<input name=\"weight_unit\" id=\"weight_unit\" type=\"hidden\" value=\"" . esc_attr( $paypal_weight['unit'] ) . "\" />";
		if( get_option( 'ec_option_paypal_collect_shipping' ) ){
			echo "<input name=\"no_shipping\" id=\"no_shipping\" type=\"hidden\" value=\"2\" />";
		}else{
			echo "<input name=\"no_shipping\" id=\"no_shipping\" type=\"hidden\" value=\"1\" />";
		}
		echo "<input name=\"lc\" id=\"lc\" type=\"hidden\" value=\"" . esc_attr( $paypal_lc ) . "\" />";
		echo "<input name=\"charset\" id=\"charset\" type=\"hidden\" value=\"" . esc_attr( $paypal_charset ) . "\" />";
		echo "<input name=\"rm\" id=\"rm\" type=\"hidden\" value=\"2\" />";
		echo "<input name=\"notify_url\" id=\"notify_url\" type=\"hidden\" value=\"". esc_url( wp_easycart_hook_url( 'paypal-webhook' ) ) ."\" />";
		echo "<input type=\"hidden\" name=\"return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $this->order_id ) ) ) . "\" />";
		echo "<input type=\"hidden\" name=\"cancel_return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_payment' ) ) . "\" />";

		//customer billing information and address info
		if( get_option( 'ec_option_paypal_send_shipping_address' ) ){
			echo "<input name=\"first_name\" id=\"first_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_first_name, ENT_QUOTES ) ) . "\" />";	
			echo "<input name=\"last_name\" id=\"last_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_last_name, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address1\" id=\"address1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_address_line_1, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address2\" id=\"address2\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_address_line_2, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"city\" id=\"city\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_city, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"state\" id=\"state\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( strtoupper($this->order->shipping_state ), ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"zip\" id=\"zip\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_zip, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"country\" id=\"country\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->shipping_country, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"email\" id=\"email\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->user_email, ENT_QUOTES ) ) . "\" />";
		}else{
			echo "<input name=\"first_name\" id=\"first_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_first_name, ENT_QUOTES ) ) . "\" />";	
			echo "<input name=\"last_name\" id=\"last_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_last_name, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address1\" id=\"address1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_address_line_1, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"address2\" id=\"address2\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_address_line_2, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"city\" id=\"city\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_city, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"state\" id=\"state\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( strtoupper($this->order->billing_state ), ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"zip\" id=\"zip\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_zip, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"country\" id=\"country\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->billing_country, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"email\" id=\"email\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $this->order->user_email, ENT_QUOTES ) ) . "\" />";
		}

		//add the cart contents to paypal
		for( $i = 0; $i<count( $this->order_details ); $i++ ){
			$paypal_counter = $i+1;
			echo "<input name=\"item_name_" . esc_attr( $paypal_counter ) . "\" id=\"item_name_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $this->order_details[$i]->title  ) . "\" />";
			echo "<input name=\"item_number_" . esc_attr( $paypal_counter ) . "\" id=\"item_number_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $this->order_details[$i]->model_number ) . "\" />";
			if( get_option( 'ec_option_paypal_use_selected_currency' ) ){
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price(  ( $this->order_details[$i]->total_price/$this->order_details[$i]->quantity ) ) ) . "\" />";
			}else{
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( number_format( ( $this->order_details[$i]->total_price/$this->order_details[$i]->quantity ), 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"quantity_". esc_attr( $paypal_counter ) . "\" id=\"quantity_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $this->order_details[$i]->quantity ) . "\" />";
			echo "<input name=\"shipping_" . esc_attr( $paypal_counter ) . "\" id=\"shipping_" . esc_attr( $paypal_counter ) ."\" type=\"hidden\" value=\"0.00\" />";
			echo "<input name=\"shipping2_" . esc_attr( $paypal_counter ) . "\" id=\"shipping2_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"0.00\" />";
		}
		if( $this->order->discount_total >= $this->order->sub_total + $this->order->fee_total + $this->order->tip_total ){
			$paypal_counter = $i+1;
			echo "<input name=\"item_name_" . esc_attr( $paypal_counter ) . "\" id=\"item_name_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ) ) . "\" />";
			echo "<input name=\"item_number_" . esc_attr( $paypal_counter ) . "\" id=\"item_number_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( strtolower( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_shipping' ) ) ) . "\" />";
			if( get_option( 'ec_option_paypal_use_selected_currency' ) ){
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( $GLOBALS['currency']->convert_price( $this->order->shipping_total ) ) . "\" />";
			}else{
				echo "<input name=\"amount_" . esc_attr( $paypal_counter ) . "\" id=\"amount_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"" . esc_attr( number_format( $this->order->shipping_total, 2, '.', '' ) ) . "\" />";
			}
			echo "<input name=\"quantity_". esc_attr( $paypal_counter ) . "\" id=\"quantity_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"1\" />";
			echo "<input name=\"shipping_" . esc_attr( $paypal_counter ) . "\" id=\"shipping_" . esc_attr( $paypal_counter ) ."\" type=\"hidden\" value=\"0.00\" />";
			echo "<input name=\"shipping2_" . esc_attr( $paypal_counter ) . "\" id=\"shipping2_" . esc_attr( $paypal_counter ) . "\" type=\"hidden\" value=\"0.00\" />";
		}
		echo "<div class=\"ec_third_party_submit_button\"><input type=\"submit\" value=\"" . esc_attr( wp_easycart_language( )->get_text( "cart_payment_information", "cart_payment_information_third_party" ) ) . " PayPal\" id=\"ec_third_party_submit_payment\" /></div>";
		echo "</form>";
		echo "<SCRIPT>document.getElementById( 'ec_third_party_submit_payment' ).style.display = 'none';</SCRIPT>";
		echo "<SCRIPT data-cfasync=\"false\" LANGUAGE=\"Javascript\">document.ec_paypal_standard_auto_form.submit();</SCRIPT>";
	}

	public function display_subscription_form( $order_id, $user, $product, $quantity = 1 ){
		$paypal_use_sandbox = get_option( 'ec_option_paypal_use_sandbox' );
		$paypal_email = get_option( 'ec_option_paypal_email' );
		$paypal_currency_code = get_option( 'ec_option_paypal_currency_code' );
		$paypal_lc = get_option( 'ec_option_paypal_lc' );
		$paypal_weight_unit = get_option( 'ec_option_paypal_weight_unit' );

		//this is actionscript version in flash
		if( $paypal_use_sandbox )			$paypal_request = "https://www.sandbox.paypal.com/cgi-bin/webscr";
		else								$paypal_request = "https://www.paypal.com/cgi-bin/webscr";

		echo "<style>
		.ec_third_party_submit_button{ width:100%; text-align:center; }
		.ec_third_party_submit_button > input{ margin-top:150px; width:300px; height:45px; background-color:#38E; color:#FFF; font-weight:bold; text-transform:uppercase; border:1px solid #A2C0D8; cursor:pointer; }
		.ec_third_party_submit_button > input:hover{ background-color:#7A99BF; }
		.ec_third_party_loader{ display:block !important; position:absolute; top:50%; left:50%; }
		@-webkit-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@-moz-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@-o-keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		@keyframes ec_third_party_loader {
		  0% {
			-webkit-transform: rotate(0deg);
			-moz-transform: rotate(0deg);
			-ms-transform: rotate(0deg);
			-o-transform: rotate(0deg);
			transform: rotate(0deg);
		  }

		  100% {
			-webkit-transform: rotate(360deg);
			-moz-transform: rotate(360deg);
			-ms-transform: rotate(360deg);
			-o-transform: rotate(360deg);
			transform: rotate(360deg);
		  }
		}

		/* Styles for old versions of IE */
		.ec_third_party_loader {
		  font-family: sans-serif;
		  font-weight: 100;
		}

		/* :not(:required) hides this rule from IE9 and below */
		.ec_third_party_loader:not(:required) {
		  -webkit-animation: ec_third_party_loader 1250ms infinite linear;
		  -moz-animation: ec_third_party_loader 1250ms infinite linear;
		  -ms-animation: ec_third_party_loader 1250ms infinite linear;
		  -o-animation: ec_third_party_loader 1250ms infinite linear;
		  animation: ec_third_party_loader 1250ms infinite linear;
		  border: 8px solid #3388ee;
		  border-right-color: transparent;
		  border-radius: 16px;
		  box-sizing: border-box;
		  display: inline-block;
		  position: relative;
		  overflow: hidden;
		  text-indent: -9999px;
		  width: 32px;
		  height: 32px;
		}
		</style>";

		echo "<div style=\"display:none;\" class=\"ec_third_party_loader\">Loading...</div>";

		echo "<form name=\"ec_paypal_standard_auto_form\" action=\"" . esc_attr( $paypal_request ) . "\" method=\"post\">";
		echo "<input name=\"bn\" id=\"bn\" type=\"hidden\" value=\"LevelFourDevelopmentLLC_Cart\" />";
		echo "<input name=\"business\" id=\"business\" type=\"hidden\" value=\"" . esc_attr( $paypal_email ) . "\" />";
		echo "<input name=\"currency_code\" id=\"currency_code\" type=\"hidden\" value=\"" . esc_attr( strtoupper( $paypal_currency_code ) ) . "\" />";
		echo "<input name=\"lc\" id=\"lc\" type=\"hidden\" value=\"" . esc_attr( $paypal_lc ) . "\" />";
		echo "<input name=\"notify_url\" id=\"notify_url\" type=\"hidden\" value=\"". esc_url( wp_easycart_hook_url( 'paypal-webhook' ) ) ."\" />";
		echo "<input type=\"hidden\" name=\"return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $this->order_id ) ) ) . "\" />";
		echo "<input type=\"hidden\" name=\"cancel_return\" value=\"". esc_attr( wpeasycart_links()->get_cart_page( 'checkout_payment' ) ) . "\" />";
		echo "<input type=\"hidden\" name=\"cmd\" value=\"_xclick-subscriptions\" />";

		//customer billing information and address info
		echo "<input name=\"first_name\" id=\"first_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->first_name, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"last_name\" id=\"last_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->last_name, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"address1\" id=\"address1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->address_line_1, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"address2\" id=\"address2\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->address_line_2, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"city\" id=\"city\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->city, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"state\" id=\"state\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( strtoupper($user->billing->state ), ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"zip\" id=\"zip\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->zip, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"country\" id=\"country\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->billing->country, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"email\" id=\"email\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $user->email, ENT_QUOTES ) ) . "\" />";

		echo "<input name=\"item_name\" id=\"item_name\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->title, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"item_number\" id=\"item_number\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->model_number, ENT_QUOTES ) ) . "\" />";

		if( $product->subscription_signup_fee > 0 ){
			echo "<input name=\"a1\" id=\"a1\" type=\"hidden\" value=\"" . esc_attr( number_format( $product->subscription_signup_fee + $product->price * $quantity, 2 ) ) . "\" />";
			echo "<input name=\"p1\" id=\"p1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->subscription_bill_length, ENT_QUOTES ) ) . "\" />";
			echo "<input name=\"t1\" id=\"t1\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->subscription_bill_period, ENT_QUOTES ) ) . "\" />";
		}

		echo "<input name=\"a3\" id=\"a3\" type=\"hidden\" value=\"" . esc_attr( number_format( $product->price * $quantity, 2 ) ) . "\" />";
		echo "<input name=\"p3\" id=\"p3\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->subscription_bill_length, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"t3\" id=\"t3\" type=\"hidden\" value=\"" . esc_attr( htmlspecialchars( $product->subscription_bill_period, ENT_QUOTES ) ) . "\" />";
		echo "<input name=\"src\" id=\"src\" type=\"hidden\" value=\"1\" />";
		if( $product->subscription_bill_duration > 1 )
			echo "<input name=\"srt\" id=\"srt\" type=\"hidden\" value=\"" . esc_attr( $product->subscription_bill_duration ) . "\" />";

		echo "<input name=\"no_note\" id=\"no_note\" type=\"hidden\" value=\"1\" />";

		echo "<input name=\"custom\" id=\"custom\" type=\"hidden\" value=\"" . esc_attr( $order_id ) . "\" />";
		echo "<input name=\"invoice\" id=\"invoice\" type=\"hidden\" value=\"" . esc_attr( $order_id ) . "\" />";

		echo "<input name=\"modify\" id=\"modify\" type=\"hidden\" value=\"0\" />";
		echo "<input name=\"usr_manage\" id=\"usr_manage\" type=\"hidden\" value=\"1\" />";

		echo "<div class=\"ec_third_party_submit_button\"><input type=\"submit\" value=\"" . esc_attr( wp_easycart_language( )->get_text( "cart_payment_information", "cart_payment_information_third_party" ) ) . " PayPal\" id=\"ec_third_party_submit_payment\" /></div>";

		echo "</form>";
		echo "<SCRIPT>document.getElementById( 'ec_third_party_submit_payment' ).style.display = 'none';</SCRIPT>";
		echo "<SCRIPT data-cfasync=\"false\" LANGUAGE=\"Javascript\">document.ec_paypal_standard_auto_form.submit();</SCRIPT>";
	}

	/**
	 * Register this store for PayPal notifications in the mode in use.
	 *
	 * 6.0.2: the work moved to wp_easycart_paypal_webhooks::register(), which also keeps what came of it for the
	 * Payments drawer ( a store on WP EasyCart Connect is registered with its own key, kept once Connect confirms it ).
	 * Kept for anything that still calls it.
	 *
	 * @return array wp_easycart_paypal_webhooks::register() answer ( empty without it ).
	 */
	public function create_webhook( ){
		if ( class_exists( 'wp_easycart_paypal_webhooks' ) ) {
			return wp_easycart_paypal_webhooks::register( array( 'context' => 'legacy' ) );
		}
		return array();
	}

	public function create_order( $is_payment = false ) {
		// 6.0.2: notifications are registered once ( when the account is connected, from the Payments drawer ). A checkout
		// only asks WP-Cron to register when nothing is registered for the mode and nothing was tried in the last hour; it
		// used to call WP EasyCart Connect on every checkout of a store connected through it ( it checked the own-app id ).
		if ( class_exists( 'wp_easycart_paypal_webhooks' ) ) {
			wp_easycart_paypal_webhooks::ensure( 'checkout' );
		}

		// Do a Token Check First
		$this->handle_token( );

		// Include the DB
		global $wpdb;
		$db = new ec_db( );
		$transaction_data = $this->get_transaction_data( $is_payment );

		// Personal APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

			// Create URL and get Access Token
			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api-m.sandbox.paypal.com/v2/checkout/orders" : "https://api-m.paypal.com/v2/checkout/orders/";
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

			// Create Headers
			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => json_encode( $transaction_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, "PayPal API Create Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( 0, 0, "PayPal API Create Order Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP		
		}else{ 

			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( create_order ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'create_order',
				array( 'merchantID' => $merchant_id ),
				json_encode( $transaction_data ),
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, "PayPal API Create Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( 0, 0, "PayPal API Create Order Request", print_r( $transaction_data, true ) );
				$db->insert_response( 0, 0, "PayPal API Create Order Response", self::log_answer( $response ) );
			}

		}

		$json = json_decode( $response['body'] );

		if ( ! isset( $json->id ) ) {
			return "error";
		}

		/* 6.0.9: the capture takes only a PayPal order this checkout started ( capture_order() ). */
		self::remember_started( $json->id, $transaction_data );

		return $json->id;
	}
	
	public function update_order( $order_id, $shipping_address, $selected_rate ) {
		global $wpdb;
		$db = new ec_db( );
		$selected_rate_id = '';

		if ( isset( $shipping_address['address_line_1'] ) && '' != $shipping_address['address_line_1'] ) {
			$GLOBALS['ec_cart_data']->cart_data->shipping_address_line_1 = $GLOBALS['ec_cart_data']->cart_data->billing_address_line_1 = sanitize_text_field( $shipping_address['address_line_1'] );
		}
		$GLOBALS['ec_cart_data']->cart_data->shipping_address_line_2 = $GLOBALS['ec_cart_data']->cart_data->billing_address_line_2 = '';
		if ( isset( $shipping_address['address_line_2'] ) && '' != $shipping_address['address_line_2'] ) {
			$GLOBALS['ec_cart_data']->cart_data->shipping_address_line_2 = $GLOBALS['ec_cart_data']->cart_data->billing_address_line_2 = sanitize_text_field( $shipping_address['address_line_2'] );
		}
		if ( isset( $shipping_address['city'] ) && '' != $shipping_address['city'] ) {
			$GLOBALS['ec_cart_data']->cart_data->shipping_city = $GLOBALS['ec_cart_data']->cart_data->billing_city = sanitize_text_field( $shipping_address['city'] );
		}
		if ( isset( $shipping_address['state'] ) && '' != $shipping_address['state'] ) {
			$GLOBALS['ec_cart_data']->cart_data->shipping_state = $GLOBALS['ec_cart_data']->cart_data->billing_state = sanitize_text_field( $shipping_address['state'] );
		}
		if ( isset( $shipping_address['postal_code'] ) && '' != $shipping_address['postal_code'] ) {
			$GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip = $GLOBALS['ec_cart_data']->cart_data->shipping_zip = $GLOBALS['ec_cart_data']->cart_data->billing_zip = sanitize_text_field( $shipping_address['postal_code'] );
		}
		if ( isset( $shipping_address['country_code'] ) && '' != $shipping_address['country_code'] ) {
			$GLOBALS['ec_cart_data']->cart_data->estimate_shipping_country = $GLOBALS['ec_cart_data']->cart_data->shipping_country = $GLOBALS['ec_cart_data']->cart_data->billing_country = sanitize_text_field( $shipping_address['country_code'] );
		}
		$cartpage = new ec_cartpage( );
		if ( isset( $selected_rate['id'] ) && $cartpage->shipping->is_valid_shipping_method( $selected_rate['id'] ) ) {
			// 6.0.2: the checked id keeps : _ - . ( a fulfillment partner's group:<provider>:<code>, an extension's <slug>_<code> ),
			// so the choice is saved as made; any other id is saved as before.
			$GLOBALS['ec_cart_data']->cart_data->shipping_method = sanitize_text_field( preg_replace( '/[^a-zA-Z0-9:_\-\.]/', '', $selected_rate['id'] ) );
		}
		$GLOBALS['ec_cart_data']->save_session_to_db();
		wp_easycart_cache::cart_changed();
		do_action( 'wpeasycart_cart_updated' );

		$order_data = $this->get_transaction_data();
		$transaction_data = array(
			(object) array(
				'op' => 'replace',
				'path' => "/purchase_units/@reference_id=='WPEASYCART_ORDER_" . $GLOBALS['ec_cart_data']->ec_cart_id . "'/amount",
				'value' => $order_data->purchase_units[0]->amount,
			),
		);
		if ( isset( $order_data->purchase_units[0]->shipping ) && isset( $order_data->purchase_units[0]->shipping->options ) ) {
			$transaction_data[] = (object) array(
				'op' => ( ( isset( $selected_rate['id'] ) ) ? 'replace' : 'add' ),
				'path' => "/purchase_units/@reference_id=='WPEASYCART_ORDER_" . $GLOBALS['ec_cart_data']->ec_cart_id . "'/shipping/options",
				'value' => $order_data->purchase_units[0]->shipping->options,
			);
		}
		if ( isset( $order_data->purchase_units[0]->payment_instruction ) && isset( $order_data->purchase_units[0]->payment_instruction->platform_fees ) ) {
			$transaction_data[] = (object) array(
				'op' => 'replace',
				'path' => "/purchase_units/@reference_id=='WPEASYCART_ORDER_" . $GLOBALS['ec_cart_data']->ec_cart_id . "'/payment_instruction/platform_fees",
				'value' => $order_data->purchase_units[0]->payment_instruction->platform_fees,
			);
		}

		// Personal APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

			// Create URL and get Access Token
			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api-m.sandbox.paypal.com/v2/checkout/orders/" . $order_id : "https://api-m.paypal.com/v2/checkout/orders/" . $order_id;
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

			// Create Headers
			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'PATCH',
					'headers' => $headr,
					'body' => json_encode( $transaction_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, "PayPal API Update Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( 0, 0, "PayPal API Update Order Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP
		}else{ 
			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( update_order ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'update_order',
				array( 'merchantID' => $merchant_id, 'orderID' => $order_id ),
				json_encode( $transaction_data ),
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, "PayPal API Update Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( 0, 0, "PayPal API Update Order Request", print_r( $transaction_data, true ) );
				$db->insert_response( 0, 0, "PayPal API Update Order Response", self::log_answer( $response ) );
			}
		}
	}

	private function get_transaction_data( $is_payment = false ) {
		// Create the Cart Page
		$cartpage = new ec_cartpage( );

		// Setup Data
		$paypal_currency = self::checkout_currency(); /* 6.0.9: the shopper's currency only when the store converts to it */

		$tax_total = number_format( $cartpage->order_totals->tax_total + $cartpage->order_totals->duty_total + $cartpage->order_totals->gst_total + $cartpage->order_totals->pst_total + $cartpage->order_totals->hst_total, 2 );
		if ( ! $cartpage->tax->vat_included ) {
			$tax_total = number_format( $tax_total + $cartpage->order_totals->vat_total, 2 );
		}
		$fee_rate = apply_filters( 'wp_easycart_stripe_connect_fee_rate', 2 );

		$items = array();
		foreach ( $cartpage->cart->cart as $cart_item ) {
			$item = (object) array(
				"name"			=> substr( htmlspecialchars( preg_replace( "/[^A-Za-z0-9 \,\:]/", '', str_replace( "\r\n", ", ", $cart_item->title ) ), ENT_QUOTES ), 0, 127 ),
				"quantity"		=> esc_attr( $cart_item->quantity ),
				"sku"			=> substr( esc_attr( htmlspecialchars( $cart_item->model_number, ENT_QUOTES ) ), 0, 127 ),
				"description"	=> substr( esc_attr( htmlspecialchars( preg_replace( "/[^A-Za-z0-9 \,\:]/", '', str_replace( "\r\n", ", ", $this->build_item_description( $cart_item ) ) ), ENT_QUOTES ) ), 0, 127 ),
				"unit_amount"	=> (object) array(
					"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $cart_item->unit_price ) : $cart_item->unit_price, 2, '.', '' ),
					"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) )
				)
			);

			$items[] = $item;

			$onetime_price_adjustments = $this->get_item_onetime_price_adjustments( $cart_item );
			if( count( $onetime_price_adjustments ) > 0 ){
				foreach( $onetime_price_adjustments as $adjustment ){	
					$item = (object) array(
						"name"			=> substr( htmlspecialchars( preg_replace( "/[^A-Za-z0-9 \,\:]/", '', str_replace( "\r\n", ", ", $adjustment['name'] ) ), ENT_QUOTES ), 0, 127 ),
						"quantity"		=> '1',
						"unit_amount"	=> (object) array(
							"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $adjustment['price'] ) : $adjustment['price'], 2, '.', '' ),
							"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) )
						)
					);
					$items[] = $item;
				} // close price adjustment loop
			} // close price adjustment if
		}

		$negative_fees = 0;
		$positive_fees = 0;
		if ( count( $cartpage->tax->fees ) > 0 ) {
			foreach ( $cartpage->tax->fees as $fee ) {
				if ( $fee->amount < 0 ) {
					$negative_fees += ( (-1) * $fee->amount );
				} else {
					$item = (object) array(
						"name"			=> esc_attr( substr( htmlspecialchars( $fee->label ), 0, 127 ) ),
						"quantity"		=> '1',
						"unit_amount"	=> (object) array(
							"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $fee->amount ) : $fee->amount, 2, '.', '' ),
							"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) )
						)
					);
					$positive_fees += $fee->amount;
					$items[] = $item;
				}
			}
		}

		if( $cartpage->order_totals->tip_total > 0 ){
			$item = (object) array(
				"name"			=> substr( htmlspecialchars( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tip' ), ENT_QUOTES ), 0, 127),
				"quantity"		=> '1',
				"unit_amount"	=> (object) array(
					"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $cartpage->order_totals->tip_total ) : $cartpage->order_totals->tip_total, 2, '.', '' ),
					"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) )
				)
			);
			$items[] = $item;
		}

		// Build Transaction Data
		$transaction_data = (object) array( 
			"purchase_units" => array(
				(object) array(
					"reference_id"			=> 'WPEASYCART_ORDER_' . $GLOBALS['ec_cart_data']->ec_cart_id,
					//"payment_linked_group"	=> 1,
					"amount"				=> (object) array( 
						"currency_code"		=> esc_attr( strtoupper( $paypal_currency ) ),
						"value"				=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $cartpage->order_totals->get_converted_grand_total( ) : $cartpage->order_totals->grand_total, 2, '.', '' ), 
						"breakdown" => (object) array(
							"item_total" => (object) array(
								"currency_code" => esc_attr( strtoupper( $paypal_currency ) ),
								"value" => number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $cartpage->order_totals->get_converted_sub_total( ) + $GLOBALS['currency']->convert_price( $positive_fees ) + $GLOBALS['currency']->convert_price( $cartpage->order_totals->tip_total ) : $cartpage->order_totals->sub_total + $positive_fees + $cartpage->order_totals->tip_total, 2, '.', '' ),
							),
							"tax_total" => (object) array(
								"currency_code" => esc_attr( strtoupper( $paypal_currency ) ),
								"value" => number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $tax_total ) : $tax_total, 2, '.', '' ),
							),
							"shipping" => (object) array(
								"currency_code" => esc_attr( strtoupper( $paypal_currency ) ),
								"value" => number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $cartpage->order_totals->shipping_total ) : $cartpage->order_totals->shipping_total, 2, '.', '' ),
							),
						),
					),
					"items" => $items
				)
			),
			"intent" => "CAPTURE",
			"payment_source" 				=> (object) array(
				"paypal"					=> (object) array(
					"experience_context" 	=> (object) array(
						"shipping_preference" 		=> 'GET_FROM_FILE',
						"return_url"				=> ( filter_var( $cartpage->cart_page . $cartpage->permalink_divider . 'ec_page=checkout_paypal_authorized', FILTER_VALIDATE_URL ) === false ) ? $cartpage->cart_page . $cartpage->permalink_divider . 'ec_page=checkout_paypal_authorized' : get_home_url( ),
						"cancel_url"				=> ( filter_var( $cartpage->cart_page, FILTER_VALIDATE_URL ) === false ) ? $cartpage->cart_page : get_home_url( )
					),
				),
			),/*
			"application_context"			=> (object) array(
				"return_url"				=> ( filter_var( $cartpage->cart_page . $cartpage->permalink_divider . 'ec_page=checkout_paypal_authorized', FILTER_VALIDATE_URL ) === false ) ? $cartpage->cart_page . $cartpage->permalink_divider . 'ec_page=checkout_paypal_authorized' : get_home_url( ),
				"cancel_url"				=> ( filter_var( $cartpage->cart_page, FILTER_VALIDATE_URL ) === false ) ? $cartpage->cart_page : get_home_url( )
			)*/
		);

		if( $cartpage->order_totals->discount_total + $negative_fees > 0 ){ 
			$transaction_data->purchase_units[0]->amount->breakdown->discount = (object) array(
				"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $cartpage->order_totals->discount_total + $negative_fees ) : $cartpage->order_totals->discount_total + $negative_fees, 2, '.', '' ),
				"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) ),
			);
		}

		if( ( get_option( 'ec_option_paypal_use_sandbox' ) == '1' && get_option( 'ec_option_paypal_sandbox_merchant_id' ) != '' ) || ( get_option( 'ec_option_paypal_use_sandbox' ) == '0' && get_option( 'ec_option_paypal_production_merchant_id' ) != '' ) ){
			$transaction_data->purchase_units[0]->payee = (object) array( 
				"merchant_id" => esc_attr( ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' ) ),
			);
		}

		if( ( $cartpage->order_totals->grand_total * $fee_rate ) >= 0.01 ){
			$transaction_data->purchase_units[0]->payment_instruction = (object) array(
				"platform_fees" => array( 
					(object) array(
						"payee" => (object) array(
							"email_address"			=> ( get_option( 'ec_option_paypal_use_sandbox' ) == '1' ) ? 'paypal-partner-facilitator@wpeasycart.com' : 'paypal-partner@wpeasycart.com',
							"merchant_id"	=> ( get_option( 'ec_option_paypal_use_sandbox' ) == '1' ) ? '55LV5HAER3DNG' : 'U4HGH5W64EUBC'
						),
						"amount"			=> (object) array(
							"value"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $cartpage->order_totals->get_converted_grand_total( ) * $fee_rate / 100 : $cartpage->order_totals->grand_total * $fee_rate / 100, 2, '.', '' ),
							"currency_code"	=> esc_attr( strtoupper( $paypal_currency ) )
						)
					)
				)
			);
		}

		if ( $is_payment && strlen( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) == 2 ) {
			$shipping_address = (object) array(
				"address_line_1"				=> esc_attr( $GLOBALS['ec_cart_data']->cart_data->shipping_address_line_1 ),
				"address_line_2"				=> esc_attr( $GLOBALS['ec_cart_data']->cart_data->shipping_address_line_2 ),
				"admin_area_2"				=> esc_attr( $GLOBALS['ec_cart_data']->cart_data->shipping_city ),
				"country_code"		=> esc_attr( strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) ),
				"postal_code"		=> esc_attr( $GLOBALS['ec_cart_data']->cart_data->shipping_zip ),
			);

			if ( ( ( 'AU' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'BR' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'CA' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'IN' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'IT' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'JP' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'MX' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'TH' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) || 'US' == strtoupper( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) ) && strlen( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) == 2 ) || ( 'AU' == $GLOBALS['ec_cart_data']->cart_data->shipping_country && strlen( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) == 3 ) ) {
				$shipping_address->admin_area_1 = esc_attr( $GLOBALS['ec_cart_data']->cart_data->shipping_state );
			}

			$transaction_data->purchase_units[0]->shipping = (object) array(
				"type" => 'SHIPPING',
				"name" => (object) array(
					'full_name' => $GLOBALS['ec_cart_data']->cart_data->shipping_first_name . ' ' . $GLOBALS['ec_cart_data']->cart_data->shipping_last_name,
				),
				"address" => $shipping_address
			);
		}

		if ( ! $is_payment && get_option( 'ec_option_use_shipping' ) && $cartpage->cart->shippable_total_items > 0 && $cartpage->order_totals->shipping_total > 0 ) {
			$shipping_methods = $cartpage->ec_cart_display_shipping_methods_paypal_dynamic();
			$shipping_options = array();
			$is_first = true;
			$selected_option = ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_method : 0;
			if ( ! $selected_option ) {
				$selected_option = $cartpage->shipping->get_selected_shipping_method_id();
			}
			$selected_found = false;
			if ( is_array( $shipping_methods ) && count( $shipping_methods ) > 0 ) {
				for ( $i = 0; $i < count( $shipping_methods ) && $i < 10; $i++ ) {
					$shipping_method = $shipping_methods[ $i ];
					if ( $shipping_method->amount > 0 ) {
						if ( $selected_option == $shipping_method->id && number_format( $shipping_method->amount, 2, '.', '' ) == number_format( $cartpage->order_totals->shipping_total, 2, '.', '' ) ) {
							$selected_found = true;
						}
						$shipping_options[] = (object) array(
							'id' => esc_attr( $shipping_method->id ),
							'label' => esc_attr( $shipping_method->label ),
							'type' => 'SHIPPING',
							'selected' => ( $selected_option == $shipping_method->id && number_format( $shipping_method->amount, 2, '.', '' ) == number_format( $cartpage->order_totals->shipping_total, 2, '.', '' ) ) ? true : false,
							'amount' => (object) array(
								'value' => esc_attr( $shipping_method->amount ),
								'currency_code' => esc_attr( strtoupper( $paypal_currency ) ),
							),
						);
						$is_first = false;
					}
				}
			} else {
				$shipping_options[] = (object) array(
					'id' => 0,
					'label' => wp_easycart_language()->get_text( 'cart_shipping_method', 'cart_shipping_no_rates_available' ) ,
					'type' => 'SHIPPING',
					'selected' => true,
					'amount' => (object) array(
						'value' => number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $cartpage->order_totals->shipping_total ) : $cartpage->order_totals->shipping_total, 2, '.', '' ),
						'currency_code' => esc_attr( strtoupper( $paypal_currency ) ),
					),
				);
			}
			if ( count( $shipping_options ) > 0 ) {
				if ( ! $selected_found ) {
					for ( $i = 0; $i < count ( $shipping_options); $i++ ) {
						if ( number_format( $shipping_options[ $i ]->amount->value, 2, '.', '' ) == number_format( $cartpage->order_totals->shipping_total, 2, '.', '' ) ) {
							$shipping_options[ $i ]->selected = true;
							$selected_found = true;
						}
					}
				}
				if ( $selected_found ) {
					$transaction_data->purchase_units[0]->shipping = (object) array(
						'options' => $shipping_options,
					);
				}
			}
		}
		//$transaction_data->application_context->shipping_preference = 'GET_FROM_FILE';
		return $transaction_data;
	}

	private function get_item_onetime_price_adjustments( $cart_item ){

		$onetime_price_adjustments = array( );

		if( $cart_item->use_advanced_optionset ){

			$first = true;
			foreach( $cart_item->advanced_options as $advanced_option_set ){

				if( $advanced_option_set->option_type == "grid" ){ 

					if( $advanced_option_set->optionitem_price_onetime < 0 ){ 
						$onetime_price_adjustments[] = array(
							'name'		=> $advanced_option_set->optionitem_name . ': ' . $advanced_option_set->optionitem_value . ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')',
							'price' 	=> ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $advanced_option_set->optionitem_price_onetime ) : $advanced_option_set->optionitem_price_onetime
						);
					}else if( $advanced_option_set->optionitem_price_onetime < 0 ){ 
						$onetime_price_adjustments[] = array(
							'name'		=> $advanced_option_set->optionitem_name . ': ' . $advanced_option_set->optionitem_value . ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')',
							'price' 	=> ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $advanced_option_set->optionitem_price_onetime ) : $advanced_option_set->optionitem_price_onetime
						);
					}

				}else{
					if( $advanced_option_set->optionitem_price_onetime > 0 ){
						$description .= ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')';
						$onetime_price_adjustments[] = array(
							'name'		=> $advanced_option_set->option_label . ': ' . htmlspecialchars( $advanced_option_set->optionitem_value, ENT_QUOTES ) . ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')',
							'price' 	=> ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $advanced_option_set->optionitem_price_onetime ) : $advanced_option_set->optionitem_price_onetime
						);
					}else if( $advanced_option_set->optionitem_price_onetime < 0 ){
						$description .= ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')';
						$onetime_price_adjustments[] = array(
							'name'		=> $advanced_option_set->option_label . ': ' . htmlspecialchars( $advanced_option_set->optionitem_value, ENT_QUOTES ) . ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')',
							'price' 	=> ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $advanced_option_set->optionitem_price_onetime ) : $advanced_option_set->optionitem_price_onetime
						);
					}
				}
				$first = false;
			}
		}

		return $onetime_price_adjustments;
	}

	private function build_item_description( $cart_item ){
		$description = '';
		if( $cart_item->optionitem1_name ){ 
			$description .= $cart_item->optionitem1_name;
			if( $cart_item->optionitem1_price > 0 ){ 
				$description .= '( +' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem1_price ) . ' )';
			}else if( $cart_item->optionitem1_price < 0 ){
				$description .= '( ' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem1_price ) . ' )';
			}
		}

		if( $cart_item->optionitem2_name ){ 
			$description .= ', ' . $cart_item->optionitem2_name;
			if( $cart_item->optionitem2_price > 0 ){ 
				$description .= '( +' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem2_price ) . ' )';
			}else if( $cart_item->optionitem2_price < 0 ){
				$description .= '( ' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem2_price ) . ' )';
			}
		}

		if( $cart_item->optionitem3_name ){ 
			$description .= ', ' . $cart_item->optionitem3_name;
			if( $cart_item->optionitem3_price > 0 ){ 
				$description .= '( +' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem3_price ) . ' )';
			}else if( $cart_item->optionitem3_price < 0 ){
				$description .= '( ' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem3_price ) . ' )';
			}
		}

		if( $cart_item->optionitem4_name ){ 
			$description .= ', ' . $cart_item->optionitem4_name;
			if( $cart_item->optionitem4_price > 0 ){ 
				$description .= '( +' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem4_price ) . ' )';
			}else if( $cart_item->optionitem4_price < 0 ){
				$description .= '( ' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem4_price ) . ' )';
			}
		}

		if( $cart_item->optionitem5_name ){ 
			$description .= ', ' . $cart_item->optionitem5_name;
			if( $cart_item->optionitem5_price > 0 ){ 
				$description .= '( +' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem5_price ) . ' )';
			}else if( $cart_item->optionitem5_price < 0 ){
				$description .= '( ' . $GLOBALS['currency']->get_currency_display( $cart_item->optionitem5_price ) . ' )';
			}
		}

		if( $cart_item->use_advanced_optionset ){

			$first = true;
			foreach( $cart_item->advanced_options as $advanced_option_set ){

				if( !$first )
					$description .= ', ';

				if( $advanced_option_set->option_type == "grid" ){ 

					$description .= $advanced_option_set->optionitem_name . ': ' . $advanced_option_set->optionitem_value;
					if ( $advanced_option_set->optionitem_enable_custom_price_label && ( $advanced_option_set->optionitem_price != 0 || ( isset( $advanced_option_set->optionitem_price ) && $advanced_option_set->optionitem_price != 0 ) || ( isset( $advanced_option_set->optionitem_price_onetime ) && $advanced_option_set->optionitem_price_onetime != 0 ) ) ) {
						$description .= '<span class="ec_cart_line_optionitem_pricing"> ' . esc_attr( wp_easycart_language( )->convert_text( $advanced_option_set->optionitem_custom_price_label ) ) . '</span>';
					} else if( $advanced_option_set->optionitem_price > 0 ){ 
						$description .= ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')';

					}else if( $advanced_option_set->optionitem_price < 0 ){ 
						$description .= ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')';

					}else if( $advanced_option_set->optionitem_price_onetime > 0 ){ 
						$description .= ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')';

					}else if( $advanced_option_set->optionitem_price_onetime < 0 ){ 
						$description .= ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')'; 

					}else if( $advanced_option_set->optionitem_price_override > -1 ){ 
						$description .= ' (' . wp_easycart_language( )->get_text( 'cart', 'cart_item_new_price_option' ) . ' ' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_override ) . ')'; 

					}

				}else if( $advanced_option_set->option_type == "dimensions1" || $advanced_option_set->option_type == "dimensions2" ){
					$description .= $advanced_option_set->option_label . ': ';
					$dimensions = json_decode( $advanced_option_set->optionitem_value );
					if( count( $dimensions ) == 2 ){ 
						$description .= $dimensions[0]; 
						if( !get_option( 'ec_option_enable_metric_unit_display' ) ){
							$description .= "\"";
						}
						$description .= " x " . $dimensions[1];
						if( !get_option( 'ec_option_enable_metric_unit_display' ) ){
							$description .= "\"";
						}
					}else if( count( $dimensions ) == 4 ){
						$description .= $dimensions[0] . " " . $dimensions[1] . "\" x " . $dimensions[2] . " " . $dimensions[3] . "\"";
					}

				}else{
					$description .= $advanced_option_set->option_label . ': ' . $advanced_option_set->optionitem_value;
					if ( $advanced_option_set->optionitem_enable_custom_price_label && ( $advanced_option_set->optionitem_price != 0 || ( isset( $advanced_option_set->optionitem_price ) && $advanced_option_set->optionitem_price != 0 ) || ( isset( $advanced_option_set->optionitem_price_onetime ) && $advanced_option_set->optionitem_price_onetime != 0 ) ) ) {
						$description .= '<span class="ec_cart_line_optionitem_pricing"> ' . esc_attr( wp_easycart_language( )->convert_text( $advanced_option_set->optionitem_custom_price_label ) ) . '</span>';
					} else if( $advanced_option_set->optionitem_price > 0 ){
						$description .= ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')';
					}else if( $advanced_option_set->optionitem_price < 0 ){
						$description .= ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_item_adjustment' ) . ')';
					}else if( $advanced_option_set->optionitem_price_onetime > 0 ){
						$description .= ' (+' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')';
					}else if( $advanced_option_set->optionitem_price_onetime < 0 ){
						$description .= ' (' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_onetime ) . ' ' . wp_easycart_language( )->get_text( 'cart', 'cart_order_adjustment' ) . ')';
					}else if( $advanced_option_set->optionitem_price_override > -1 ){
						$description .= ' (' . wp_easycart_language( )->get_text( 'cart', 'cart_item_new_price_option' ) . ' ' . $GLOBALS['currency']->get_currency_display( $advanced_option_set->optionitem_price_override ) . ')';
					}
				}
				$first = false;
			}
		}
		return $description;
	}

	public function get_order_status( $paypal_order_id ){
		// Do a Token Check First
		$this->handle_token( );

		// Include the DB
		global $wpdb;
		$db = new ec_db( );

		// Make Sure Order ID is Uppercase
		$paypal_order_id = strtoupper( $paypal_order_id );

		// Personal APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/checkout/orders/" . $paypal_order_id : "https://api.paypal.com/v1/checkout/orders/" . $paypal_order_id;
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token
			);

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
				$db->insert_response( $order_id, 1, "PayPal Verify Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Verify Order Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP
		}else{

			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( order_status ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'order_status',
				array( 'paypalOrderID' => $paypal_order_id, 'merchantID' => $merchant_id ),
				null,
				array(
					'method' => 'GET',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal Verify Order CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Verify Order Response", self::log_answer( $response ) );
			}

		}

		return json_decode( $response['body'] );
	}

	public function order_pay( $paypal_order_id ){
		// Do a Token Check First
		$this->handle_token( );

		// Include the DB
		global $wpdb;
		$db = new ec_db( );

		// Make Sure Order ID is Uppercase
		$paypal_order_id = strtoupper( $paypal_order_id );

		// Personal APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/checkout/orders/" . $paypal_order_id . '/pay' : "https://api.paypal.com/v1/checkout/orders/" . $paypal_order_id  . '/pay';
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);

			$transaction_data = (object) array( 
				"disbursement_mode" => "INSTANT"
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => json_encode( $transaction_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal API Order Pay CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal API Order Pay Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP
		}else{

			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );

			$transaction_data = (object) array( 
				"disbursement_mode" => "INSTANT"
			);

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( order_pay ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'order_pay',
				array( 'paypalOrderID' => $paypal_order_id, 'merchantID' => $merchant_id ),
				json_encode( $transaction_data ),
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal API Order Pay CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal API Order Pay Response", self::log_answer( $response ) );
			}
		}

		$json = json_decode( $response['body'] );

		if( isset( $json->order_id ) )
			return true;

		return false;
	}

	public function execute_payment( $order_id, $cart, $order_totals, $tax ){

		// Include the DB
		global $wpdb;
		$db = new ec_db( );

		$paypal_currency = self::checkout_currency(); /* 6.0.9: the shopper's currency only when the store converts to it */

		$tax = new ec_tax( 0.00, 0.00, 0.00, $this->order->billing_state, $this->order->billing_country );
		$tax_total = number_format( $order_totals->tax_total + $order_totals->duty_total + $order_totals->gst_total + $order_totals->pst_total + $order_totals->hst_total, 2 );
		if( !$tax->vat_included )
			$tax_total = number_format( $tax_total + $order_totals->vat_total, 2 );

		$transaction_data = (object) array( 
			"payer_id" 					=> preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_POST['paypal_payer_id'] ) ),
			"transactions"				=> array(
				(object) array(
					"amount"			=> (object) array(
						"total"			=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $order_totals->get_converted_grand_total( ) : $order_totals->grand_total, 2, '.', '' ),
						"currency"		=> strtoupper( $paypal_currency ),
						"details"		=> (object) array(
							"subtotal"	=> number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $order_totals->get_converted_sub_total( ) - $GLOBALS['currency']->convert_price( $order_totals->discount_total ) + $GLOBALS['currency']->convert_price( $order_totals->fee_total ) + $GLOBALS['currency']->convert_price( $order_totals->tip_total ) : $order_totals->sub_total - $order_totals->discount_total + $order_totals->fee_total + $order_totals->tip_total, 2, '.', '' ),
						)
					),
					"custom"			=> $order_id,
					"invoice_number"	=> $order_id
				)
			)
		);
		if( $tax_total > 0 ){
			$transaction_data->transactions[0]->amount->details->tax = number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $tax_total ) : $tax_total, 2, '.', '' );
		}
		if( $order_totals->shipping_total > 0 ){
			$transaction_data->transactions[0]->amount->details->shipping = number_format( ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $GLOBALS['currency']->convert_price( $order_totals->shipping_total ) : $order_totals->shipping_total, 2, '.', '' );
		}

		// Personal APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_POST['paypal_payment_id'] ) ) . '/execute' : "https://api.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_POST['paypal_payment_id'] ) ) . '/execute';
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => json_encode( $transaction_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal Express Execute CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Express Execute Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP	
		}else{

			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );
			$webhook_url = wp_easycart_hook_url( 'paypal-webhook' );

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( payment_execute ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'payment_execute',
				array( 'merchantID' => $merchant_id, 'webhookURL' => $webhook_url, 'paypalPaymentID' => preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_POST['paypal_payment_id'] ) ) ),
				json_encode( $transaction_data ),
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal Express Execute CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Express Execute Response", self::log_answer( $response ) );
			}

		}

		$json = json_decode( $response['body'] );
		if( !isset( $json->state ) )
			return false;

		$state = $json->state;
		$transactions = $json->transactions;
		if( count( $transactions ) > 0 ){
			if( isset( $transactions[0]->related_resources ) ){
				if( count( $transactions[0]->related_resources ) > 0 ){
					if( isset( $transactions[0]->related_resources[0]->sale ) ){
						if( isset( $transactions[0]->related_resources[0]->sale->state ) ){
							if( $transactions[0]->related_resources[0]->sale->state == 'pending' ){
								$state = 'pending';
							}
						}
					}
				}
			}
		}

		// Redirect if Approved or Denied
		if( $state == 'approved' || $state == 'pending' ){
			$wpdb->query( $wpdb->prepare( "UPDATE ec_order SET gateway_transaction_id = %s, order_gateway = 'paypal-express' WHERE order_id = %d", $json->transactions[0]->related_resources[0]->sale->id, $order_id ) );
			return $state;

		}else{
			return false;
		}
	}
	
	/**
	 * Capture an approved PayPal order ( the Smart Buttons' onApprove ) and make the store's order for it.
	 *
	 * 6.0.4: one order per payment. A repeated request for the same PayPal order ( a second click after an error, a network
	 * retry ) waits for the request that is capturing it and answers with the order that request made: PayPal refuses a second
	 * capture, which read as a failed payment ( and a decline for checkout protection ) although the shopper had paid.
	 *
	 * @param string $paypal_order_id PayPal order id.
	 * @return string|false The page to send the shopper to, or false ( $this->capture_busy says when it was not tried ).
	 */
	public function capture_order( $paypal_order_id ) {
		$this->capture_busy      = false;
		$this->capture_refused   = false;
		$this->captured_order_id = 0;

		$key  = self::payment_key( $paypal_order_id );
		$lock = wp_easycart_payment_key_lock( 'paypal', $key );
		$done = wp_easycart_payment_key_order_id( 'paypal', $key );
		if ( $done ) {
			wp_easycart_payment_key_unlock( 'paypal', $key );
			return esc_url_raw( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $done ) ) );
		}
		if ( false === $lock ) {
			$this->capture_busy = true; /* another request is still capturing it: never a second capture */
			return false;
		}
		/* 6.0.9: only a PayPal order this checkout started ( create_order() ) is captured here; any other is never sent to PayPal. */
		if ( ! self::started_here( $key ) ) {
			$this->capture_refused = true;
			$refused_db            = new ec_db();
			$refused_db->insert_response( 0, 1, 'PayPal Express Capture Order Refused', 'PayPal order ' . $key . ' was not started by this checkout, so it was not captured.' );
			wp_easycart_payment_key_unlock( 'paypal', $key );
			return false;
		}
		$result = $this->capture_order_once( $paypal_order_id );
		if ( $result && $this->captured_order_id > 0 ) {
			wp_easycart_payment_key_record( 'paypal', $key, $this->captured_order_id );
			self::forget_started( $key );
		}
		wp_easycart_payment_key_unlock( 'paypal', $key );
		return $result;
	}

	/**
	 * The PayPal order id as every checkout path names it ( one key for the Smart Buttons and the review page ).
	 *
	 * @since 6.0.4
	 * @param string $paypal_order_id PayPal order or payment id.
	 * @return string
	 */
	public static function payment_key( $paypal_order_id ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $paypal_order_id ) );
	}

	/**
	 * The currency a PayPal checkout is sent in: the shopper's ( the ec_convert_to cookie ) while "Use the selected currency" is on
	 * and the store converts to it, by ec_currency's own rule ( the base currency, or the first entry for it in
	 * ec_option_exchange_rates, with a rate above 0 ), else PayPal's currency.
	 *
	 * 6.0.9: any three letters in the cookie were sent as the currency, while ec_currency keeps a rate of 1 for a code it has no
	 * rate for, so the amounts went unconverted in a currency worth less.
	 *
	 * @since 6.0.9
	 * @return string Currency code.
	 */
	public static function checkout_currency() {
		$fallback = strtoupper( (string) get_option( 'ec_option_paypal_currency_code' ) );
		if ( ! get_option( 'ec_option_paypal_use_selected_currency' ) || ! isset( $_COOKIE['ec_convert_to'] ) ) {
			return $fallback;
		}
		$to = substr( preg_replace( '/[^A-Z]/', '', strtoupper( sanitize_text_field( wp_unslash( $_COOKIE['ec_convert_to'] ) ) ) ), 0, 3 );
		if ( '' === $to ) {
			return $fallback;
		}
		if ( strtoupper( (string) get_option( 'ec_option_base_currency' ) ) === $to ) {
			return $to;
		}
		if ( 'payfort' === get_option( 'ec_option_payment_third_party' ) && get_option( 'ec_option_payfort_use_currency_service' ) ) {
			return $to; /* ec_currency asks Payfort for the rate */
		}
		foreach ( explode( ',', (string) get_option( 'ec_option_exchange_rates' ) ) as $pair ) {
			$rate = explode( '=', $pair );
			if ( $rate[0] === $to ) { /* the first entry for it, as ec_currency reads them */
				return ( isset( $rate[1] ) && is_numeric( $rate[1] ) && (float) $rate[1] > 0 ) ? $to : $fallback;
			}
		}
		return $fallback;
	}

	/**
	 * The option that keeps a PayPal order a checkout started ( autoload off, read straight from the database: a transient lives only
	 * in a persistent object cache, which can drop it, and on a host with a cache per web server another server never saw it ).
	 *
	 * @since 6.0.9
	 * @param string $paypal_order_id PayPal order id.
	 * @return string
	 */
	private static function started_option( $paypal_order_id ) {
		return 'wpec_paypal_started_' . md5( self::payment_key( $paypal_order_id ) );
	}

	/**
	 * Keep the PayPal order create_order() made for this checkout ( its cart session, and the amount it was sent for ).
	 *
	 * @since 6.0.9
	 * @param string      $paypal_order_id  PayPal order id.
	 * @param object|null $transaction_data What was sent to PayPal.
	 * @return void
	 */
	public static function remember_started( $paypal_order_id, $transaction_data = null ) {
		$key = self::payment_key( $paypal_order_id );
		if ( '' === $key || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) || '' === (string) $GLOBALS['ec_cart_data']->ec_cart_id ) {
			return;
		}
		self::sweep_started();
		$amount = ( is_object( $transaction_data ) && isset( $transaction_data->purchase_units[0]->amount ) ) ? $transaction_data->purchase_units[0]->amount : null;
		update_option(
			self::started_option( $key ),
			array(
				'cart'     => (string) $GLOBALS['ec_cart_data']->ec_cart_id,
				'value'    => ( $amount && isset( $amount->value ) ) ? (string) $amount->value : '',
				'currency' => ( $amount && isset( $amount->currency_code ) ) ? (string) $amount->currency_code : '',
				'expires'  => time() + self::STARTED_SECONDS,
			),
			false
		);
	}

	/**
	 * The checkout a PayPal order was started by, while it is kept.
	 *
	 * @since 6.0.9
	 * @param string $paypal_order_id PayPal order id.
	 * @return array|null cart, value, currency, expires.
	 */
	public static function started_by( $paypal_order_id ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::started_option( $paypal_order_id ) ) );
		$row = ( null !== $raw ) ? maybe_unserialize( $raw ) : null;
		if ( ! is_array( $row ) || empty( $row['cart'] ) || ( isset( $row['expires'] ) && (int) $row['expires'] < time() ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Did this checkout ( the cart session of this request ) start the PayPal order?
	 *
	 * @since 6.0.9
	 * @param string $paypal_order_id PayPal order id.
	 * @return bool
	 */
	public static function started_here( $paypal_order_id ) {
		$row  = self::started_by( $paypal_order_id );
		$cart = ( isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
		return $row && '' !== $cart && hash_equals( (string) $row['cart'], $cart );
	}

	/**
	 * Forget a started PayPal order once its order is made.
	 *
	 * @since 6.0.9
	 * @param string $paypal_order_id PayPal order id.
	 * @return void
	 */
	public static function forget_started( $paypal_order_id ) {
		delete_option( self::started_option( $paypal_order_id ) );
	}

	/**
	 * Remove started PayPal orders that ran out ( the oldest 20 a call ).
	 *
	 * @since 6.0.9
	 * @return void
	 */
	private static function sweep_started() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 20", $wpdb->esc_like( 'wpec_paypal_started_' ) . '%' ) );
		foreach ( (array) $rows as $row ) {
			$value = maybe_unserialize( $row->option_value );
			if ( ! is_array( $value ) || empty( $value['expires'] ) || (int) $value['expires'] < time() ) {
				delete_option( $row->option_name );
			}
		}
	}

	/**
	 * What PayPal must take for the order made from this cart: its grand total ( converted while "Use the selected currency" is
	 * on ), to the cent, in the currency get_transaction_data() sends.
	 *
	 * @since 6.0.9
	 * @param ec_cartpage $cartpage The cart the order is made from.
	 * @return array currency, value.
	 */
	public static function expected_payment( $cartpage ) {
		$total = ( get_option( 'ec_option_paypal_use_selected_currency' ) ) ? $cartpage->order_totals->get_converted_grand_total() : $cartpage->order_totals->grand_total;
		return array(
			'currency' => strtoupper( self::checkout_currency() ),
			'value'    => round( (float) number_format( (float) $total, 2, '.', '' ), 2 ),
		);
	}

	/**
	 * What a capture answer means for the order made from the cart ( 6.0.9 ). The order is the cart as it is now, so PayPal must have
	 * taken that cart's total, in the currency it was sent in, for this checkout; a payment that does not match makes the order on
	 * hold for the store to look at ( the money was taken ), never a paid one. A capture PayPal declined or did not make takes
	 * nothing, and makes no order.
	 *
	 * @since 6.0.9
	 * @param object      $json            PayPal's capture answer.
	 * @param ec_cartpage $cartpage        The cart the order is made from.
	 * @param string      $paypal_order_id PayPal order id.
	 * @return array result paid | pending | failed, hold ( '' or the staff note ), capture ( its id, '' when none ).
	 */
	public static function capture_result( $json, $cartpage, $paypal_order_id = '' ) {
		$out = array(
			'result'  => 'failed',
			'hold'    => '',
			'capture' => '',
		);
		if ( ! is_object( $json ) || ! isset( $json->status ) || ! is_scalar( $json->status ) ) {
			return $out;
		}
		$status  = strtoupper( (string) $json->status );
		$unit    = ( isset( $json->purchase_units ) && is_array( $json->purchase_units ) && isset( $json->purchase_units[0] ) && is_object( $json->purchase_units[0] ) ) ? $json->purchase_units[0] : null;
		$capture = ( $unit && isset( $unit->payments->captures ) && is_array( $unit->payments->captures ) && isset( $unit->payments->captures[0] ) && is_object( $unit->payments->captures[0] ) ) ? $unit->payments->captures[0] : null;
		if ( ! $capture ) {
			if ( 'COMPLETED' !== $status ) {
				return $out; /* approved but not captured: nothing was taken */
			}
			$out['result'] = 'paid';
			/* translators: %s: PayPal order id. */
			$out['hold'] = sprintf( __( 'PayPal said its order %s was paid but did not say how much it took, so this order was put on hold. Check the payment in PayPal before shipping.', 'wp-easycart' ), self::payment_key( $paypal_order_id ) );
			return $out;
		}
		$out['capture'] = ( isset( $capture->id ) && is_scalar( $capture->id ) ) ? (string) $capture->id : '';
		$state          = ( isset( $capture->status ) && is_scalar( $capture->status ) ) ? strtoupper( (string) $capture->status ) : '';
		if ( 'COMPLETED' === $state ) {
			$out['result'] = 'paid';
		} elseif ( 'PENDING' === $state ) {
			$out['result'] = 'pending';
		} else {
			return $out; /* declined, failed: nothing was taken */
		}

		$expected  = self::expected_payment( $cartpage );
		$value     = ( isset( $capture->amount->value ) && is_numeric( $capture->amount->value ) ) ? round( (float) $capture->amount->value, 2 ) : null;
		$currency  = ( isset( $capture->amount->currency_code ) && is_scalar( $capture->amount->currency_code ) ) ? strtoupper( (string) $capture->amount->currency_code ) : '';
		$reference = ( $unit && isset( $unit->reference_id ) && is_scalar( $unit->reference_id ) ) ? (string) $unit->reference_id : '';
		$ours      = 'WPEASYCART_ORDER_' . ( ( isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) ) ? $GLOBALS['ec_cart_data']->ec_cart_id : '' );
		$paid_text = ( null !== $value ) ? number_format( $value, 2, '.', '' ) . ' ' . $currency : __( 'an amount it did not say', 'wp-easycart' );
		$due_text  = number_format( $expected['value'], 2, '.', '' ) . ' ' . $expected['currency'];
		if ( '' !== $reference && $reference !== $ours ) {
			/* translators: 1: PayPal payment id, 2: amount paid. */
			$out['hold'] = sprintf( __( 'PayPal payment %1$s ( %2$s ) was made for another checkout, so this order was put on hold. Check the payment in PayPal before shipping, and refund it if it does not belong to this order.', 'wp-easycart' ), $out['capture'], $paid_text );
		} elseif ( null === $value || $currency !== $expected['currency'] || abs( $value - $expected['value'] ) >= 0.005 ) {
			/* translators: 1: PayPal payment id, 2: amount paid, 3: the order's total. */
			$out['hold'] = sprintf( __( 'PayPal payment %1$s took %2$s, but this order\'s total is %3$s, so the order was put on hold. Check the payment in PayPal, then collect the rest or refund it before shipping.', 'wp-easycart' ), $out['capture'], $paid_text, $due_text );
		}
		return $out;
	}

	/**
	 * The capture without capture_order()'s lock: capture with PayPal, then make the order.
	 *
	 * @since 6.0.4 ( was capture_order() )
	 * @param string $paypal_order_id PayPal order id.
	 * @return string|false
	 */
	private function capture_order_once( $paypal_order_id ) {
		global $wpdb;
		$db = new ec_db( );
		$cartpage = new ec_cartpage();

		if ( ! $cartpage->order->verify_stock() ) {
			return $cartpage->cart_page . $cartpage->permalink_divider . "ec_cart_error=stock_invalid";
		}

		// Personal APP Only
		if ( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || ( ! get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ) {
			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api-m.sandbox.paypal.com/v2/checkout/orders/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $paypal_order_id ) ) . '/capture' : "https://api-m.paypal.com/v2/checkout/orders/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $paypal_order_id ) ) . '/capture';
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );
			$headr = array(
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);
			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'timeout' => 30
				)
			);
			if ( is_wp_error( $response ) ) {
				$db->insert_response( 0, 1, "PayPal Express Capture Order CURL ERROR", $response->get_error_message() );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			} else {
				$db->insert_response( 0, 0, "PayPal Express Capture Order Response", self::log_answer( $response ) );
			}

		// WP EasyCart APP
		}else{
			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );
			$webhook_url = wp_easycart_hook_url( 'paypal-webhook' );

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( capture ), signed with the store's key.
			$response = wp_easycart_paypal_connect::request(
				'capture',
				array( 'merchantID' => $merchant_id, 'webhookURL' => $webhook_url, 'orderID' => preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $paypal_order_id ) ) ),
				null,
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if ( is_wp_error( $response ) ) {
				$db->insert_response( 0, 1, "PayPal Express Capture Order CURL ERROR", $response->get_error_message() );
				$response = json_encode( (object) array( "error" => $response->get_error_message() ) );
			}else{
				$db->insert_response( 0, 0, "PayPal Express Capture Order Response", self::log_answer( $response ) );
			}
		}

		$json = json_decode( $response['body'] );
		if ( ! isset( $json->status ) ) {
			return false;
		}

		$state = $json->status;
		$payment_id = $json->id;
		if ( isset( $json->purchase_units ) && is_array( $json->purchase_units ) && count( $json->purchase_units ) > 0 ) {
			if ( isset( $json->purchase_units[0]->shipping ) && isset( $json->purchase_units[0]->shipping->name ) ) {
				$first_name = $name = $json->purchase_units[0]->shipping->name->full_name;
				$last_name = '';
				$full_name = explode( ' ', $name );
				if ( is_array( $full_name ) && count( $full_name ) > 0 ) {
					$first_name = $full_name[0];
					for ( $i = 1; $i < count( $full_name ); $i++ ) {
						if ( $i > 1 ) {
							$last_name .= ' ';
						}
						$last_name .= $full_name[ $i ];
					}
				}
				$GLOBALS['ec_cart_data']->cart_data->shipping_first_name = $GLOBALS['ec_cart_data']->cart_data->billing_first_name = sanitize_text_field( $first_name );
				$GLOBALS['ec_cart_data']->cart_data->shipping_last_name = $GLOBALS['ec_cart_data']->cart_data->billing_last_name = sanitize_text_field( $last_name );
			}
			if ( isset( $json->purchase_units[0]->shipping ) && isset( $json->purchase_units[0]->shipping->address ) ) {
				$GLOBALS['ec_cart_data']->cart_data->shipping_address_line_1 = $GLOBALS['ec_cart_data']->cart_data->billing_address_line_1 = sanitize_text_field( $json->purchase_units[0]->shipping->address->address_line_1 );
				$GLOBALS['ec_cart_data']->cart_data->shipping_address_line_2 = $GLOBALS['ec_cart_data']->cart_data->billing_address_line_2 = ( isset( $json->purchase_units[0]->shipping->address->address_line_2 ) ) ? $json->purchase_units[0]->shipping->address->address_line_2 : '';
				$GLOBALS['ec_cart_data']->cart_data->shipping_city = $GLOBALS['ec_cart_data']->cart_data->billing_city = sanitize_text_field( $json->purchase_units[0]->shipping->address->admin_area_2 );
				$GLOBALS['ec_cart_data']->cart_data->shipping_state = $GLOBALS['ec_cart_data']->cart_data->billing_state = sanitize_text_field( $json->purchase_units[0]->shipping->address->admin_area_1 );
				$GLOBALS['ec_cart_data']->cart_data->shipping_zip = $GLOBALS['ec_cart_data']->cart_data->billing_zip = sanitize_text_field( $json->purchase_units[0]->shipping->address->postal_code );
				$GLOBALS['ec_cart_data']->cart_data->shipping_country = $GLOBALS['ec_cart_data']->cart_data->billing_country = sanitize_text_field( $json->purchase_units[0]->shipping->address->country_code );
			}
			if ( isset( $json->purchase_units[0]->payments ) && isset( $json->purchase_units[0]->payments->captures ) && is_array( $json->purchase_units[0]->payments->captures ) && count( $json->purchase_units[0]->payments->captures ) > 0 ) {
				$payment_id = $json->purchase_units[0]->payments->captures[0]->id;
				if ( $json->purchase_units[0]->payments->captures[0]->status == 'PENDING' ){
					$state = 'PENDING';
				}
			}
		}
		if ( isset( $json->payer ) ) {
			if ( isset( $json->payer->name ) ) {
				if ( isset( $json->payer->name->given_name ) ) {
					$GLOBALS['ec_cart_data']->cart_data->billing_first_name = sanitize_text_field( $json->payer->name->given_name );
				}
				if ( isset( $json->payer->name->surname ) ) {
					$GLOBALS['ec_cart_data']->cart_data->billing_last_name = sanitize_text_field( $json->payer->name->surname );
				}
			}
			if ( isset( $json->payer->email_address ) ) {
				$GLOBALS['ec_cart_data']->cart_data->email = $GLOBALS['ec_user']->email = sanitize_text_field( $json->payer->email_address );
			}
			if ( isset( $json->payer->phone->phone_number->national_number ) ) {
				$paypal_phone = sanitize_text_field( $json->payer->phone->phone_number->national_number );
				$GLOBALS['ec_cart_data']->cart_data->billing_phone  = $paypal_phone;
				$GLOBALS['ec_cart_data']->cart_data->shipping_phone = $paypal_phone;
			}
		}

		if ( '' == $GLOBALS['ec_cart_data']->cart_data->is_guest ) {
			$GLOBALS['ec_cart_data']->cart_data->is_guest = true;
			$GLOBALS['ec_cart_data']->cart_data->guest_key = sanitize_text_field( $GLOBALS['ec_cart_data']->ec_cart_id );
		}

		$GLOBALS['ec_cart_data']->save_session_to_db();
		wp_easycart_cache::cart_changed();

		/*
		 * 6.0.9: the order is made from the cart as it is now, so it is paid only when PayPal took that cart's total, in the currency
		 * it was sent in, for this checkout, and the capture itself went through ( capture_result() ). A payment that does not match
		 * makes the order on hold with a staff note ( the money was taken: the store collects the rest or refunds it ); a capture
		 * PayPal declined or never made takes nothing and makes no order. Before, any answer with the status APPROVED, COMPLETED or
		 * PENDING made a paid order of the cart, whatever PayPal had taken.
		 */
		$result = self::capture_result( $json, $cartpage, $paypal_order_id );
		if ( 'failed' === $result['result'] ) {
			$db->insert_response( 0, 1, 'PayPal Express Capture Order Not Paid', 'PayPal answered ' . $state . ' without a completed or pending capture, so no order was made.' );
			return false;
		}
		if ( '' !== $result['capture'] ) {
			$payment_id = $result['capture'];
		}
		$order_id                = $cartpage->submit_paypal_order( ( 'pending' === $result['result'] ) ? 8 : 10, $result['hold'] );
		$this->captured_order_id = (int) $order_id;
		$wpdb->query( $wpdb->prepare( "UPDATE ec_order SET gateway_transaction_id = %s, order_gateway = 'paypal-express' WHERE order_id = %d", $payment_id, $order_id ) );

		return esc_url_raw( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $order_id ) ) );
	}

	public function execute_order( $order_id, $cart, $order_totals, $tax ){
		// Do a Token Check First
		$this->handle_token( );

		// Include the DB
		global $wpdb;
		$db = new ec_db( );

		// Get PayPal Order ID
		$paypal_order_id = ( isset( $_POST['paypal_order_id'] ) ) ? preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_POST['paypal_order_id'] ) ) : preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['orderID'] ) );

		// Make Sure Order ID is Uppercase
		$paypal_order_id = strtoupper( $paypal_order_id );

		// Call /pay and return true if no errors.
		$result = $this->order_pay( $paypal_order_id );

		if( $result ){

			// WP EasyCart APP Only
			if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) != '' ) || 
				( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) != '' ) ){

				// Send data to EasyCart to handle Webhooks
				$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );
				$webhook_url = wp_easycart_hook_url( 'paypal-webhook' );

				// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( add_order; the mode replaces is_sandbox ), signed with the store's key.
				$response = wp_easycart_paypal_connect::request(
					'add_order',
					array( 'orderID' => $paypal_order_id, 'merchantID' => $merchant_id, 'webhookURL' => $webhook_url ),
					null,
					array(
						'method' => 'GET',
						'timeout' => 30
					)
				);
				if( is_wp_error( $response ) ){
					$db->insert_response( $order_id, 1, "PayPal API Webhook V2 Add Order CURL ERROR", $response->get_error_message( ) );
					$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
				}else{
					$db->insert_response( $order_id, 0, "PayPal API Webhook V2 Add Order Response", self::log_answer( $response ) );
				}
			}

			$wpdb->query( $wpdb->prepare( "UPDATE ec_order SET gateway_transaction_id = %s WHERE order_id = %d", $paypal_order_id, $order_id ) );

		}

		return $result;
	}

	public function refund_express_charge( $order_id, $key, $amount ){
		$this->refund_error = '';

		// Do a Token Check First
		$this->handle_token( );

		// Include the DB
		global $wpdb;
		$db = new ec_db( );

		// Make Sure Order ID is Uppercase
		$key = strtoupper( $key );

		// WP EasyCart APP Only
		if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) != '' ) || 
			( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) != '' ) ){

			$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );
			$webhook_url = wp_easycart_hook_url( 'paypal-webhook' );

			$paypal_currency = get_option( 'ec_option_paypal_currency_code' );
			$transaction_data = (object) array( 
				"amount" 					=> (object) array(
					"total"					=> $amount,
					"currency"				=> strtoupper( $paypal_currency )
				),
				"invoice_number"			=> $order_id
			);

			// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( refund ), signed with the store's key. Connect refunds only for a
			// call signed with the key it holds for this store, once the store has one.
			$response = wp_easycart_paypal_connect::request(
				'refund',
				array( 'merchantID' => $merchant_id, 'webhookURL' => $webhook_url, 'orderID' => $key ),
				json_encode( $transaction_data ),
				array(
					'method' => 'POST',
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal Express Refund CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Express Refund Response", self::log_answer( $response ) );
				if ( wp_easycart_paypal_connect::signature_refused( $response ) ) {
					// 6.0.2: Connect refused the call's signature ( the store's key is not the one it holds ): say so, not "declined".
					$this->refund_error = wp_easycart_paypal_connect::refund_signature_text();
				}
			}

		}else{

			$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/payments/sale/" . $key . '/refund' : "https://api.paypal.com/v1/payments/sale/" . $key . '/refund';
			$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );
			$paypal_currency = get_option( 'ec_option_paypal_currency_code' );

			$headr = array( 
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $access_token,
				'PayPal-Partner-Attribution-Id' => 'LevelFourDevelopment_SP_PPM'
			);

			$transaction_data = (object) array( 
				"amount" 					=> (object) array(
					"total"					=> $amount,
					"currency"				=> strtoupper( $paypal_currency )
				),
				"invoice_number"			=> $order_id
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => json_encode( $transaction_data ),
					'timeout' => 30
				)
			);
			if( is_wp_error( $response ) ){
				$db->insert_response( $order_id, 1, "PayPal Express Refund CURL ERROR", $response->get_error_message( ) );
				$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
			}else{
				$db->insert_response( $order_id, 0, "PayPal Express Refund Response", self::log_answer( $response ) );
			}

		}

		$json = json_decode( $response['body'] );
		$state = $json->state;

		// Redirect if Approved or Denied
		if( $state == 'completed' ){
			return true;
		}else{
			return false;
		}

	}

	public function handle_token( ){

		// Authorize Sandbox Personal App
		if( get_option( 'ec_option_paypal_use_sandbox' ) == '1' && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' && 
				( !get_option( 'ec_option_paypal_sandbox_access_token_expires' ) || get_option( 'ec_option_paypal_sandbox_access_token_expires' ) < time( ) ) ){

			$db = new ec_db( );
			$url = "https://api.sandbox.paypal.com/v1/oauth2/token";
			$headr = array( );
			$headr[] = 'Accept: application/json';
			$headr[] = 'Accept-Language: en_US';

			$headr = array( 
				'Accept' => 'application/json',
				'Accept-Language' => 'en_US',
				'Authorization' => 'Basic ' . base64_encode( get_option( 'ec_option_paypal_sandbox_app_id' ) . ":" . get_option( 'ec_option_paypal_sandbox_secret' ) )
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => "grant_type=client_credentials",
					'timeout' => 30
				)
			);
			/* 6.0.4: the log keeps what came back, never the access token; a request that never reached PayPal ends here ( it was a fatal error ). */
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, 'PayPal Express Token CURL ERROR', $response->get_error_message() );
				return;
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$db->insert_response( 0, ( $status >= 200 && $status < 300 ) ? 0 : 1, 'PayPal Express Token Response', ec_logs::token_answer( $status, wp_remote_retrieve_body( $response ) ) );

			$json = json_decode( wp_remote_retrieve_body( $response ) );
			if ( is_object( $json ) && ! empty( $json->access_token ) ) {
				update_option( 'ec_option_paypal_sandbox_access_token', $json->access_token );
				update_option( 'ec_option_paypal_sandbox_access_token_expires', time() + ( isset( $json->expires_in ) ? (int) $json->expires_in : 3600 ) - 300 );
			}

		// Authorize Production	Personal App
		}else if( get_option( 'ec_option_paypal_use_sandbox' ) != '1' && get_option( 'ec_option_paypal_production_merchant_id' ) == '' && 
				( !get_option( 'ec_option_paypal_production_access_token_expires' ) || get_option( 'ec_option_paypal_production_access_token_expires' ) < time( ) ) ){

			$db = new ec_db( );
			$url = "https://api.paypal.com/v1/oauth2/token";
			$headr = array( );
			$headr[] = 'Accept: application/json';
			$headr[] = 'Accept-Language: en_US';

			$headr = array( 
				'Accept' => 'application/json',
				'Accept-Language' => 'en_US',
				'Authorization' => 'Basic ' . base64_encode( get_option( 'ec_option_paypal_production_app_id' ) . ":" . get_option( 'ec_option_paypal_production_secret' ) )
			);

			$request = new WP_Http;
			$response = $request->request( 
				$url, 
				array( 
					'method' => 'POST',
					'headers' => $headr,
					'body' => "grant_type=client_credentials",
					'timeout' => 30
				)
			);
			/* 6.0.4: the log keeps what came back, never the access token; a request that never reached PayPal ends here ( it was a fatal error ). */
			if( is_wp_error( $response ) ){
				$db->insert_response( 0, 1, 'PayPal Express Token CURL ERROR', $response->get_error_message() );
				return;
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$db->insert_response( 0, ( $status >= 200 && $status < 300 ) ? 0 : 1, 'PayPal Express Token Response', ec_logs::token_answer( $status, wp_remote_retrieve_body( $response ) ) );

			$json = json_decode( wp_remote_retrieve_body( $response ) );
			if ( is_object( $json ) && ! empty( $json->access_token ) ) {
				update_option( 'ec_option_paypal_production_access_token', $json->access_token );
				update_option( 'ec_option_paypal_production_access_token_expires', time() + ( isset( $json->expires_in ) ? (int) $json->expires_in : 3600 ) - 300 );
			}

		}
		// No token needed for EasyCart App

	}

}

add_action( 'init', 'wpeasycart_complete_paypal' );
function wpeasycart_complete_paypal( ){
	if( isset( $_GET['ec_page'] ) && $_GET['ec_page'] == 'checkout_paypal_complete' && isset( $_GET['orderID'] ) && isset( $_GET['payerID'] ) && isset( $_GET['paymentID'] ) && isset( $_GET['paymentToken'] ) ){

		// Handle Token First
		$paypal = new ec_paypal( );
		$paypal->handle_token( );

		// Include the DB
		$db = new ec_db( );

		// Setup Linking Info
		$cart_page_id = get_option( 'ec_option_cartpage' );
		if( function_exists( 'icl_object_id' ) ){
			$cart_page_id = icl_object_id( $cart_page_id, 'page', true, ICL_LANGUAGE_CODE );
		}
		$cart_page = get_permalink( $cart_page_id );
		if( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ){
			$https_class = new WordPressHTTPS( );
			$cart_page = $https_class->makeUrlHttps( $cart_page );
		}

		if( substr_count( $cart_page, '?' ) )						$permalink_divider = "&";
		else														$permalink_divider = "?";

		// Verify the Order is Legit
		if( get_option( 'ec_option_paypal_use_sandbox' ) == '1' ){
			$url = "https://api.sandbox.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) );
		}else{
			$url = "https://api.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) );
		}

		if( get_option( 'ec_option_paypal_use_sandbox' ) ){
			$access_token = get_option( 'ec_option_paypal_sandbox_access_token' );
		}else{
			$access_token = get_option( 'ec_option_paypal_production_access_token' );
		}

		$headr = array( 
			'Content-Type' => 'application/json',
			'Authorization' => 'Bearer ' . $access_token
		);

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
			$db->insert_response( $order_id, 1, "PayPal Express CURL ERROR", $response->get_error_message( ) );
			$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
		}else{
			$db->insert_response( $order_id, 0, "PayPal Express Response", ec_paypal::log_answer( $response ) );
		}

		$json = json_decode( $response['body'] );
		$state = $json->state;

		// Redirect if Approved or Denied
		if( $state == 'approved' ){
			$cartpage = new ec_cartpage( );
			$order_id = $cartpage->submit_paypal_order( );
		}

		// Redirect either way. Third party pending when not able to verify payment.
		wp_redirect( esc_url_raw( wpeasycart_links()->get_cart_page( 'checkout_success', array( 'order_id' => (int) $order_id ) ) ) );
		die( );
	}
}

add_action( 'wp_ajax_wp_easycart_ajax_init_paypal_express', 'wp_easycart_ajax_init_paypal_express' );
add_action( 'wp_ajax_nopriv_wp_easycart_ajax_init_paypal_express', 'wp_easycart_ajax_init_paypal_express' );
function wp_easycart_ajax_init_paypal_express( ){
	if ( ! wp_verify_nonce( sanitize_text_field( $_POST['ec_cart_form_nonce'] ), 'wp-easycart-paypal-init-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ) {
		die();
	}
	/* 6.0.2 checkout protection: PayPal's card button can be used for card testing too. */
	if ( class_exists( 'wp_easycart_checkout_guard' ) && is_wp_error( wp_easycart_checkout_guard::check( 'paypal', array( 'gateway' => 'paypal' ) ) ) ) {
		echo esc_attr( 'error' );
		die();
	}
	ob_start();
	$GLOBALS['ec_cart_data']->cart_data->payment_method = 'third_party';
	$GLOBALS['ec_cart_data']->save_session_to_db();
	$paypal = new ec_paypal( );
	$is_payment = ( isset( $_POST['is_payment_page'] ) ) ? (int) $_POST['is_payment_page'] : 0;
	ob_get_clean();
	echo esc_attr( trim( $paypal->create_order( $is_payment ) ) );
	die( );
}

add_action( 'wp_ajax_wp_easycart_ajax_shipping_paypal_express', 'wp_easycart_ajax_shipping_paypal_express' );
add_action( 'wp_ajax_nopriv_wp_easycart_ajax_shipping_paypal_express', 'wp_easycart_ajax_shipping_paypal_express' );
function wp_easycart_ajax_shipping_paypal_express(){
	if ( ! wp_verify_nonce( sanitize_text_field( $_POST['ec_cart_form_nonce'] ), 'wp-easycart-paypal-shipping-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ) {
		die();
	}

	$paypal = new ec_paypal();
	$paypal->update_order( sanitize_text_field( $_POST['orderID'] ), $_POST['shippingAddress'], $_POST['selectedRate'] ); // XSS OK, Array items handled separately.
	// Get cart and totals
	$cartpage = new ec_cartpage();
	$cart = new ec_cart( $GLOBALS['ec_cart_data']->ec_cart_id );
	$order_totals = ec_get_order_totals( $cart );
	$displayItems = wpeasycart_get_cart_display_items( $cart, $order_totals, $order_totals->tax );
	$return_cart_data = ec_get_cart_data();
	unset( $return_cart_data['paypal_express_button'] );
	// Output new info
	$result = (object) array(
		'shipping_options' 	=> $cartpage->ec_cart_display_shipping_methods_square_dynamic( wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ),wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ) ),
		'display_items'		=> $cartpage->get_dynamic_square_line_items(),
		'total'				=> number_format( $order_totals->grand_total, 2, '.', '' ),
		'cart_data'			=> $return_cart_data
	);
	echo json_encode( $result );
	die( );
}

add_action( 'wp_ajax_wp_easycart_ajax_complete_paypal_express', 'wp_easycart_ajax_complete_paypal_express' );
add_action( 'wp_ajax_nopriv_wp_easycart_ajax_complete_paypal_express', 'wp_easycart_ajax_complete_paypal_express' );
function wp_easycart_ajax_complete_paypal_express( ){
	if ( ! wp_verify_nonce( sanitize_text_field( $_POST['ec_cart_form_nonce'] ), 'wp-easycart-paypal-complete-' . $GLOBALS['ec_cart_data']->ec_cart_id ) ) {
		die();
	}

	/* 6.0.6: a page that sent the store's checks ( the boxes above the express buttons, or the checkout's own terms box ) is held to them
	   before PayPal captures: the phone typed above an express button is the order's ( PayPal's own, when it sends one, replaces it ), and
	   a required phone or terms box still missing sends the shopper back with the reason. Nothing has been taken from the buyer yet. */
	if ( class_exists( 'wp_easycart_checkout_needs' ) && wp_easycart_checkout_needs::checks_sent() ) {
		wp_easycart_checkout_needs::take_express_phone();
		$wpec_needs = wp_easycart_checkout_needs::errors( true, true, true );
		if ( $wpec_needs ) {
			echo esc_url_raw( wpeasycart_links()->get_cart_page( '', array( 'ec_cart_error' => $wpec_needs[0] ) ) );
			die();
		}
	}
	/* 6.0.7: a pickup day and hour the store offers, and an open restaurant ( PayPal's button skips the page's checks ), before PayPal
	   captures. Without it, an order with no pickup day was made and kept December 31, 1969. */
	if ( class_exists( 'wp_easycart_pickup' ) ) {
		$wpec_pickup_error = wp_easycart_pickup::session_error();
		if ( '' !== $wpec_pickup_error ) {
			echo esc_url_raw( wpeasycart_links()->get_cart_page( 'checkout_payment', array( 'ec_cart_error' => $wpec_pickup_error ) ) );
			die();
		}
	}

	$paypal = new ec_paypal();
	$response =  $paypal->capture_order( sanitize_text_field( $_POST['token'] ) );
	if ( ! $response && $paypal->capture_busy ) {
		/* 6.0.4: an earlier request is still capturing this PayPal order: not a decline, and not paid twice. */
		echo esc_url_raw( wpeasycart_links()->get_cart_page( 'checkout_payment', array( 'ec_cart_error' => 'payment_processing' ) ) );
	} elseif ( ! $response ) {
		if ( class_exists( 'wp_easycart_checkout_guard' ) ) { /* 6.0.2 checkout protection counts the failed capture ( 6.0.9: and one this checkout did not start ) */
			wp_easycart_checkout_guard::record_decline(
				'paypal',
				array(
					'gateway' => 'paypal',
					'reason'  => ( $paypal->capture_refused ? 'capture_refused' : 'capture_failed' ),
				)
			);
		}
		echo esc_attr( 'error' );
	} else {
		echo esc_url_raw( $response );
	}
	die( );
}

add_action( 'init', 'wpeasycart_paypal_express_authorized' );
function wpeasycart_paypal_express_authorized( ){
	if( isset( $_GET['ec_page'] ) && $_GET['ec_page'] == 'checkout_paypal_authorized' && isset( $_GET['orderID'] ) && isset( $_GET['payerID'] ) && isset( $_GET['paymentID'] ) && isset( $_GET['paymentToken'] ) ){

		// Handle Token First
		$paypal = new ec_paypal( );
		$paypal->handle_token( );

		// Include the DB
		$db = new ec_db( );

		// Setup Linking Info
		$cart_page = wpeasycart_links()->get_cart_page();
		if ( substr_count( $cart_page, '?' ) ) {
			$permalink_divider = "&";
		} else {
			$permalink_divider = "?";
		}

		// Verify the payment is Legit
		if( apply_filters( 'wp_easycart_allow_paypal_express', false ) && isset( $_GET['paymentID'] ) && $_GET['paymentID'] != 'undefined' ){

			// PERSONAL APP ONLY
			if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
				( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

				$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) ) : "https://api.paypal.com/v1/payments/payment/" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) );
				$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

				$headr = array( 
					'Content-Type' => 'application/json',
					'Authorization' => 'Bearer ' . $access_token
				);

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
					$db->insert_response( $order_id, 1, "PayPal Express Authorized CURL ERROR", $response->get_error_message( ) );
					$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
				}else{
					$db->insert_response( $order_id, 0, "PayPal Express Authorized Response", ec_paypal::log_answer( $response ) );
				}

			// WP EasyCart APP	
			}else{

				$merchant_id = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_merchant_id' ) : get_option( 'ec_option_paypal_production_merchant_id' );

				// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( payment_verify ), signed with the store's key.
				$response = wp_easycart_paypal_connect::request(
					'payment_verify',
					array( 'paypalPaymentID' => preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) ), 'merchantID' => $merchant_id ),
					null,
					array(
						'method' => 'GET',
						'timeout' => 30
					)
				);
				if( is_wp_error( $response ) ){
					$db->insert_response( $order_id, 1, "PayPal Express Payment Verify CURL ERROR", $response->get_error_message( ) );
					$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
				}else{
					$db->insert_response( $order_id, 0, "PayPal Express Payment Verify Response", ec_paypal::log_answer( $response ) );
				}
			}

			$json = json_decode( $response['body'] );
			$state = $json->state;

			// Redirect if Approved or Denied
			if( $state == 'created' ){
				$cartpage = new ec_cartpage( );
				$cartpage->update_authorized_paypal_order( $json );
			}

			// Redirect either way. Third party pending when not able to verify payment.
			wp_redirect( $cart_page . $permalink_divider . "ec_page=checkout_payment&PID=" . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['paymentID'] ) ) . '&PYID=' . preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['payerID'] ) ) . '&PMETH=' . preg_replace( "/[^A-Za-z0-9\_]/", '', $json->payer->payment_method ) );

		}else{
			// Get PayPal Order ID
			$paypal_order_id = preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['orderID'] ) );

			// Verify the Order is Legit
			$json = $paypal->get_order_status( $paypal_order_id );

			// If error getting payment id (PayPal Bug) from PRO users, we can try to auto-correct the issue.
			if( isset( $json->name ) && $json->name == "PERMISSION_DENIED" ){

				// Verify the payment/order is Legit

				// PERSONAL APP ONLY
				if( ( get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_sandbox_merchant_id' ) == '' ) || 
					( !get_option( 'ec_option_paypal_use_sandbox' ) && get_option( 'ec_option_paypal_production_merchant_id' ) == '' ) ){

					$url = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? "https://api.sandbox.paypal.com/v1/checkout/orders/" . $paypal_order_id : "https://api.paypal.com/v1/checkout/orders/" . $paypal_order_id;
					$access_token = ( get_option( 'ec_option_paypal_use_sandbox' ) ) ? get_option( 'ec_option_paypal_sandbox_access_token' ) : get_option( 'ec_option_paypal_production_access_token' );

					$headr = array( 
						'Content-Type' => 'application/json',
						'Authorization' => 'Bearer ' . $access_token
					);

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
						$db->insert_response( $order_id, 1, "PayPal Express Order Payment Verify CURL ERROR", $response->get_error_message( ) );
						$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
					}else{
						$db->insert_response( $order_id, 0, "PayPal Express Order Payment Verify Response", ec_paypal::log_answer( $response ) );
					}

				// WP EasyCart APP
				}else{
					// 6.0.2: WP EasyCart Connect's /paypal-v3/ relay ( payment_order_verify ), signed with the store's key.
					$response = wp_easycart_paypal_connect::request(
						'payment_order_verify',
						array( 'paypalOrderID' => preg_replace( "/[^A-Za-z0-9\-]/", '', sanitize_text_field( $_GET['orderID'] ) ) ),
						null,
						array(
							'method' => 'GET',
							'timeout' => 30
						)
					);
					if( is_wp_error( $response ) ){
						$db->insert_response( $order_id, 1, "PayPal Express Payment/Order Verify CURL ERROR", $response->get_error_message( ) );
						$response = json_encode( (object) array( "error" => $response->get_error_message( ) ) );
					}else{
						$db->insert_response( $order_id, 0, "PayPal Express Payment/Order Verify Response", ec_paypal::log_answer( $response ) );
					}
				}

				$json = json_decode( $response['body'] );
				$state = $json->state;

			}

			// Redirect if Approved or Denied
			if( $json->status == 'APPROVED' ){
				$cartpage = new ec_cartpage( );
				$cartpage->update_authorized_paypal_order( $json );
			}

			// Redirect either way. Third party pending when not able to verify payment.
			wp_redirect( $cart_page . $permalink_divider . "ec_page=checkout_payment&PID=" . preg_replace( "/[^A-Za-z0-9\-]/", '', $json->payment_details->payment_id ) . '&PYID=' . preg_replace( "/[^A-Za-z0-9\-]/", '', $json->payer_info->payer_id ) . '&PMETH=' . preg_replace( "/[^A-Za-z0-9\_]/", '', $json->payer->payment_method ) . '&OID=' . $paypal_order_id );

		}
		die( );
	}
}

add_action( 'init', 'wpeasycart_paypal_express_partner_authorized' );
function wpeasycart_paypal_express_partner_authorized( ){
	if ( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' ) ) && is_admin() && isset( $_GET['wpeasycart_paypal_onboard'] ) && $_GET['wpeasycart_paypal_onboard'] == 'sandbox' && isset( $_GET['merchantIdInPayPal'] ) ) {
		if ( false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['wp_easycart_nonce'] ) ), 'wp-easycart-paypal' ) ) {
			return false;
		}
		update_option( 'ec_option_payment_third_party', 'paypal' );
		update_option( 'ec_option_paypal_use_sandbox', 1 );
		update_option( 'ec_option_paypal_enable_pay_now', 1 );
		update_option( 'ec_option_paypal_sandbox_app_id', '' );
		update_option( 'ec_option_paypal_sandbox_secret', '' );
		wpeasycart_paypal_onboarded( 'sandbox', preg_replace( "/[^A-Za-z0-9]/", '', sanitize_text_field( $_GET['merchantIdInPayPal'] ) ) );
		do_action( 'wpeasycart_third_party_payment_updated', get_option( 'ec_option_payment_third_party' ) );
		if ( isset( $_GET['is_setup'] ) && 'true' === $_GET['is_setup'] ) { /* 6.0.7: Store setup › Payments */
			wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment&success=paypal-connected' );
			die( );
		}
		wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment' );
		die( );

	} else if ( ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' ) ) && is_admin() && isset( $_GET['wpeasycart_paypal_onboard'] ) && $_GET['wpeasycart_paypal_onboard'] == 'production' && isset( $_GET['merchantIdInPayPal'] ) ) {
		if ( false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['wp_easycart_nonce'] ) ), 'wp-easycart-paypal' ) ) {
			return false;
		}
		update_option( 'ec_option_payment_third_party', 'paypal' );
		update_option( 'ec_option_paypal_use_sandbox', 0 );
		update_option( 'ec_option_paypal_enable_pay_now', 1 );
		update_option( 'ec_option_paypal_production_app_id', '' );
		update_option( 'ec_option_paypal_production_secret', '' );
		wpeasycart_paypal_onboarded( 'production', preg_replace( "/[^A-Za-z0-9]/", '', sanitize_text_field( $_GET['merchantIdInPayPal'] ) ) );
		do_action( 'wpeasycart_third_party_payment_updated', get_option( 'ec_option_payment_third_party' ) );
		if( isset( $_GET['is_wizard'] ) && $_GET['is_wizard'] == 'true' ){
			wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=3' );
		} else if ( isset( $_GET['is_setup'] ) && 'true' === $_GET['is_setup'] ) { /* 6.0.7: Store setup › Payments */
			wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment&success=paypal-connected' );
		}else{
			wp_redirect( 'admin.php?page=wp-easycart-settings&subpage=payment' );
		}
		die( );

	}
}

if ( ! function_exists( 'wpeasycart_paypal_onboarded' ) ) {
	/**
	 * A PayPal account came back from WP EasyCart Connect's onboarding: keep its merchant id and register it for
	 * notifications with a new key.
	 *
	 * 6.0.2: a different account than before starts clean ( the old account's registration and key belonged to it ), so a
	 * registration whose answer is lost can never leave the old key turning the new account's notifications away.
	 *
	 * @since 6.0.2
	 * @param string $mode        sandbox | production.
	 * @param string $merchant_id PayPal merchant id ( letters and digits ).
	 * @return void
	 */
	function wpeasycart_paypal_onboarded( $mode, $merchant_id ) {
		$option = ( 'sandbox' === $mode ) ? 'ec_option_paypal_sandbox_merchant_id' : 'ec_option_paypal_production_merchant_id';
		$before = (string) get_option( $option );
		update_option( $option, $merchant_id );
		if ( ! class_exists( 'wp_easycart_paypal_webhooks' ) ) {
			return;
		}
		if ( $before !== (string) $merchant_id ) {
			wp_easycart_paypal_webhooks::forget( $mode );
		}
		wp_easycart_paypal_webhooks::register(
			array(
				'rotate'  => true,
				'context' => 'connect',
			)
		);
	}
}

add_action( 'wp_head', 'wp_easycart_init_paypal_marketing' );
function wp_easycart_init_paypal_marketing( ){
	/* 6.0.2: "0" is what the PayPal panel's save stored when it had no container id ( see update_paypal() ); it is not one. */
	if ( in_array( (string) get_option( get_option( 'ec_option_paypal_use_sandbox' ) == '1' ? 'ec_option_paypal_marketing_solution_cid_sandbox' : 'ec_option_paypal_marketing_solution_cid_production' ), array( '', '0' ), true ) ) {
		return;
	}
	if( get_option( 'ec_option_paypal_use_sandbox' ) == '1' && get_option( 'ec_option_paypal_marketing_solution_cid_sandbox' ) != '' ){
		echo '<!-- PayPal BEGIN -->';
		echo '<script>';
		echo ";(function(a,t,o,m,s){a[m]=a[m]||[];a[m].push({t:new Date().getTime(),event:'snippetRun'});var f=t.getElementsByTagName(o)[0],e=t.createElement(o),d=m!=='paypalDDL'?'&m='+m:'';e.async=!0;e.src='https://www.sandbox.paypal.com/tagmanager/pptm.js?id='+s+d;f.parentNode.insertBefore(e,f);})(window,document,'script','paypalDDL','" . esc_attr( get_option( 'ec_option_paypal_marketing_solution_cid_sandbox' ) ) . "');";
		echo '</script>';
		echo '<!-- PayPal END -->';
	}else if( get_option( 'ec_option_paypal_use_sandbox' ) == '0' && get_option( 'ec_option_paypal_marketing_solution_cid_production' ) != '' ){
		echo '<!-- PayPal BEGIN -->';
		echo '<script>';
		echo ";(function(a,t,o,m,s){a[m]=a[m]||[];a[m].push({t:new Date().getTime(),event:'snippetRun'});var f=t.getElementsByTagName(o)[0],e=t.createElement(o),d=m!=='paypalDDL'?'&m='+m:'';e.async=!0;e.src='https://www.paypal.com/tagmanager/pptm.js?id='+s+d;f.parentNode.insertBefore(e,f);})(window,document,'script','paypalDDL','" . esc_attr( get_option( 'ec_option_paypal_marketing_solution_cid_production' ) ) . "');";
		echo '</script>';
		echo '<!-- PayPal END -->';
	}
}
