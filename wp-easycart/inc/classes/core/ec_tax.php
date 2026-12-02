<?php

class ec_tax{

	protected $mysqli;										// ec_db structure

	public $state_tax;										// FLOAT 15,3
	public $country_tax;									// FLOAT 15,3
	public $all_tax;										// FLOAT 15,3

	public $tax_total;										// FLOAT 15,3
	public $tax_shipping;									// BOOL

	public $duty_total;										// FLOAT 15,3
	public $vat_total;										// FLOAT 15,3
	public $shipping_total;									// FLOAT 15,3
	public $shipping_tax_total;
	public $shipping_vat_total;
	public $is_subscription;								// Bool

	// State Tax
	public $state_tax_enabled;								// BOOL
	public $state_tax_match;								// BOOL
	public $state_tax_rate;									// FLOAT 11,2

	// Country Tax
	public $country_tax_enabled;							// BOOL
	public $country_tax_match;								// BOOL
	public $country_tax_rate;								// FLOAT 11,2

	// All Tax
	public $all_tax_enabled;								// BOOL
	public $all_tax_rate;									// FLOAT 11,2

	// Duty
	public $duty_enabled;									// BOOL
	public $duty_country_match;								// BOOL
	public $duty_rate;										// FLOAT 11,2

	// VAT
	public $vat_enabled;									// BOOL
	public $vat_country_match;								// BOOL
	public $vat_rate_default;								// FLOAT 11,2
	public $vat_rate;										// FLOAT 11,2
	/** 6.0.5: the VAT each rate charged, array( array( rate, base ( without VAT ), vat ) ) ( wp_easycart_tax_classes ). */
	public $vat_breakdown = array();
	/** 6.0.5: the business rate applies ( every tax class charges it ). */
	public $vat_business = false;
	public $vat_added;										// BOOL
	public $vat_included;									// BOOL
	public $vat_rounding;									// FLOAT 11,2

	// Canada Tax
	public $easy_canada_tax_enabled;						// BOOL
	public $collect_alberta;								// BOOL
	public $collect_british_columbia;						// BOOL
	public $collect_manitoba;								// BOOL
	public $collect_new_brunswick;							// BOOL
	public $collect_newfoundland;							// BOOL
	public $collect_northwest_territories;					// BOOL
	public $collect_nova_scotia;							// BOOL
	public $collect_nunavut;								// BOOL
	public $collect_ontario;								// BOOL
	public $collect_prince_edward_island;					// BOOL
	public $collect_quebec;									// BOOL
	public $collect_saskatchewan;							// BOOL
	public $collect_yukon;									// BOOL
	public $gst;											// FLOAT 15,3
	public $gst_rate;										// FLOAT 15,3
	public $pst;											// FLOAT 15,3
	public $pst_rate;										// FLOAT 15,3
	public $hst;											// FLOAT 15,3
	public $hst_rate;										// FLOAT 15,3

	// Tax Cloud
	public $tax_cloud_enabled;								// BOOL

	// List of Countries for VAT
	public $country_list;									// Array( 'name_cnt'=>'United States', 
															//		  'iso2_cnt'=>'US', 
															//		  'vat_rate_cnt'=>'20' )

	// Passed in Values
	private $cart;                                          // ec_cart element
	private $cart_subtotal;		// Used for Duty			// FLOAT 7,2
	private $taxable_subtotal;	// Used for Tax				// FLOAT 7,2
	private $vatable_total;		// Used for VAT				// FLOAT 15,3

	public $shipping_state;									// VARCHAR 255
	public $shipping_country;								// VARCHAR 255

	public $taxfree;										// BOOLEAN

	public $fee_rules;										// Array( feerow )
	public $fees;											// Array( applied feerows + fee total )
	public $fee_discount_total;								// FLOAT 15,3 - discount subtracted from the 'order_total' fee basis

	/**
	 * The payment type every flex fee rule sees for the rest of this request, or null for the checkout's own
	 * ( use_fee_payment_type(); 'card' while an Apple Pay / Google Pay sheet asks for its totals or pays ).
	 *
	 * @since 6.0.2
	 * @var string|null
	 */
	private static $fee_payment_type_override = null;

	/**
	 * What the last role rename did to the flex fee rules this request ( rename_fee_role() ), null before one.
	 *
	 * @since 6.0.6
	 * @var array|null
	 */
	private static $fee_role_rename = null;

	/**
	 * Makes the flex fee rules see this payment type for the rest of the request, whatever the cart session says
	 * ( null gives the session's own back ).
	 *
	 * @since 6.0.2
	 * @param string|null $payment_type Payment type ( a fee rule's value, e.g. card ), or null.
	 * @return string|null The one it replaced, to put back.
	 */
	public static function use_fee_payment_type( $payment_type ) {
		$previous                        = self::$fee_payment_type_override;
		self::$fee_payment_type_override = ( null === $payment_type ) ? null : (string) $payment_type;
		return $previous;
	}

	/**
	 * Payment types that are card payments for the flex fee rules: the Stripe Payment Element names Apple Pay, Google Pay
	 * and Link by their own type, but each pays with a card ( Link with a saved card or, in the US, a bank account ).
	 *
	 * @since 6.0.2
	 * @return array
	 */
	public static function card_payment_types() {
		/**
		 * Payment types that count as a card payment for flex fees ( the fee editor's Card ).
		 *
		 * @since 6.0.2
		 * @param array $types Payment types ( Stripe Payment Element types ).
		 */
		return (array) apply_filters( 'wp_easycart_card_payment_types', array( 'card', 'apple_pay', 'google_pay', 'link' ) );
	}

	/**
	 * The payment type the flex fee rules match ( card, affirm, klarna, afterpay_clearpay, third_party, amazonpay,
	 * manual_bill, … ), from the cart session: its payment method, and for a card payment the type the Stripe Payment
	 * Element reported ( payment_type ). A card wallet is a card. Another payment method never keeps a type the Payment
	 * Element reported earlier. '' = not known yet ( rules limited to payment types then stay off ).
	 *
	 * @since 6.0.2
	 * @return string
	 */
	public static function fee_payment_type() {
		if ( null !== self::$fee_payment_type_override ) {
			return self::$fee_payment_type_override;
		}
		$cart_data = ( isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) && isset( $GLOBALS['ec_cart_data']->cart_data ) ) ? $GLOBALS['ec_cart_data']->cart_data : null;
		$method    = ( $cart_data && isset( $cart_data->payment_method ) ) ? (string) $cart_data->payment_method : '';
		$type      = ( $cart_data && isset( $cart_data->payment_type ) ) ? (string) $cart_data->payment_type : '';
		return self::fee_type_for( $method, $type );
	}

	/**
	 * The payment type the flex fee rules match for a payment method and the type the Stripe Payment Element reported
	 * ( fee_payment_type() reads them from the cart session; a pay link passes its own ).
	 *
	 * @since 6.0.6
	 * @param string $method Payment method ( credit_card, apple_pay, third_party, manual_bill, … ).
	 * @param string $type   The Payment Element's type ( card, klarna, paypal, … ), or ''.
	 * @return string
	 */
	public static function fee_type_for( $method, $type = '' ) {
		$method = (string) $method;
		$type   = (string) $type;
		if ( 'apple_pay' === $method ) {
			$type = 'card'; /* the Stripe Apple Pay / Google Pay button's own payment choice */
		} elseif ( 'credit_card' === $method ) {
			$type = ( '' === $type ) ? 'card' : $type;
		} elseif ( '' !== $method ) {
			$type = $method; /* third_party, amazonpay, manual_bill, affirm, …: never the Payment Element's last type */
		}
		/* PayPal and Amazon Pay chosen inside Stripe's payment form answer the fee options the store already has for them. */
		$element_aliases = array(
			'paypal'     => 'third_party',
			'amazon_pay' => 'amazonpay',
		);
		if ( isset( $element_aliases[ $type ] ) ) {
			$type = $element_aliases[ $type ];
		}
		if ( '' !== $type && in_array( $type, self::card_payment_types(), true ) ) {
			$type = 'card';
		}
		/**
		 * The payment type the flex fee rules match.
		 *
		 * @since 6.0.2
		 * @param string $type   Payment type.
		 * @param string $method The cart session's payment method ( 6.0.6: or the method a pay link charges ).
		 */
		return (string) apply_filters( 'wp_easycart_fee_payment_type', $type, $method );
	}

	/**
	 * Whether a flex fee rule is limited to payment types ( only then can a wallet's totals differ from the page's ).
	 *
	 * @since 6.0.2
	 * @return bool
	 */
	public function has_payment_type_fees() {
		foreach ( (array) $this->fee_rules as $fee_rule ) {
			if ( isset( $fee_rule->fee_payment_type ) && '' !== (string) $fee_rule->fee_payment_type && '[]' !== (string) $fee_rule->fee_payment_type ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 6.0.2 tax services: what this build is for ( a context name, or an array the request builder reads: context,
	 * lines, address, billing, customer, order_id, session, user, pickup_location_id ), the active service's id when it
	 * answered, and its answer ( wp_easycart_tax_quote ).
	 */
	public $tax_context;
	public $tax_provider = '';
	public $provider_quote = null;
	public $provider_request = null;

	/**
	 * 6.0.9: the VAT came from the tax service: '' ( the store's own VAT, or none ), added or included ( provider_vat() ).
	 *
	 * @var string
	 */
	public $vat_service = '';

	/**
	 * @param float        $cart_subtotal    Cart subtotal ( duty ).
	 * @param float        $taxable_subtotal Taxable subtotal after the coupon ( sales tax ).
	 * @param float        $vatable_total    VAT basis.
	 * @param string       $shipping_state   State the tax is for.
	 * @param string       $shipping_country Country the tax is for.
	 * @param bool         $taxfree          The customer is tax exempt.
	 * @param float        $shipping_total   Shipping after any shipping discount.
	 * @param mixed        $cart             ec_cart, subscription rows, or product data for a price display.
	 * @param bool         $is_subscription  A subscription's first payment.
	 * @param string|array $context          6.0.2: where the tax is worked out, for a tax service ( see wp_easycart_tax_request::from_engine() ).
	 */
	function __construct( $cart_subtotal, $taxable_subtotal, $vatable_total, $shipping_state, $shipping_country, $taxfree = false, $shipping_total = 0.00, $cart = false, $is_subscription = false, $context = null ) {

		// Initialize Structures and Lists
		$this->mysqli = new ec_db();
		$this->is_subscription = $is_subscription;
		$this->tax_context = $context;
		$this->cart = ( $cart ) ? $cart : array();
		$this->country_list = $GLOBALS['ec_countries']->countries;
		$taxrates = $this->mysqli->get_taxrates();
		$this->fee_rules = $this->mysqli->get_fees();

		// Save the Subtotals
		$this->cart_subtotal 					= 			$cart_subtotal;
		if( $this->cart_subtotal < 0 )
			$this->cart_subtotal				=			0;

		$this->taxable_subtotal 				= 			$taxable_subtotal;
		if( $this->taxable_subtotal < 0 )
			$this->taxable_subtotal				=			0;

		$this->vatable_total 					= 			$vatable_total;
		if( $this->vatable_total < 0 )
			$this->vatable_total				=			0;

		$this->shipping_total					=			$shipping_total;
		$this->shipping_tax_total = 0;
		$this->shipping_vat_total = 0;

		// Save the User Entered Data
		$this->shipping_state 					= 			apply_filters( 'wp_easycart_tax_shipping_state', strtoupper( $shipping_state ) );
		$this->shipping_country 				= 			apply_filters( 'wp_easycart_tax_shipping_country', strtoupper( $shipping_country ) );

		/* 6.0.9: the engine as a second argument ( WP EasyCart for Avalara AvaTax lets Avalara decide an exempt account's tax ). */
		$this->taxfree							=			apply_filters( 'wp_easycart_cart_taxfree', $taxfree, $this );

		// Initialize the Values to Zero/False
		$this->initialize_tax_values( );

		// Setup the Values from DB
		$this->setup_tax_info( $taxrates );

		// Calculate Actual Values (possible alternate method)
		if( apply_filters( 'wp_easycart_enable_alt_tax', false ) ){
			$this->calculate_alt_tax( );
		}else{
			$this->calculate_taxes( );
		}

		// Coupon / offer discount known at this point (set by ec_cartpage and the checkout AJAX paths before
		// ec_tax is built). ec_order_totals replaces it with the full discount_total (coupon + gift card)
		// via set_fee_discount_total() once the ec_discount object exists.
		$this->fee_discount_total = ( isset( $GLOBALS['wpeasycart_current_coupon_discount'] ) ) ? (float) $GLOBALS['wpeasycart_current_coupon_discount'] : 0;

		$this->fees = $this->calculate_fees();
	}

	/**
	 * Supply the order discount that percentage fees with fee_basis 'order_total' subtract from
	 * their basis, then recalculate the fees. Callers that never call this keep the coupon/offer
	 * discount picked up in the constructor. Recalculates only when something actually changes.
	 *
	 * @since 6.0.0
	 * @param float $discount_total ec_discount->discount_total ( coupon + gift card ).
	 */
	public function set_fee_discount_total( $discount_total ) {
		$discount_total = (float) $discount_total;
		if ( $discount_total == $this->fee_discount_total ) {
			return;
		}
		$this->fee_discount_total = $discount_total;
		if ( $this->has_order_total_fee_basis() ) {
			$this->fees = $this->calculate_fees();
		}
	}

	private function has_order_total_fee_basis() {
		foreach ( $this->fee_rules as $fee_rule ) {
			if ( 1 == $fee_rule->fee_type && isset( $fee_rule->fee_basis ) && 'order_total' == $fee_rule->fee_basis ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Basis for a percentage fee with fee_basis 'order_total': the amount the customer is actually
	 * charged, before fees and tips, so a card-processing fee ( e.g. 2.9% ) covers the whole charge.
	 *
	 *   basis = $subtotal ( cart subtotal, or the category subtotal for a category-limited fee )
	 *         + shipping_total ( shipping after any shipping discount )
	 *         + tax_total ( sales tax; already includes shipping tax when tax-on-shipping is on )
	 *         + gst + pst + hst ( Canada )
	 *         + duty_total
	 *         + vat_total when VAT is added on top ( skipped when VAT is included in prices )
	 *         - fee_discount_total ( coupon / offer discount, plus gift card once ec_order_totals runs )
	 *
	 * This mirrors ec_order_totals::get_grand_total() minus fee_total and tip_total, so fees are never
	 * part of their own basis. Never below zero.
	 *
	 * @since 6.0.0
	 */
	private function get_order_total_fee_basis( $subtotal ) {
		$basis = (float) $subtotal + (float) $this->shipping_total + (float) $this->tax_total + (float) $this->gst + (float) $this->pst + (float) $this->hst + (float) $this->duty_total;
		if ( ! $this->vat_included ) {
			$basis += (float) $this->vat_total;
		}
		$basis -= (float) $this->fee_discount_total;
		return ( $basis > 0 ) ? $basis : 0;
	}

	private function initialize_tax_values( ){
		// Overall Options
		$this->tax_shipping = get_option( 'ec_option_collect_tax_on_shipping' );

		// State Tax
		$this->state_tax_enabled 		= false;
		$this->state_tax_match 			= false;
		$this->state_tax_rate			= 0;

		// Country Tax
		$this->country_tax_enabled		= false;
		$this->country_tax_match		= false;
		$this->country_tax_rate			= 0;

		// All Tax
		$this->all_tax_enabled			= false;
		$this->all_tax_rate				= 0;

		// Duty
		$this->duty_enabled				= false;
		$this->duty_country_match		= false;
		$this->duty_rate				= 0;

		// VAT
		$this->vat_enabled				= false;
		$this->vat_country_match		= false;
		$this->vat_rate_default			= 0;
		$this->vat_rate					= 0;
		$this->vat_rounding             = ( (float) get_option( 'ec_option_vat_rounding' ) < .001 ) ? .01 : (float) get_option( 'ec_option_vat_rounding' );

		// Canada Tax
		$this->easy_canada_tax_enabled = get_option( 'ec_option_enable_easy_canada_tax' );
		$this->collect_alberta = get_option( 'ec_option_collect_alberta_tax' );
		$this->collect_british_columbia = get_option( 'ec_option_collect_british_columbia_tax' );
		$this->collect_manitoba = get_option( 'ec_option_collect_manitoba_tax' );
		$this->collect_new_brunswick = get_option( 'ec_option_collect_new_brunswick_tax' );
		$this->collect_newfoundland = get_option( 'ec_option_collect_newfoundland_tax' );
		$this->collect_northwest_territories = get_option( 'ec_option_collect_northwest_territories_tax' );
		$this->collect_nova_scotia = get_option( 'ec_option_collect_nova_scotia_tax' );
		$this->collect_nunavut = get_option( 'ec_option_collect_nunavut_tax' );
		$this->collect_ontario = get_option( 'ec_option_collect_ontario_tax' );
		$this->collect_prince_edward_island = get_option( 'ec_option_collect_prince_edward_island_tax' );
		$this->collect_quebec = get_option( 'ec_option_collect_quebec_tax' );
		$this->collect_saskatchewan = get_option( 'ec_option_collect_saskatchewan_tax' );
		$this->collect_yukon = get_option( 'ec_option_collect_yukon_tax' );
		$this->gst = 0;
		$this->gst_rate = 0;
		$this->pst = 0;
		$this->pst_rate = 0;
		$this->hst = 0;
		$this->hst_rate = 0;

		// Tax Cloud
		if( get_option( 'ec_option_tax_cloud_api_id' ) != "" && get_option( 'ec_option_tax_cloud_api_key' ) != "" )
			$this->tax_cloud_enabled = true;
		else
			$this->tax_cloud_enabled = false;

	}

	private function setup_tax_info( $taxrates ){
		foreach( $taxrates as $taxrate ){
			if( !$this->state_tax_match && $taxrate->tax_by_state ){
				$this->state_tax_enabled = true;
				if(	$this->shipping_state == $taxrate->state_code && ( $taxrate->country_code == "" || $this->shipping_country == $taxrate->country_code ) ){
					$this->state_tax_match = true;
					$this->state_tax_rate = $taxrate->state_rate;
				}
			}else if( $taxrate->tax_by_country ){
				$this->country_tax_enabled = true;
				if( $this->shipping_country == $taxrate->country_code ){
					$this->country_tax_match = true;
					$this->country_tax_rate = $taxrate->country_rate;	
				}
			}else if( $taxrate->tax_by_all ){
				$this->all_tax_enabled = true;
				$this->all_tax_rate = $taxrate->all_rate;
			}else if( $taxrate->tax_by_duty ){
				$this->duty_enabled = true;
				if( $this->shipping_country != $taxrate->duty_exempt_country_code ){
					$this->duty_country_match = true;
					$this->duty_rate = $taxrate->duty_rate;
				}
			}else if( $taxrate->tax_by_vat ){
				$this->vat_enabled = true;
				$vat_row = $taxrate;
				$this->vat_rate_default = $taxrate->vat_rate;
				$this->vat_added = $taxrate->vat_added;
				$this->vat_included = $taxrate->vat_included;
			}else if( $taxrate->tax_by_single_vat ){
				$this->vat_enabled = true;
				$this->vat_rate_default = $taxrate->vat_rate;
				$this->vat_rate = $taxrate->vat_rate;
				$this->vat_added = $taxrate->vat_added;
				$this->vat_included = $taxrate->vat_included;
			}
		}

		if( $this->vat_enabled && $this->vat_rate <= 0 ){
			for( $i=0; $i<count($this->country_list); $i++){
				if( $this->shipping_country == $this->country_list[$i]->iso2_cnt && $this->business_vat( $this->country_list[$i] ) ){
					// The rate for VAT-registered businesses ( 6.0.5: business_vat() )
					$this->vat_country_match = true;
					$this->vat_business = true;
					$this->vat_rate = get_option( 'ec_option_vat_custom_rate' );

				}else if( $this->shipping_country == $this->country_list[$i]->iso2_cnt ){
					$this->vat_country_match = true;
					$this->vat_rate = $this->country_list[$i]->vat_rate_cnt;
				}
			}
			if( ! $this->vat_country_match ){
				$this->vat_rate = ( isset( $vat_row ) ) ? $vat_row->vat_rate : 0;
			}
		}
	}

	/**
	 * Does the rate for VAT-registered businesses ( ec_option_vat_custom_rate ) apply to this order? A VAT number was entered
	 * ( the account's, else the checkout's ), the country is not marked "Apply to business", and ( 6.0.5 ) it is a business
	 * abroad: never in the store's own country, and for a store in the EU a number of another EU country that checks out in VIES
	 * ( wp_easycart_vat::business_rate_applies() ). Before 6.0.5 any number typed took the business rate, at home too.
	 *
	 * @since 6.0.5
	 * @param object|null $country_row The delivery country's ec_country row ( vat_b2b_enabled ).
	 * @return bool
	 */
	private function business_vat( $country_row = null ) {
		if ( ! get_option( 'ec_option_collect_vat_registration_number' ) ) {
			return false;
		}
		$number = ( isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) && '' != $GLOBALS['ec_user']->vat_registration_number ) ? $GLOBALS['ec_user']->vat_registration_number : '';
		if ( '' == $number && isset( $GLOBALS['ec_cart_data']->cart_data->vat_registration_number ) ) {
			$number = $GLOBALS['ec_cart_data']->cart_data->vat_registration_number;
		}
		if ( '' == trim( (string) $number ) || ( $country_row && ! empty( $country_row->vat_b2b_enabled ) ) ) {
			return false;
		}
		if ( ! class_exists( 'wp_easycart_vat' ) ) {
			return true;
		}
		$billing = isset( $GLOBALS['ec_cart_data']->cart_data->billing_country ) ? (string) $GLOBALS['ec_cart_data']->cart_data->billing_country : '';
		return wp_easycart_vat::business_rate_applies( $number, $this->shipping_country, $billing );
	}

	private function calculate_alt_tax( ){
		$this->tax_total = $this->tax_rate = $this->duty_total = $this->vat_total = $this->pst = $this->pst_rate = $this->hst = $this->hst_rate = $this->gst = $this->gst_rate = 0;

		$alt_tax_list = (object) array(
			'tax_total' => 0,
			'tax_rate' => 0,
			'duty_total' => 0,
			'vat_total' => 0,
			'vat_rate' => $this->vat_rate,
			'vat_enabled' => $this->vat_enabled,
			'pst_total' => 0,
			'pst_rate' => 0,
			'hst_total' => 0,
			'hst_rate' => 0,
			'gst_total' => 0,
			'gst_rate' => 0
		);

		$tax_settings = (object) array(
			'tax_shipping' => $this->tax_shipping,
			'state_tax_enabled' => $this->state_tax_enabled,
			'state_tax_match' => $this->state_tax_match,
			'state_tax_rate' => $this->state_tax_rate,
			'country_tax_enabled' => $this->country_tax_enabled,
			'country_tax_match' => $this->country_tax_match,
			'country_tax_rate' => $this->country_tax_rate,
			'all_tax_enabled' => $this->all_tax_enabled,
			'all_tax_rate' => $this->all_tax_rate,
			'duty_enabled' => $this->duty_enabled,
			'duty_country_match' => $this->duty_country_match,
			'duty_rate' => $this->duty_rate,
			'vat_enabled' => $this->vat_enabled,
			'vat_country_match' => $this->vat_country_match,
			'vat_rate_default' => $this->vat_rate_default,
			'vat_rate' => $this->vat_rate,
			'vat_added' => $this->vat_added,
			'vat_included' => $this->vat_included,
			'vat_rounding' => $this->vat_rounding,
			'easy_canada_tax_enabled' => $this->easy_canada_tax_enabled,
			'collect_alberta' => $this->collect_alberta,
			'collect_british_columbia' => $this->collect_british_columbia,
			'collect_manitoba' => $this->collect_manitoba,
			'collect_new_brunswick' => $this->collect_new_brunswick,
			'collect_newfoundland' => $this->collect_newfoundland,
			'collect_northwest_territories' => $this->collect_northwest_territories,
			'collect_nova_scotia' => $this->collect_nova_scotia,
			'collect_nunavut' => $this->collect_nunavut,
			'collect_ontario' => $this->collect_ontario,
			'collect_prince_edward_island' => $this->collect_prince_edward_island,
			'collect_quebec' => $this->collect_quebec,
			'collect_saskatchewan' => $this->collect_saskatchewan,
			'collect_yukon' => $this->collect_yukon,
			'tax_cloud_enabled' => $this->tax_cloud_enabled,
			'country_list' => $this->country_list,
			'taxable_subtotal' => $this->taxable_subtotal,
			'vatable_total' => $this->vatable_total,
			'taxfree' => $this->taxfree
		);

		$alt_tax_list = apply_filters( 'wp_easycart_alt_tax_calculate', $alt_tax_list, $this->cart_subtotal, $this->cart, $this->shipping_total, $tax_settings );

		$this->tax_total 						= 			$alt_tax_list->tax_total;
		$this->tax_rate 						= 			$alt_tax_list->tax_rate;
		$this->duty_total 						= 			$alt_tax_list->duty_total;
		$this->vat_total 						= 			$alt_tax_list->vat_total;
		$this->vat_rate 						= 			$alt_tax_list->vat_rate;
		$this->vat_enabled                      =           $alt_tax_list->vat_enabled;
		$this->pst 							= 			$alt_tax_list->pst_total; /* 6.0.2: ec_order_totals reads pst / hst / gst ( the filter's *_total never reached the order ). */
		$this->pst_rate 						= 			$alt_tax_list->pst_rate;
		$this->hst 							= 			$alt_tax_list->hst_total;
		$this->hst_rate 						= 			$alt_tax_list->hst_rate;
		$this->gst 							= 			$alt_tax_list->gst_total;
		$this->gst_rate 						= 			$alt_tax_list->gst_rate;

	}

	/**
	 * 6.0.9: the engine was built for a cart's lines ( a checkout ), not a price shown on its own.
	 *
	 * @since 6.0.9
	 * @return bool
	 */
	public function has_cart() {
		return ! empty( $this->cart );
	}

	private function calculate_taxes( ){
		$this->state_tax 						= 			0;
		$this->country_tax 						= 			0;
		$this->all_tax 							= 			0;
		$this->duty_total 						= 			0;
		$this->vat_total 						= 			0;

		/* 6.0.2: a tax service ( wp_easycart_tax_providers ) answers for the destinations it covers. */
		$provider_replaces = array();
		if ( ! $this->taxfree ) {
			$this->provider_quote = $this->get_provider_quote();
			if ( $this->provider_quote ) {
				$provider_replaces = wp_easycart_tax_providers::replaced( wp_easycart_tax_providers::active(), $this->provider_country() );
			}
		}

		if( $this->taxfree ){
			// Tax free order, lets not charge the customer
			$this->tax_total = 0;

		}else if( $this->tax_cloud_enabled && $this->shipping_country == 'US' && ( ! class_exists( 'wp_easycart_tax_providers' ) || wp_easycart_tax_providers::legacy_active( 'taxcloud' ) ) ){
			$this->tax_total = wpeasycart_taxcloud( )->tax_amount;
			$this->state_tax_rate = ( $this->cart_subtotal > 0 ) ? ( $this->tax_total / $this->cart_subtotal ) * 100 : 0;

		} else if ( function_exists( 'wpeasycart_taxjar' ) && wpeasycart_taxjar()->is_enabled() && 'US' == $this->shipping_country && ( ! class_exists( 'wp_easycart_tax_providers' ) || wp_easycart_tax_providers::legacy_active( 'taxjar' ) ) ) {
			$this->tax_total = wpeasycart_taxjar( )->tax_amount;
			$this->state_tax_rate = ( $this->cart_subtotal > 0 ) ? ( $this->tax_total / $this->cart_subtotal ) * 100 : 0;

		} else if ( $this->provider_quote ) {
			// 6.0.2: the service's tax replaces the state, country and global rates.
			$this->tax_total = $this->provider_quote->tax_total;
			$this->shipping_tax_total = $this->provider_quote->shipping_tax;
			if ( $this->is_subscription ) {
				/* As with the store's rates: a subscription's tax_total is the items' tax, and the checkout adds shipping_tax_total on its own. */
				$this->tax_total = max( 0, round( $this->tax_total - $this->shipping_tax_total, 2 ) );
			}
			$this->state_tax_rate = (float) $this->provider_quote->rate;
			$this->calculate_other_taxes( $provider_replaces );
			$this->provider_vat( $provider_replaces ); /* 6.0.9 */

		} else{
			// Add Shipping to Taxable Total
			if( $this->tax_shipping ){
				$this->taxable_subtotal = $this->taxable_subtotal + $this->shipping_total;
			}

			// Calculate State Tax
			if( $this->state_tax_enabled && $this->state_tax_match ) {
				if ( $this->is_subscription ) {
					$state_tax_sub_total = 0;
					for ( $i = 0; $i < count( $this->cart ); $i++ ) {
						if ( $this->cart[$i]->is_taxable ) {
							$state_tax_sub_total += round( $this->cart[$i]->item_total * $this->state_tax_rate / 100, 2 );
						}
					}
					$this->state_tax = $state_tax_sub_total;
				} else {
					$this->state_tax = $this->taxable_subtotal * $this->state_tax_rate / 100;
				}
				if( $this->tax_shipping ){
					$this->shipping_tax_total += round( $this->shipping_total * $this->state_tax_rate / 100, 2 );
				}
			}

			// Calculate Country Tax
			if( $this->country_tax_enabled && $this->country_tax_match ) {
				if ( $this->is_subscription ) {
					$country_tax_sub_total = 0;
					for ( $i = 0; $i < count( $this->cart ); $i++ ) {
						if ( $this->cart[$i]->is_taxable ) {
							$country_tax_sub_total += round( $this->cart[$i]->item_total * $this->country_tax_rate / 100, 2 );
						}
					}
					$this->country_tax = $country_tax_sub_total;
				} else {
					$this->country_tax = $this->taxable_subtotal * $this->country_tax_rate / 100;
				}
				if( $this->tax_shipping ){
					$this->shipping_tax_total += round( $this->shipping_total * $this->country_tax_rate / 100, 2 );
				}
			}

			// Calculate All Tax
			if( $this->all_tax_enabled ) {
				if ( $this->is_subscription ) {
					$all_tax_sub_total = 0;
					for ( $i = 0; $i < count( $this->cart ); $i++ ) {
						if ( $this->cart[$i]->is_taxable ) {
							$all_tax_sub_total += round( $this->cart[$i]->item_total * $this->all_tax_rate / 100, 2 );
						}
					}
					$this->all_tax = $all_tax_sub_total;
				} else {
					$this->all_tax = $this->taxable_subtotal * $this->all_tax_rate / 100;
				}
				if( $this->tax_shipping ){
					$this->shipping_tax_total += round( $this->shipping_total * $this->all_tax_rate / 100, 2 );
				}
			}

			//Calculate Sales Tax Total ( 6.0.2: the filter also gets the context and the engine )
			$this->tax_total = apply_filters( 'wp_easycart_tax_total', $this->state_tax + $this->country_tax + $this->all_tax, $this->taxable_subtotal, $this->tax_context, $this );

			// Duty, VAT and Canada tax.
			$this->calculate_other_taxes( array() );

		}

	}

	/**
	 * The active tax service's answer for this build, or null ( no service, a destination it does not cover, a build
	 * with nothing to tax such as a product price display, or a service that wants the store's own rates used ).
	 *
	 * @since 6.0.2
	 * @return wp_easycart_tax_quote|null
	 */
	private function get_provider_quote() {
		if ( ! class_exists( 'wp_easycart_tax_providers' ) || ! wp_easycart_tax_providers::active() ) {
			return null;
		}
		$request = wp_easycart_tax_request::from_engine(
			array(
				'cart'             => $this->cart,
				'cart_subtotal'    => $this->cart_subtotal,
				'taxable_subtotal' => $this->taxable_subtotal,
				'shipping_total'   => $this->shipping_total,
				'state'            => $this->shipping_state,
				'country'          => $this->shipping_country,
				'taxfree'          => $this->taxfree,
				'is_subscription'  => $this->is_subscription,
				'context'          => $this->tax_context,
				'vat'              => array( /* 6.0.9: which line amounts include VAT */
					'store'    => (bool) $this->vat_enabled,
					'included' => (bool) $this->vat_enabled && (bool) $this->vat_included,
					'shipping' => ! get_option( 'ec_option_no_vat_on_shipping' ),
				),
			)
		);
		if ( ! $request ) {
			return null;
		}
		$quote = wp_easycart_tax_providers::quote( $request );
		if ( $quote ) {
			$this->tax_provider = $quote->provider;
			$this->provider_request = $request;
		}
		return $quote;
	}

	/**
	 * 6.0.9: a service's answer that is VAT ( wp_easycart_tax_quote::$vat ) for a destination where it replaces VAT is
	 * recorded and shown as VAT, as the store's own VAT is: added to the total, or kept out of it when the line amounts
	 * already include it. Subscriptions keep the answer as tax ( their totals add VAT on top ).
	 *
	 * @since 6.0.9
	 * @param array $replaces Kinds the service replaced.
	 */
	private function provider_vat( $replaces ) {
		$kind = ( $this->provider_quote && isset( $this->provider_quote->vat ) ) ? (string) $this->provider_quote->vat : '';
		if ( ! in_array( $kind, array( 'added', 'included' ), true ) || $this->is_subscription || ! in_array( 'vat', $replaces, true ) ) {
			return;
		}
		$this->vat_service        = $kind;
		$this->vat_enabled        = true;
		$this->vat_country_match  = true;
		$this->vat_included       = ( 'included' === $kind );
		$this->vat_added          = ! $this->vat_included;
		$this->vat_total          = round( (float) $this->tax_total, 2 );
		$this->vat_rate           = round( (float) $this->provider_quote->rate, 4 );
		$this->shipping_vat_total = round( (float) $this->shipping_tax_total, 2 );
		$this->vat_breakdown      = array();
		foreach ( (array) $this->provider_quote->vat_rows as $row ) {
			if ( is_array( $row ) && isset( $row['rate'], $row['vat'] ) && (float) $row['vat'] > 0 ) {
				$this->vat_breakdown[] = array(
					'rate' => (float) $row['rate'],
					'base' => isset( $row['base'] ) ? round( (float) $row['base'], 2 ) : 0.0,
					'vat'  => round( (float) $row['vat'], 4 ),
				);
			}
		}
		if ( 1 === count( $this->vat_breakdown ) ) {
			$this->vat_rate = (float) $this->vat_breakdown[0]['rate']; /* one rate: the rate itself, not the total over the base */
		}
		$this->tax_total          = 0;
		$this->shipping_tax_total = 0;
		$this->state_tax_rate     = 0;
	}

	/**
	 * The country the service taxed ( the request's destination, which can be the billing address ).
	 *
	 * @since 6.0.2
	 * @return string
	 */
	private function provider_country() {
		return ( $this->provider_request && '' !== $this->provider_request->address['country'] ) ? $this->provider_request->address['country'] : $this->shipping_country;
	}

	/**
	 * Duty, VAT and Canada tax, after the sales tax. A tax service that covers the destination can replace any of them
	 * ( wp_easycart_tax_provider::replaces() ); the rest still come from the store's own settings.
	 *
	 * @since 6.0.2 ( moved out of calculate_taxes() )
	 * @param array $replaces Kinds the service replaced: vat, canada, duty.
	 */
	private function calculate_other_taxes( $replaces ) {
		// Calculate Duty
		if( ! in_array( 'duty', $replaces, true ) && $this->duty_enabled && $this->duty_country_match )
			$this->duty_total = $this->cart_subtotal * $this->duty_rate / 100;

		// Calculate VAT Values
		if( ! in_array( 'vat', $replaces, true ) && $this->vat_enabled && $this->is_subscription ){
			$vat_sub_total = 0;
			for ( $i = 0; $i < count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->vat_enabled ) {
					$line_rate = $this->class_rate( isset( $this->cart[$i]->tax_class ) ? $this->cart[$i]->tax_class : '' ); /* 6.0.5: tax classes */
					$vat_sub_total += round( ( $this->cart[$i]->item_total * $line_rate / 100 ) / $this->vat_rounding ) * $this->vat_rounding;
				}
			}
			$this->vat_total = $vat_sub_total;
		} else if( ! in_array( 'vat', $replaces, true ) && $this->vat_enabled ){
			$GLOBALS['ec_vat_rate'] = $this->vat_rate;
			$buckets = $this->vat_buckets(); /* 6.0.5: tax classes */
			if ( null === $buckets ) {
				if( $this->vat_included ){
					$this->vat_total = ( $this->vatable_total / ( ( $this->vat_rate / 100 ) + 1 ) ) * ( $this->vat_rate / 100 );
				}else{
					$this->vat_total = $this->vatable_total * $this->vat_rate / 100;
				}
				$this->vat_total = round( $this->vat_total / $this->vat_rounding ) * $this->vat_rounding;
				$this->vat_breakdown = ( $this->vat_total > 0 ) ? array( array( 'rate' => (float) $this->vat_rate, 'base' => round( $this->vat_included ? $this->vatable_total - $this->vat_total : $this->vatable_total, 2 ), 'vat' => round( (float) $this->vat_total, 4 ) ) ) : array();
			} else {
				/* Each rate's share of the VAT subtotal ( discounts spread over every rate ), its VAT rounded as the single rate was. */
				$weight = array_sum( $buckets );
				$this->vat_total = 0;
				$this->vat_breakdown = array();
				foreach ( $buckets as $rate => $share ) {
					$rate = (float) $rate;
					$base = ( $weight > 0 ) ? $this->vatable_total * $share / $weight : 0;
					$vat  = $this->vat_included ? ( $base / ( ( $rate / 100 ) + 1 ) ) * ( $rate / 100 ) : $base * $rate / 100;
					$vat  = round( $vat / $this->vat_rounding ) * $this->vat_rounding;
					$this->vat_total += $vat;
					$this->vat_breakdown[] = array( 'rate' => $rate, 'base' => round( $this->vat_included ? $base - $vat : $base, 2 ), 'vat' => round( $vat, 4 ) );
				}
				usort( $this->vat_breakdown, function ( $a, $b ) {
					return ( $a['rate'] === $b['rate'] ) ? 0 : ( ( $a['rate'] > $b['rate'] ) ? -1 : 1 ); /* the highest rate first */
				} );
			}
		}

		if ( ! in_array( 'vat', $replaces, true ) && $this->vat_enabled && ! get_option( 'ec_option_no_vat_on_shipping' ) ){
			$this->shipping_vat_total += round( $this->shipping_total * $this->vat_rate / 100, 2 );
		}

		// Calculate Canada Tax
		if( ! in_array( 'canada', $replaces, true ) && $this->easy_canada_tax_enabled && $this->shipping_country == "CA" ){

			$canada_tax_options = get_option( 'ec_option_canada_tax_options' );
			$user_level = $GLOBALS['ec_user']->user_level;
			if( $user_level == 'admin' || $GLOBALS['ec_user']->user_level == "" )
				$user_level = 'shopper';

			if( $canada_tax_options ){ // New Version of Canada Tax

				$this->gst_rate = 0;
				$this->pst_rate = 0;
				$this->hst_rate = 0;

				if( isset( $canada_tax_options['ec_option_collect_alberta_tax_' . $user_level] ) && $this->shipping_state == "AB" ){
					$this->gst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_british_columbia_tax_' . $user_level] ) && $this->shipping_state == "BC" ){
					$this->gst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_manitoba_tax_' . $user_level] ) && $this->shipping_state == "MB" ){
					$this->gst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_new_brunswick_tax_' . $user_level] ) && $this->shipping_state == "NB" ){
					$this->gst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_newfoundland_tax_' . $user_level] ) && ( $this->shipping_state == "NF" || $this->shipping_state == "NL" ) ){
					$this->gst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_northwest_territories_tax_' . $user_level] ) && $this->shipping_state == "NT" ){
					$this->gst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_nova_scotia_tax_' . $user_level] ) && $this->shipping_state == "NS" ){
					$this->gst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_nunavut_tax_' . $user_level] ) && $this->shipping_state == "NU" ){
					$this->gst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_ontario_tax_' . $user_level] ) && $this->shipping_state == "ON" ){
					$this->gst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_prince_edward_island_tax_' . $user_level] ) && $this->shipping_state == "PE" ){
					$this->gst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_quebec_tax_' . $user_level] ) && $this->shipping_state == "QC" ){
					$this->gst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_saskatchewan_tax_' . $user_level] ) && $this->shipping_state == "SK" ){
					$this->gst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_hst'] * 100;

				}else if( isset( $canada_tax_options['ec_option_collect_yukon_tax_' . $user_level] ) && $this->shipping_state == "YT" ){
					$this->gst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_gst'] * 100;
					$this->pst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_pst'] * 100;
					$this->hst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_hst'] * 100;

				}

				if ( $this->is_subscription ) {
					$gst_tax_sub_total = 0;
					$pst_tax_sub_total = 0;
					$hst_tax_sub_total = 0;
					for ( $i = 0; $i < count( $this->cart ); $i++ ) {
						if ( $this->cart[$i]->is_taxable ) {
							$gst_tax_sub_total += round( $this->cart[$i]->item_total * $this->gst_rate / 100, 2 );
							if ( $this->quebec_compounds_qst() ) {
								$pst_tax_sub_total += round( ( $this->cart[$i]->item_total + round( $this->cart[$i]->item_total * $this->gst_rate / 100, 2 ) ) * $this->pst_rate / 100, 2 );
							} else {
								$pst_tax_sub_total += round( $this->cart[$i]->item_total * $this->pst_rate / 100, 2 );
							}
							$hst_tax_sub_total += round( $this->cart[$i]->item_total * $this->hst_rate / 100, 2 );
						}
					}
					$this->gst = $gst_tax_sub_total;
					$this->pst = $pst_tax_sub_total;
					$this->hst = $hst_tax_sub_total;
				} else {
					$this->gst = round( $this->taxable_subtotal * ( $this->gst_rate / 100 ), 2 );
					if ( $this->quebec_compounds_qst() ) {
						$this->pst = round( ( $this->taxable_subtotal + $this->gst ) * ( $this->pst_rate / 100 ), 2 );
					} else {
						$this->pst = round( $this->taxable_subtotal * ( $this->pst_rate / 100 ), 2 );
					}
					$this->hst = round( $this->taxable_subtotal * ( $this->hst_rate / 100 ), 2 );
				}
				if( $this->tax_shipping ){
					$this->shipping_tax_total += round( $this->shipping_total * $this->gst_rate / 100, 2 );
					$this->shipping_tax_total += round( $this->shipping_total * $this->pst_rate / 100, 2 );
					$this->shipping_tax_total += round( $this->shipping_total * $this->hst_rate / 100, 2 );
				}

			}else{ // old canada tax

				if( $this->collect_alberta && $this->shipping_state == "AB" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;

				}else if( $this->collect_british_columbia && $this->shipping_state == "BC" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;
					$this->pst = round( $this->taxable_subtotal * .07, 2 );
					$this->pst_rate = 7;

				}else if( $this->collect_manitoba && $this->shipping_state == "MB" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;
					$this->pst = round( $this->taxable_subtotal * .07, 2 );
					$this->pst_rate = 7;

				}else if( $this->collect_newfoundland && ( $this->shipping_state == "NF" || $this->shipping_state == "NL" ) ){
					$this->hst = round( $this->taxable_subtotal * .15, 2 );
					$this->hst_rate = 15;

				}else if( $this->collect_new_brunswick && $this->shipping_state == "NB" ){
					$this->hst = round( $this->taxable_subtotal * .15, 2 );
					$this->hst_rate = 15;

				}else if( $this->collect_nova_scotia && $this->shipping_state == "NS" ){
					$this->hst = round( $this->taxable_subtotal * .14, 2 );
					$this->hst_rate = 14;

				}else if( $this->collect_northwest_territories && $this->shipping_state == "NT" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;

				}else if( $this->collect_nunavut && $this->shipping_state == "NU" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;

				}else if( $this->collect_ontario && $this->shipping_state == "ON" ){
					$this->hst = round( $this->taxable_subtotal * .13, 2 );
					$this->hst_rate = 13;

				}else if( $this->collect_prince_edward_island && $this->shipping_state == "PE" ){
					$this->hst = round( $this->taxable_subtotal * .15, 2 );
					$this->hst_rate = 15;

				}else if( $this->collect_quebec && $this->shipping_state == "QC" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;
					$this->pst = round( ( $this->quebec_compounds_qst() ? $this->taxable_subtotal + $this->gst : $this->taxable_subtotal ) * .09975, 2 );
					$this->pst_rate = 9.975;

				}else if( $this->collect_saskatchewan && $this->shipping_state == "SK" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;
					$this->pst = round( $this->taxable_subtotal * .06, 2 );
					$this->pst_rate = 6;

				}else if( $this->collect_yukon && $this->shipping_state == "YT" ){
					$this->gst = round( $this->taxable_subtotal * .05, 2 );
					$this->gst_rate = 5;

				}

				if ( $this->is_subscription ) {
					$gst_tax_sub_total = 0;
					$pst_tax_sub_total = 0;
					$hst_tax_sub_total = 0;
					for ( $i = 0; $i < count( $this->cart ); $i++ ) {
						if ( $this->cart[$i]->is_taxable ) {
							$gst_tax_sub_total += round( $this->cart[$i]->item_total * $this->gst_rate / 100, 2 );
							if( $this->collect_quebec && $this->quebec_compounds_qst() ){
								$pst_tax_sub_total += round( ( $this->cart[$i]->item_total + round( $this->cart[$i]->item_total * $this->gst_rate / 100, 2 ) ) * $this->pst_rate / 100, 2 );
							} else {
								$pst_tax_sub_total += round( $this->cart[$i]->item_total * $this->pst_rate / 100, 2 );
							}
							$hst_tax_sub_total += round( $this->cart[$i]->item_total * $this->hst_rate / 100, 2 );
						}
					}
					$this->gst = $gst_tax_sub_total;
					$this->pst = $pst_tax_sub_total;
					$this->hst = $hst_tax_sub_total;
				}

				if( $this->tax_shipping ){
					$this->shipping_tax_total += round( $this->shipping_total * $this->gst_rate / 100, 2 );
					$this->shipping_tax_total += round( $this->shipping_total * $this->pst_rate / 100, 2 );
					$this->shipping_tax_total += round( $this->shipping_total * $this->hst_rate / 100, 2 );
				}

			}// Close different types of canada tax

		} // Close Canada Taxation Check
	}

	public function calculate_fees() {
		/* 6.0.8: with no rules, the cart's lines can still bring a fee of their own ( a booking's refundable deposit, through
		   wp_easycart_fee_lines ). */
		if ( 0 == count( $this->fee_rules ) && ! has_filter( 'wp_easycart_fee_lines' ) ) {
			return array();
		}
		$cart_data = isset( $GLOBALS['ec_cart_data']->cart_data ) ? $GLOBALS['ec_cart_data']->cart_data : null;
		return self::fee_lines(
			$this->fee_rules,
			array(
				'country'      => isset( $cart_data->shipping_country ) ? $cart_data->shipping_country : '',
				'state'        => isset( $cart_data->shipping_state ) ? $cart_data->shipping_state : '',
				'zip'          => isset( $cart_data->shipping_zip ) ? $cart_data->shipping_zip : '',
				'city'         => isset( $cart_data->shipping_city ) ? $cart_data->shipping_city : '',
				'zone_country' => $this->shipping_country,
				'zone_state'   => $this->shipping_state,
				/* 6.0.2: one reading for every path ( Apple Pay, Google Pay and Link are card payments; see fee_payment_type() ). */
				'payment_type' => self::fee_payment_type(),
				'user_level'   => isset( $GLOBALS['ec_user']->user_level ) ? $GLOBALS['ec_user']->user_level : null,
				'items'        => isset( $this->cart->cart ) ? $this->cart->cart : array(),
				'subtotal'     => $this->cart_subtotal,
				'basis'        => function ( $subtotal ) {
					return $this->get_order_total_fee_basis( $subtotal );
				},
			)
		);
	}

	/**
	 * The flex fees a list of rules charges a shopper: the cart's ( calculate_fees() ), or 6.0.6 an order paid from its pay
	 * link ( wp_easycart_order_pay::fees() ). One set of rules for both.
	 *
	 * @since 6.0.6
	 * @param array $rules   ec_fee rows.
	 * @param array $context {
	 *     The shopper.
	 *
	 *     @type string   $country      Shipping country the country, state, ZIP and city rules match ( ISO code ).
	 *     @type string   $state        Shipping state code.
	 *     @type string   $zip          Shipping ZIP or postcode.
	 *     @type string   $city         Shipping city.
	 *     @type string   $zone_country Country the zone rules look up ( default: country ).
	 *     @type string   $zone_state   State the zone rules look up ( default: state ).
	 *     @type string   $payment_type The payment type ( fee_type_for() ); '' = not known ( payment type rules stay off ).
	 *     @type string   $user_level   The customer's role ( '' for a guest ).
	 *     @type array    $items        Lines, each with product_id and total_price ( category rules; 6.0.9 the products and
	 *                                  categories a fee leaves out, fee_left_out() ).
	 *     @type float    $subtotal     What a percentage fee is worked out on ( basis 'subtotal' ), what the cart subtotal rule
	 *                                  reads and what a top-up fee tops up ( 6.0.8; a category's own subtotal when the rule has
	 *                                  categories ).
	 *     @type callable $basis        Given the subtotal ( or a category's ), what a basis 'order_total' percentage is
	 *                                  worked out on; none = the subtotal.
	 * }
	 * @return array Fees: fee_id, label, rate, amount.
	 */
	public static function fee_lines( $rules, $context ) {
		$lines = self::fee_lines_matched( $rules, $context );
		/**
		 * The flex fees a shopper is charged ( the cart's, or an order paid from its pay link ): add, change or take out lines.
		 *
		 * @since 6.0.8
		 * @param array $lines   Fees: fee_id, label, rate, amount ( objects ).
		 * @param array $rules   The ec_fee rows checked.
		 * @param array $context The shopper ( see fee_lines() ).
		 */
		return (array) apply_filters( 'wp_easycart_fee_lines', $lines, (array) $rules, (array) $context );
	}

	/**
	 * The fee type that tops the subtotal up to an amount ( 6.0.8, #811: a small order fee ): it charges ec_fee.fee_top_up less the
	 * subtotal ( the categories' products' subtotal when the fee has categories ), nothing at or above it.
	 */
	const FEE_TOP_UP = 3;

	/**
	 * Whether a subtotal passes a fee's cart subtotal rule ( 6.0.8 ): at least fee_subtotal_min, under fee_subtotal_max; NULL / '' =
	 * no limit. In whole cents.
	 *
	 * @since 6.0.8
	 * @param object $fee_rule ec_fee row.
	 * @param float  $subtotal The subtotal the rule reads.
	 * @return bool
	 */
	public static function fee_subtotal_fits( $fee_rule, $subtotal ) {
		$cents = (int) round( (float) $subtotal * 100 );
		if ( isset( $fee_rule->fee_subtotal_min ) && null !== $fee_rule->fee_subtotal_min && '' !== $fee_rule->fee_subtotal_min && $cents < (int) round( (float) $fee_rule->fee_subtotal_min * 100 ) ) {
			return false;
		}
		if ( isset( $fee_rule->fee_subtotal_max ) && null !== $fee_rule->fee_subtotal_max && '' !== $fee_rule->fee_subtotal_max && $cents >= (int) round( (float) $fee_rule->fee_subtotal_max * 100 ) ) {
			return false;
		}
		return true;
	}

	/**
	 * 6.0.9 ( a customer: a Canada export fee that their "Pay My Invoice" product should never pay ): the database update that
	 * added ec_fee.fee_exclude_product and fee_exclude_category, the products and categories a fee leaves out. WP EasyCart PRO's
	 * fee editor offers them once this is defined and the columns are there.
	 */
	const FEE_LEAVE_OUT_DB = 156;

	/**
	 * The products and categories a fee leaves out ( 6.0.9 ), as id => true maps, or null for none. A left-out product never
	 * counts toward the fee: a cart of only left-out products is not charged, and a percentage, a top-up and the cart subtotal
	 * rule are worked out without them. A product is left out when it is chosen or is in a chosen category.
	 *
	 * @since 6.0.9
	 * @param object $fee_rule ec_fee row.
	 * @return array|null { products, categories }
	 */
	public static function fee_left_out( $fee_rule ) {
		$out     = array(
			'products'   => array(),
			'categories' => array(),
		);
		$columns = array(
			'products'   => 'fee_exclude_product',
			'categories' => 'fee_exclude_category',
		);
		foreach ( $columns as $key => $column ) {
			if ( ! is_object( $fee_rule ) || ! isset( $fee_rule->{ $column } ) ) {
				continue;
			}
			foreach ( explode( ',', (string) $fee_rule->{ $column } ) as $id ) {
				$id = (int) trim( $id );
				if ( $id > 0 ) {
					$out[ $key ][ $id ] = true;
				}
			}
		}
		return ( $out['products'] || $out['categories'] ) ? $out : null;
	}

	/**
	 * Whether a cart or order line is left out of a fee ( 6.0.9, fee_left_out() ).
	 *
	 * @since 6.0.9
	 * @param object     $line     A cart line ( ec_cartitem ) or an order line, with product_id.
	 * @param array|null $left_out fee_left_out().
	 * @return bool
	 */
	public static function fee_line_left_out( $line, $left_out ) {
		if ( ! $left_out || ! is_object( $line ) || ! isset( $line->product_id ) ) {
			return false;
		}
		$product_id = (int) $line->product_id;
		if ( isset( $left_out['products'][ $product_id ] ) ) {
			return true;
		}
		if ( $left_out['categories'] && $product_id > 0 ) {
			foreach ( (array) ec_db::get_category_values( $product_id ) as $category ) {
				if ( is_object( $category ) && isset( $category->category_id ) && isset( $left_out['categories'][ (int) $category->category_id ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * fee_lines() before its filter.
	 *
	 * @param array $rules   ec_fee rows.
	 * @param array $context The shopper.
	 * @return array
	 */
	private static function fee_lines_matched( $rules, $context ) {
		$rules = (array) $rules;
		if ( 0 == count( $rules ) || ! class_exists( 'ec_db' ) ) {
			return array();
		}
		$context          = array_merge(
			array(
				'country'      => '',
				'state'        => '',
				'zip'          => '',
				'city'         => '',
				'payment_type' => '',
				'user_level'   => null,
				'items'        => array(),
				'subtotal'     => 0,
				'basis'        => null,
			),
			(array) $context
		);
		$applicable_fees  = array();
		$shipping_country = $context['country'];
		$shipping_state   = $context['state'];
		$shipping_zip     = $context['zip'];
		$shipping_city    = $context['city'];
		$zone_country     = array_key_exists( 'zone_country', $context ) ? $context['zone_country'] : $shipping_country;
		$zone_state       = array_key_exists( 'zone_state', $context ) ? $context['zone_state'] : $shipping_state;
		$payment_type     = (string) $context['payment_type'];
		$items            = is_array( $context['items'] ) ? $context['items'] : array();
		new ec_db(); /* ec_db's lookups below are static and need its connection */
		foreach ( $rules as $fee_rule ) {
			$is_applicable = true;
			$is_cat_subtotal = false;
			$cat_based_subtotal = 0;
			$is_cat_fee_based = false;
			// 6.0.9: the lines this fee leaves out ( fee_left_out() ) never count toward it. With no lines known ( a price
			// display, a subscription's first payment ) nothing is left out, as before.
			$left_out       = self::fee_left_out( $fee_rule );
			$lines_left_out = array();
			$left_out_total = 0;
			if ( $left_out ) {
				foreach ( $items as $item_key => $cart_item ) {
					if ( self::fee_line_left_out( $cart_item, $left_out ) ) {
						$lines_left_out[ $item_key ] = true;
						$left_out_total             += isset( $cart_item->total_price ) ? (float) $cart_item->total_price : 0;
					}
				}
				if ( count( $items ) > 0 && count( $lines_left_out ) === count( $items ) ) {
					$is_applicable = false;
				}
			}
			if ( ! is_null( $fee_rule->fee_country ) && '' != $fee_rule->fee_country && '[]' != $fee_rule->fee_country ) {
				$fee_countries = explode( ',', $fee_rule->fee_country );
				if ( ! is_null( $fee_countries ) && is_array( $fee_countries ) && ! in_array( $shipping_country, $fee_countries ) ) {
					$is_applicable = false;
				}
			}
			if ( ! is_null( $fee_rule->fee_state ) && '' != $fee_rule->fee_state && '[]' != $fee_rule->fee_state ) {
				global $wpdb;
				$fee_states = explode( ',', $fee_rule->fee_state );
				$fee_state_found = false;
				foreach ( $fee_states as $fee_sta_id ) {
					$state = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_state.code_sta, ec_country.iso2_cnt FROM ec_state, ec_country WHERE ec_state.id_sta = %d AND ec_country.id_cnt = ec_state.idcnt_sta', $fee_sta_id ) );
					if ( $state && $shipping_state == $state->code_sta && $shipping_country == $state->iso2_cnt ) {
						$fee_state_found = true;
					}
				}
				if ( ! $fee_state_found ) {
					$is_applicable = false;
				}
			}
			/* ZIP and city rules are comma-separated lists ( the fee editor stores one entry per chip ). Any entry may
			 * match; each entry keeps the long-standing "contains" match, with * as a digit wildcard for ZIPs, and is
			 * escaped so characters such as / or ( in a city name cannot break the pattern. @since 6.0.0 */
			if ( '' != $fee_rule->fee_zip ) {
				$fee_zip_found = false;
				foreach ( explode( ',', (string) $fee_rule->fee_zip ) as $fee_zip_entry ) {
					$fee_zip_entry = trim( $fee_zip_entry );
					if ( '' === $fee_zip_entry ) {
						continue;
					}
					$fee_zip_rule = str_replace( '\*', '[0-9]', preg_quote( $fee_zip_entry, '/' ) );
					if ( preg_match( '/' . $fee_zip_rule . '/i', (string) $shipping_zip ) ) {
						$fee_zip_found = true;
						break;
					}
				}
				if ( ! $fee_zip_found ) {
					$is_applicable = false;
				}
			}
			if ( '' != $fee_rule->fee_city ) {
				$fee_city_found = false;
				foreach ( explode( ',', (string) $fee_rule->fee_city ) as $fee_city_entry ) {
					$fee_city_entry = trim( $fee_city_entry );
					if ( '' !== $fee_city_entry && preg_match( '/' . preg_quote( $fee_city_entry, '/' ) . '/iu', (string) $shipping_city ) ) {
						$fee_city_found = true;
						break;
					}
				}
				if ( ! $fee_city_found ) {
					$is_applicable = false;
				}
			}
			if ( ! is_null( $fee_rule->fee_category ) && '' != $fee_rule->fee_category && '[]' != $fee_rule->fee_category ) {
				$fee_categories = explode( ',', $fee_rule->fee_category );
				if ( count ( $fee_categories ) > 0 ) {
					$fee_category_found = false;
					$is_cat_fee_based = true;
					$is_cat_subtotal = true;
					foreach ( $items as $item_key => $cart_item ) {
						if ( isset( $lines_left_out[ $item_key ] ) ) {
							continue; /* 6.0.9: a left-out line neither brings the fee nor counts in the categories' subtotal */
						}
						$cart_item_found = false;
						$cart_item_categories = ec_db::get_category_values( $cart_item->product_id );
						foreach ( $cart_item_categories as $cart_item_category ) {
							if ( in_array( $cart_item_category->category_id, $fee_categories ) ) {
								$cart_item_found = true;
								$fee_category_found = true;
							}
						}
						if ( $cart_item_found ) {
							$cat_based_subtotal += $cart_item->total_price;
						}
					}
					if ( ! $fee_category_found ) {
						$is_applicable = false;
					}
				}
			}
			if ( ! is_null( $fee_rule->fee_role ) && '' != $fee_rule->fee_role && '[]' != $fee_rule->fee_role ) {
				$fee_roles = explode( ',', $fee_rule->fee_role );
				if ( ! is_null( $fee_roles ) && is_array( $fee_roles ) ) {
					$fee_role_found = false;
					/* 6.0.6: as before, or the role in other letter case or with spaces around it ( fee_roles_name() ). */
					if ( in_array( $context['user_level'], $fee_roles ) || self::fee_roles_name( $fee_roles, $context['user_level'] ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict -- the loose match every rule saved before 6.0.6 was read with, kept.
						$fee_role_found = true;
					}
					if ( ! $fee_role_found ) {
						$is_applicable = false;
					}
				}
			}
			if ( ! is_null( $fee_rule->fee_zone ) && '' != $fee_rule->fee_zone && '[]' != $fee_rule->fee_zone ) {
				$fee_zones = explode( ',', $fee_rule->fee_zone );
				if ( ! is_null( $fee_zones ) && is_array( $fee_zones ) ) {
					$fee_zone_found = false;
					$user_zones = ec_db::get_zone_ids( $zone_country, $zone_state );
					foreach ( $user_zones as $user_zone ) {
						if ( in_array( $user_zone->zone_id, $fee_zones ) ) {
							$fee_zone_found = true;
						}
					}
					if ( ! $fee_zone_found ) {
						$is_applicable = false;
					}
				}
			}
			if ( ! is_null( $fee_rule->fee_payment_type ) && '' != $fee_rule->fee_payment_type && '[]' != $fee_rule->fee_payment_type ) {
				$fee_payment_types = explode( ',', $fee_rule->fee_payment_type );
				if ( ! is_null( $fee_payment_types ) && is_array( $fee_payment_types ) ) {
					if ( '' == $payment_type || ! in_array( $payment_type, $fee_payment_types ) ) {
						$is_applicable = false;
					}
				}
			}
			/* 6.0.8: the cart subtotal rule reads the subtotal, or the products of the fee's categories ( as a percentage does ). */
			$fee_rule_subtotal = $is_cat_fee_based ? $cat_based_subtotal : (float) $context['subtotal'];
			if ( ! $is_cat_fee_based && $left_out_total > 0 ) {
				/* 6.0.9: the subtotal without the left-out lines ( what a percentage, a top-up and the subtotal rule read ). */
				$fee_rule_subtotal = max( 0, $fee_rule_subtotal - $left_out_total );
			}
			if ( $is_applicable && ! self::fee_subtotal_fits( $fee_rule, $fee_rule_subtotal ) ) {
				$is_applicable = false;
			}
			if ( $is_applicable ) {
				if ( self::FEE_TOP_UP == $fee_rule->fee_type ) {
					/* 6.0.8: tops the subtotal up to fee_top_up ( $35.00 less a $33.00 cart is $2.00 ); nothing at or above it. */
					$fee_total = round( max( 0, round( isset( $fee_rule->fee_top_up ) ? (float) $fee_rule->fee_top_up : 0, 2 ) - round( $fee_rule_subtotal, 2 ) ), 2 );
				} elseif ( 1 == $fee_rule->fee_type ) {
					$fee_basis_subtotal = ( $is_cat_fee_based || $left_out_total > 0 ) ? $fee_rule_subtotal : $context['subtotal'];
					// fee_basis 'order_total' ( 6.0.0 ) widens the basis to subtotal + shipping + tax - discounts;
					// rows saved before the column existed have no fee_basis and keep the subtotal basis.
					if ( isset( $fee_rule->fee_basis ) && 'order_total' == $fee_rule->fee_basis && is_callable( $context['basis'] ) ) {
						$fee_basis_subtotal = call_user_func( $context['basis'], $fee_basis_subtotal );
					}
					$fee_total = round( ( $fee_rule->fee_rate / 100 ) * $fee_basis_subtotal, 2 );
				} else {
					$fee_total = round( $fee_rule->fee_price, 2 );
				}
				if ( 1 == $fee_rule->fee_type && $fee_rule->fee_min > 0 && $fee_rule->fee_min > $fee_total ) {
					$fee_total = round( $fee_rule->fee_min, 2 );
				}
				if ( 1 == $fee_rule->fee_type && $fee_rule->fee_max > 0 && $fee_rule->fee_max < $fee_total ) {
					$fee_total = round( $fee_rule->fee_max, 2 );
				}
				/* 6.0.2 bug round 14: a fee that comes to nothing ( a percentage of a free cart, a 0 rate ) is left out, so no
				   zero row shows in the cart, the emails and the order. A negative fee ( a discount ) still applies. */
				if ( abs( (float) $fee_total ) < 0.005 ) {
					continue;
				}
				$applicable_fees[] = (object) array(
					'fee_id' => $fee_rule->fee_id,
					'label' => $fee_rule->fee_label,
					'rate' => $fee_rule->fee_rate,
					'amount' => $fee_total,
				);
			}
		}
		return $applicable_fees;
	}

	/* ------------------------------------------------------------------ Customer roles in flex fee rules ( 6.0.6 ) */

	/**
	 * Whether two customer role names are the same role. Users › User Roles moves a renamed role's customers with MySQL's own
	 * comparison ( UPDATE ec_user … WHERE user_level = the old name: letter case and surrounding spaces ignored ), and role prices
	 * match the same way, so flex fee rules do too ( as wp_easycart_page_access::same_role() and WP EasyCart PRO's
	 * ec_offer_engine::roles_match() ).
	 *
	 * @since 6.0.6
	 * @param mixed $a A role name.
	 * @param mixed $b Another.
	 * @return bool
	 */
	public static function same_fee_role( $a, $b ) {
		if ( ! is_scalar( $a ) || ! is_scalar( $b ) ) {
			return false;
		}
		$a = trim( (string) $a );
		$b = trim( (string) $b );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $a, 'UTF-8' ) === mb_strtolower( $b, 'UTF-8' );
		}
		return strtolower( $a ) === strtolower( $b );
	}

	/**
	 * Whether a flex fee rule's roles ( ec_fee.fee_role split at its commas ) name a role ( same_fee_role() ).
	 *
	 * @since 6.0.6
	 * @param array $roles Role names.
	 * @param mixed $label The role ( a customer's user_level ).
	 * @return bool
	 */
	public static function fee_roles_name( $roles, $label ) {
		foreach ( (array) $roles as $role ) {
			if ( self::same_fee_role( $role, $label ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The action wpeasycart_user_role_renamed ( Users › User Roles, after the role's customers moved to the new name ): every flex
	 * fee rule limited to the old name is limited to the new one, so the role's customers keep their fees. A deleted role is left in
	 * the rules on purpose, as Limit Access and Offers leave it: its customers move to another role, which must not take its fees.
	 *
	 * @since 6.0.6
	 * @param int    $role_id   ec_role id.
	 * @param string $new_label The new name.
	 * @param string $old_label The old name.
	 */
	public static function fee_role_renamed( $role_id, $new_label, $old_label ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the action's signature.
		self::$fee_role_rename = self::rename_fee_role( $old_label, $new_label );
	}

	/**
	 * What the last role rename did to the flex fee rules this request ( the role editor's answer ), null when nothing was renamed.
	 *
	 * @since 6.0.6
	 * @return array|null See rename_fee_role().
	 */
	public static function last_fee_rename() {
		return self::$fee_role_rename;
	}

	/**
	 * Put a renamed role into every flex fee rule that names it ( ec_fee.fee_role, a comma list of role names ): the old name, in any
	 * letter case and with any spaces around it, becomes the new one in its place, once; the rule's other roles keep their spelling
	 * and order. Rules for every customer ( fee_role NULL, '' or '[]' ) are left alone.
	 *
	 * @since 6.0.6
	 * @param string $old_label The old name.
	 * @param string $new_label The new name.
	 * @return array old, new, fees ( the ec_fee ids changed ).
	 */
	public static function rename_fee_role( $old_label, $new_label ) {
		global $wpdb;
		$old_label = trim( (string) $old_label );
		$new_label = trim( (string) $new_label );
		$out       = array(
			'old'  => $old_label,
			'new'  => $new_label,
			'fees' => array(),
		);
		if ( '' === $old_label || '' === $new_label || $old_label === $new_label || ! is_object( $wpdb ) ) {
			return $out;
		}
		$rows = $wpdb->get_results( "SELECT fee_id, fee_role FROM ec_fee WHERE fee_role IS NOT NULL AND fee_role != '' AND fee_role != '[]' ORDER BY fee_id ASC" );
		foreach ( (array) $rows as $row ) {
			$roles  = array();
			$found  = false;
			$placed = false;
			foreach ( explode( ',', (string) $row->fee_role ) as $role ) {
				$is_old = self::same_fee_role( $role, $old_label );
				if ( $is_old || self::same_fee_role( $role, $new_label ) ) {
					$found = $found || $is_old;
					if ( ! $placed ) {
						$roles[] = $new_label; /* the new name once, where the first of the two was */
						$placed  = true;
					}
					continue;
				}
				$roles[] = $role;
			}
			$value = implode( ',', $roles );
			if ( ! $found || $value === (string) $row->fee_role ) {
				continue;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_fee SET fee_role = %s WHERE fee_id = %d', $value, (int) $row->fee_id ) );
			$out['fees'][] = (int) $row->fee_id;
		}
		if ( ! empty( $out['fees'] ) ) {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( 'wpeasycart-fees' ); // The rules ec_db::get_fees() keeps.
			}
			foreach ( $out['fees'] as $fee_id ) {
				/* As WP EasyCart PRO's fee editor fires it when a fee is saved. */
				do_action( 'wpeasycart_fee_updated', $fee_id );
			}
		}
		return $out;
	}

	/**
	 * Quebec: charge QST on the GST-inclusive amount ( ( subtotal + GST ) * QST ).
	 * Applies to the current Canada tax settings ( ec_option_canada_tax_options )
	 * the same way the legacy Canada branch already did. Filter to false to
	 * charge QST on the pre-GST subtotal instead.
	 */
	/**
	 * Should Quebec QST be calculated on the price plus GST? No: since 1 January 2013 Revenu Québec charges
	 * QST on the selling price excluding GST, so GST 5% and QST 9.975% both apply to the same base ( 14.975%
	 * combined ). Compounding was the pre-2013 rule; a store with a specific need can still turn it on with
	 * add_filter( 'wp_easycart_quebec_compound_qst', '__return_true' ).
	 *
	 * @since 6.0.0 default changed to false.
	 */
	private function quebec_compounds_qst() {
		return 'QC' == $this->shipping_state && apply_filters( 'wp_easycart_quebec_compound_qst', false );
	}

	/** The PST/QST rate to hand a gateway that only accepts a flat rate on the subtotal. */
	private function get_compounded_pst_rate() {
		if ( $this->quebec_compounds_qst() ) {
			return round( $this->pst_rate * ( 1 + $this->gst_rate / 100 ), 4 );
		}
		return $this->pst_rate;
	}

	/**
	 * The automated tax service behind this destination, for the Square and Stripe tax rates: name ( the rate's label,
	 * '' when no service is on ) and covers ( the service prices this destination, so the store's state, country and
	 * global rates stay out ).
	 *
	 * @since 6.0.2
	 * @return array
	 */
	private function automated_rate_service() {
		$tax_cloud = get_option( 'ec_option_tax_cloud_api_id' ) != "" && get_option( 'ec_option_tax_cloud_api_key' ) != "";
		$tax_jar   = function_exists( 'wpeasycart_taxjar' ) && wpeasycart_taxjar()->is_enabled();
		if ( ! class_exists( 'wp_easycart_tax_providers' ) ) {
			$name = $tax_cloud ? 'Tax Cloud Rate' : ( $tax_jar ? 'TaxJar Rate' : '' );
			return array( 'name' => $name, 'covers' => ( '' !== $name && 'US' == $this->shipping_country ) );
		}
		$active = wp_easycart_tax_providers::active_id();
		if ( 'taxcloud' === $active ) {
			return array( 'name' => 'Tax Cloud Rate', 'covers' => ( 'US' == $this->shipping_country ) );
		}
		if ( 'taxjar' === $active ) {
			return array( 'name' => 'TaxJar Rate', 'covers' => ( 'US' == $this->shipping_country ) );
		}
		$provider = wp_easycart_tax_providers::active();
		if ( $provider && $provider->covers( $this->shipping_country ) ) {
			return array( 'name' => wp_easycart_language()->get_text( 'cart_totals', 'cart_totals_tax' ), 'covers' => true );
		}
		return array( 'name' => '', 'covers' => false );
	}

	public function get_square_tax_rates( $taxable, $vatable, $taxcloud_rate ){
		$square_taxrates = array( );
		/* 6.0.2: TaxCloud, TaxJar or a registered tax service priced the order ( $taxcloud_rate is its effective rate ); the
		   store's state, country and global rates then stay out, as they do in the engine. */
		$service = $this->automated_rate_service();
		if( $taxable && '' !== $service['name'] && $taxcloud_rate > 0 ){
			$square_taxrates[] = array( $service['name'], round( $taxcloud_rate * 100, 2 ), 'ADDITIVE', 'tax' ); /* 6.0.2: same shape as the other rows ( name, rate, type, kind ); the extra state shifted type and kind. */
		}
		$table_taxable = $taxable && ! $service['covers'];

		$taxrates = $this->mysqli->get_taxrates( );
		foreach( $taxrates as $taxrate ){
			if( $table_taxable && $taxrate->tax_by_state ){
				$this->state_tax_enabled = true;
				if(	$this->shipping_state == $taxrate->state_code && ( $taxrate->country_code == "" || $this->shipping_country == $taxrate->country_code ) && $taxrate->state_rate > 0 ){
					$square_taxrates[] = array( $taxrate->state_code . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->state_rate, 'ADDITIVE', 'tax' );

				}
			}else if( $table_taxable && $taxrate->tax_by_country && $taxrate->country_rate > 0 ){
				$this->country_tax_enabled = true;
				if( $this->shipping_country == $taxrate->country_code ){
					$square_taxrates[] = array( $taxrate->country_code . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->country_rate, 'ADDITIVE', 'tax' );
				}

			}else if( $table_taxable && $taxrate->tax_by_all && $taxrate->all_rate > 0 ){
				$square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->all_rate, 'ADDITIVE', 'tax' );

			}else if( $taxable && $taxrate->tax_by_duty ){
				$square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_duty' ), $taxrate->duty_rate, 'ADDITIVE', 'duty' );

			}else if( $vatable && ( $taxrate->tax_by_vat || $taxrate->tax_by_single_vat ) ){
				if( get_option( 'ec_option_vat_custom_rate' ) > 0 && $this->business_vat() ){
					if( $taxrate->vat_included ){
					   $square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), get_option( 'ec_option_vat_custom_rate' ), 'INCLUSIVE', 'vat' );
					}else{
					   $square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), get_option( 'ec_option_vat_custom_rate' ), 'ADDITIVE', 'vat' );
					}

				}else if( $taxrate->tax_by_single_vat && $taxrate->vat_rate > 0 ){
					if( $taxrate->vat_included ){
					   $square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $taxrate->vat_rate, 'INCLUSIVE', 'vat' );
					}else{
					   $square_taxrates[] = array( wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $taxrate->vat_rate, 'ADDITIVE', 'vat' );
					}

				}else{
					for( $i=0; $i<count($this->country_list); $i++){
						if( $this->shipping_country == $this->country_list[$i]->iso2_cnt && $this->country_list[$i]->vat_rate_cnt > 0 ){
							if( $this->business_vat( $this->country_list[$i] ) ){
								// Ignore for Businesses ( 6.0.5: business_vat() )
							}else if( $taxrate->vat_included ){
							   $square_taxrates[] = array( $this->shipping_country . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $this->country_list[$i]->vat_rate_cnt, 'INCLUSIVE', 'vat' );
							}else{
							   $square_taxrates[] = array( $this->shipping_country . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $this->country_list[$i]->vat_rate_cnt, 'ADDITIVE', 'vat' );
							}

						}
					}
				}
			}
		}

		// Calculate Canada Tax
		if( $taxable && $this->easy_canada_tax_enabled && $this->shipping_country == "CA" ){

			$canada_tax_options = get_option( 'ec_option_canada_tax_options' );
			$user_level = $GLOBALS['ec_user']->user_level;
			if( $user_level == 'admin' || $GLOBALS['ec_user']->user_level == "" )
				$user_level = 'shopper';

			if( $canada_tax_options ){ // New Version of Canada Tax

				$this->gst_rate = 0;
				$this->pst_rate = 0;
				$this->hst_rate = 0;

				$gst_tax_rule_name = 'GST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$gst_square_id = '';
				$gst_square_var = '';
				$pst_tax_rule_name = 'PST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$pst_square_id = '';
				$pst_square_var = '';
				$hst_tax_rule_name = 'HST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$hst_square_id = '';
				$hst_square_var = '';

				if( isset( $canada_tax_options['ec_option_collect_alberta_tax_' . $user_level] ) && $this->shipping_state == "AB" ){
					$this->gst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_alberta_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_alberta_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_alberta_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_british_columbia_tax_' . $user_level] ) && $this->shipping_state == "BC" ){
					$this->gst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_british_columbia_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_british_columbia_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_british_columbia_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_manitoba_tax_' . $user_level] ) && $this->shipping_state == "MB" ){
					$this->gst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_manitoba_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_manitoba_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_manitoba_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_new_brunswick_tax_' . $user_level] ) && $this->shipping_state == "NB" ){
					$this->gst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_new_brunswick_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_new_brunswick_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_new_brunswick_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_newfoundland_tax_' . $user_level] ) && ( $this->shipping_state == "NF" || $this->shipping_state == "NL" ) ){
					$this->gst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_newfoundland_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_newfoundland_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_newfoundland_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_northwest_territories_tax_' . $user_level] ) && $this->shipping_state == "NT" ){
					$this->gst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_northwest_territories_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_northwest_territories_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_northwest_territories_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_nova_scotia_tax_' . $user_level] ) && $this->shipping_state == "NS" ){
					$this->gst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_nova_scotia_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_nova_scotia_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_nova_scotia_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_nunavut_tax_' . $user_level] ) && $this->shipping_state == "NU" ){
					$this->gst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_ontario_tax_' . $user_level] ) && $this->shipping_state == "ON" ){
					$this->gst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_ontario_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_ontario_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_ontario_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_prince_edward_island_tax_' . $user_level] ) && $this->shipping_state == "PE" ){
					$this->gst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_quebec_tax_' . $user_level] ) && $this->shipping_state == "QC" ){
					$this->gst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_quebec_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_quebec_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_quebec_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_saskatchewan_tax_' . $user_level] ) && $this->shipping_state == "SK" ){
					$this->gst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_saskatchewan_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_saskatchewan_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_saskatchewan_tax_' . $user_level . '_hst_square_id';

				}else if( isset( $canada_tax_options['ec_option_collect_yukon_tax_' . $user_level] ) && $this->shipping_state == "YT" ){
					$this->gst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_gst'] * 100;
					$gst_square_var = 'ec_option_yukon_tax_' . $user_level . '_gst_square_id';

					$this->pst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_pst'] * 100;
					$pst_square_var = 'ec_option_yukon_tax_' . $user_level . '_pst_square_id';

					$this->hst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_hst'] * 100;
					$hst_square_var = 'ec_option_yukon_tax_' . $user_level . '_hst_square_id';

				}

				$gst_square_id  = ( isset( $canada_tax_options[$gst_square_var] ) ) ? $canada_tax_options[$gst_square_var] : false;
				$pst_square_id  = ( isset( $canada_tax_options[$pst_square_var] ) ) ? $canada_tax_options[$pst_square_var] : false;
				$hst_square_id  = ( isset( $canada_tax_options[$hst_square_var] ) ) ? $canada_tax_options[$hst_square_var] : false;


				$this->gst = round( $this->taxable_subtotal * ( $this->gst_rate / 100 ), 2 );
				if ( $this->quebec_compounds_qst() ) {
					$this->pst = round( ( $this->taxable_subtotal + $this->gst ) * ( $this->pst_rate / 100 ), 2 );
				} else {
					$this->pst = round( $this->taxable_subtotal * ( $this->pst_rate / 100 ), 2 );
				}
				$this->hst = round( $this->taxable_subtotal * ( $this->hst_rate / 100 ), 2 );

				if( $this->gst_rate > 0 ){
					$square_taxrates[] = array( $gst_tax_rule_name, $this->gst_rate, 'ADDITIVE', 'tax' );
				}

				if( $this->pst_rate > 0 ){
					// Square applies each rate to the line subtotal, so hand it the GST-compounded rate for Quebec.
					$square_taxrates[] = array( $pst_tax_rule_name, $this->get_compounded_pst_rate(), 'ADDITIVE', 'tax' );
				}

				if( $this->hst_rate > 0 ){
					$square_taxrates[] = array( $hst_tax_rule_name, $this->hst_rate, 'ADDITIVE', 'tax' );
				}

			}
		}
		return $square_taxrates;
	}

	public function get_square_service_charges() {
		$square_service_charges = array();
		$this->fees = $this->calculate_fees();
		if ( count( $this->fees ) > 0 ) {
			foreach ( $this->fees as $fee ) {
				$square_service_charges[] = array( esc_attr( htmlspecialchars( $fee->label ) ), $fee->amount );
			}
		}
		return $square_service_charges;
	}

	public function get_stripe_tax_rates( $taxable, $vatable, $taxcloud_rate ){
		$stripe_taxrates = array( );
		/* 6.0.2: see get_square_tax_rates(). */
		$service = $this->automated_rate_service();
		if( $taxable && '' !== $service['name'] && $taxcloud_rate > 0 ){
			$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $this->get_stripe_tax_rate( '', $service['name'], round( $taxcloud_rate * 100, 2 ), $this->shipping_state ) );
		}
		$table_taxable = $taxable && ! $service['covers'];

		$taxrates = $this->mysqli->get_taxrates( );
		foreach( $taxrates as $taxrate ){
			if( $table_taxable && $taxrate->tax_by_state ){
				$this->state_tax_enabled = true;
				if(	$this->shipping_state == $taxrate->state_code && ( $taxrate->country_code == "" || $this->shipping_country == $taxrate->country_code ) && $taxrate->state_rate > 0 ){
					if( $taxrate->stripe_taxrate_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $taxrate->stripe_taxrate_id, $taxrate->state_code . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->state_rate, $taxrate->state_code ) ){
						$this->mysqli->update_stripe_taxrate_id( $taxrate->taxrate_id, $new_stripe_taxrate_id );
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );
				}
			}else if( $table_taxable && $taxrate->tax_by_country && $taxrate->country_rate > 0 ){
				$this->country_tax_enabled = true;
				if( $this->shipping_country == $taxrate->country_code ){
					if( $taxrate->stripe_taxrate_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $taxrate->stripe_taxrate_id, $taxrate->country_code . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->country_rate, $taxrate->country_code ) ){
						$this->mysqli->update_stripe_taxrate_id( $taxrate->taxrate_id, $new_stripe_taxrate_id );
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );
				}
			}else if( $table_taxable && $taxrate->tax_by_all && $taxrate->all_rate > 0 ){
				if( $taxrate->stripe_taxrate_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $taxrate->stripe_taxrate_id, wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_tax' ), $taxrate->all_rate ) ){
					$this->mysqli->update_stripe_taxrate_id( $taxrate->taxrate_id, $new_stripe_taxrate_id );
				}
				$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );

			}else if( $taxable && $taxrate->tax_by_duty ){

			}else if( $vatable && ( $taxrate->tax_by_vat || $taxrate->tax_by_single_vat ) ){
				if( get_option( 'ec_option_vat_custom_rate' ) > 0 && $this->business_vat() ){
					if( get_option( 'ec_option_collect_vat_registration_number_stripe_id' ) != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( get_option( 'ec_option_collect_vat_registration_number_stripe_id' ), wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), get_option( 'ec_option_vat_custom_rate' ), '', $taxrate->vat_included ) ){
						update_option( 'ec_option_collect_vat_registration_number_stripe_id', $new_stripe_taxrate_id );
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => false, 'is_vat' => true, 'id' => $new_stripe_taxrate_id );

				}else if( $taxrate->tax_by_single_vat && $taxrate->vat_rate > 0 ){
					if( $taxrate->stripe_taxrate_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $taxrate->stripe_taxrate_id, wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $taxrate->vat_rate, '', $taxrate->vat_included ) ){
						$this->mysqli->update_stripe_taxrate_id( $taxrate->taxrate_id, $new_stripe_taxrate_id );
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => false, 'is_vat' => true, 'id' => $new_stripe_taxrate_id );

				}else{
					for( $i=0; $i<count($this->country_list); $i++){
						if( $this->shipping_country == $this->country_list[$i]->iso2_cnt && $this->country_list[$i]->vat_rate_cnt > 0 ){
							$this->vat_country_match = true;
							$this->vat_rate = $this->country_list[$i]->vat_rate_cnt;

							if( $this->business_vat( $this->country_list[$i] ) ){
								// Ignore for Businesses ( 6.0.5: business_vat() )
							}else if( $this->country_list[$i]->stripe_taxrate_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $this->country_list[$i]->stripe_taxrate_id, $this->shipping_country . ' ' . wp_easycart_language( )->get_text( 'cart_totals', 'cart_totals_vat' ), $this->country_list[$i]->vat_rate_cnt, $this->shipping_country, $taxrate->vat_included ) ){
								$this->mysqli->update_stripe_country_taxrate_id( $this->country_list[$i]->id_cnt, $new_stripe_taxrate_id );
							}
							$stripe_taxrates[] = (object) array( 'is_tax' => false, 'is_vat' => true, 'id' => $new_stripe_taxrate_id );
						}
					}
				}
			}
		}

		// Calculate Canada Tax
		if( $taxable && $this->easy_canada_tax_enabled && $this->shipping_country == "CA" ){

			$canada_tax_options = get_option( 'ec_option_canada_tax_options' );
			$user_level = $GLOBALS['ec_user']->user_level;
			if( $user_level == 'admin' || $GLOBALS['ec_user']->user_level == "" )
				$user_level = 'shopper';

			if( $canada_tax_options ){ // New Version of Canada Tax

				$this->gst_rate = 0;
				$this->pst_rate = 0;
				$this->hst_rate = 0;

				$gst_tax_rule_name = 'GST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$gst_stripe_id = '';
				$gst_stripe_var = '';
				$pst_tax_rule_name = 'PST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$pst_stripe_id = '';
				$pst_stripe_var = '';
				$hst_tax_rule_name = 'HST ' . $this->shipping_state . ' ' . ucwords( strtolower( $user_level ) );
				$hst_stripe_id = '';
				$hst_stripe_var = '';

				if( isset( $canada_tax_options['ec_option_collect_alberta_tax_' . $user_level] ) && $this->shipping_state == "AB" ){
					$this->gst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_alberta_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_alberta_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_alberta_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_alberta_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_british_columbia_tax_' . $user_level] ) && $this->shipping_state == "BC" ){
					$this->gst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_british_columbia_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_british_columbia_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_british_columbia_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_british_columbia_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_manitoba_tax_' . $user_level] ) && $this->shipping_state == "MB" ){
					$this->gst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_manitoba_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_manitoba_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_manitoba_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_manitoba_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_new_brunswick_tax_' . $user_level] ) && $this->shipping_state == "NB" ){
					$this->gst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_new_brunswick_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_new_brunswick_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_new_brunswick_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_new_brunswick_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_newfoundland_tax_' . $user_level] ) && ( $this->shipping_state == "NF" || $this->shipping_state == "NL" ) ){
					$this->gst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_newfoundland_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_newfoundland_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_newfoundland_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_newfoundland_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_northwest_territories_tax_' . $user_level] ) && $this->shipping_state == "NT" ){
					$this->gst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_northwest_territories_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_northwest_territories_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_northwest_territories_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_northwest_territories_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_nova_scotia_tax_' . $user_level] ) && $this->shipping_state == "NS" ){
					$this->gst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_nova_scotia_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_nova_scotia_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_nova_scotia_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_nova_scotia_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_nunavut_tax_' . $user_level] ) && $this->shipping_state == "NU" ){
					$this->gst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_nunavut_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_collect_nunavut_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_ontario_tax_' . $user_level] ) && $this->shipping_state == "ON" ){
					$this->gst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_ontario_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_ontario_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_ontario_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_ontario_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_prince_edward_island_tax_' . $user_level] ) && $this->shipping_state == "PE" ){
					$this->gst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_prince_edward_island_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_prince_edward_island_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_quebec_tax_' . $user_level] ) && $this->shipping_state == "QC" ){
					$this->gst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_quebec_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_quebec_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_quebec_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_quebec_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_saskatchewan_tax_' . $user_level] ) && $this->shipping_state == "SK" ){
					$this->gst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_saskatchewan_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_saskatchewan_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_saskatchewan_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_saskatchewan_tax_' . $user_level . '_hst_stripe_id';

				}else if( isset( $canada_tax_options['ec_option_collect_yukon_tax_' . $user_level] ) && $this->shipping_state == "YT" ){
					$this->gst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_gst'] * 100;
					$gst_stripe_var = 'ec_option_yukon_tax_' . $user_level . '_gst_stripe_id';

					$this->pst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_pst'] * 100;
					$pst_stripe_var = 'ec_option_yukon_tax_' . $user_level . '_pst_stripe_id';

					$this->hst_rate = $canada_tax_options['ec_option_yukon_tax_' . $user_level . '_hst'] * 100;
					$hst_stripe_var = 'ec_option_yukon_tax_' . $user_level . '_hst_stripe_id';

				}

				$gst_stripe_id  = ( isset( $canada_tax_options[$gst_stripe_var] ) ) ? $canada_tax_options[$gst_stripe_var] : false;
				$pst_stripe_id  = ( isset( $canada_tax_options[$pst_stripe_var] ) ) ? $canada_tax_options[$pst_stripe_var] : false;
				$hst_stripe_id  = ( isset( $canada_tax_options[$hst_stripe_var] ) ) ? $canada_tax_options[$hst_stripe_var] : false;


				$this->gst = round( $this->taxable_subtotal * ( $this->gst_rate / 100 ), 2 );
				if ( $this->quebec_compounds_qst() ) {
					$this->pst = round( ( $this->taxable_subtotal + $this->gst ) * ( $this->pst_rate / 100 ), 2 );
				} else {
					$this->pst = round( $this->taxable_subtotal * ( $this->pst_rate / 100 ), 2 );
				}
				$this->hst = round( $this->taxable_subtotal * ( $this->hst_rate / 100 ), 2 );

				if( $this->gst_rate > 0 ){
					if( $gst_stripe_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $gst_stripe_id, $gst_tax_rule_name, $this->gst_rate ) ){
						$canada_tax_options[$gst_stripe_id] = $new_stripe_taxrate_id;
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );
				}

				if( $this->pst_rate > 0 ){
					// Stripe tax rates are flat percentages of the line subtotal, so use the GST-compounded rate for Quebec.
					if( $pst_stripe_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $pst_stripe_id, $pst_tax_rule_name, $this->get_compounded_pst_rate() ) ){
						$canada_tax_options[$pst_stripe_id] = $new_stripe_taxrate_id;
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );
				}

				if( $this->hst_rate > 0 ){
					if( $hst_stripe_id != $new_stripe_taxrate_id = $this->get_stripe_tax_rate( $hst_stripe_id, $hst_tax_rule_name, $this->hst_rate ) ){
						$canada_tax_options[$hst_stripe_id] = $new_stripe_taxrate_id;
					}
					$stripe_taxrates[] = (object) array( 'is_tax' => true, 'is_vat' => false, 'id' => $new_stripe_taxrate_id );
				}

			}
		}
		return $stripe_taxrates;
	}

	public function get_stripe_tax_rate( $stripe_taxrate_id, $display_name, $tax_rate, $jurisdiction = '', $inclusive = false ){
		if( get_option( 'ec_option_payment_process_method' ) == 'stripe' )
			$stripe = new ec_stripe( );
		else
			$stripe = new ec_stripe_connect( );

		if( $stripe_taxrate_id != '' ){
			$taxrate_check_result = $stripe->get_taxrate( $stripe_taxrate_id );
			if( $taxrate_check_result ){
				if( number_format( $taxrate_check_result->percentage, 3 ) == number_format( $tax_rate, 3 ) && (bool) $taxrate_check_result->inclusive == $inclusive ){
					return $taxrate_check_result->id;
				}
			}
		}
		$taxrate_item = $stripe->add_taxrate( $display_name, $tax_rate, $jurisdiction, $inclusive );
		if( !$taxrate_item )
			return false;

		return $taxrate_item->id;
	}

	public function get_tax_rate( ){
		return $this->state_tax_rate + $this->all_tax_rate + $this->country_tax_rate + $this->gst_rate + $this->hst_rate + $this->pst_rate + $this->vat_rate;
	}

	public function is_tax_enabled() {
		$is_tax_enabled = false;
		/* 6.0.2: a store that only uses TaxJar shows its Tax row too, and so does one using a registered tax service. */
		if ( $this->state_tax_enabled || $this->country_tax_enabled || $this->all_tax_enabled || $this->tax_cloud_enabled || ( function_exists( 'wpeasycart_taxjar' ) && wpeasycart_taxjar()->is_enabled() ) || ( class_exists( 'wp_easycart_tax_providers' ) && null !== wp_easycart_tax_providers::active() ) ) {
			$is_tax_enabled = true;
		}
		return apply_filters( 'wp_easycart_is_tax_enabled', $is_tax_enabled );
	}

	public function is_duty_enabled() {
		$is_duty_enabled = false;
		if ( $this->duty_enabled && $this->duty_country_match ) {
			$is_duty_enabled = true;
		}
		return apply_filters( 'wp_easycart_is_duty_enabled', $is_duty_enabled );
	}

	/**
	 * 6.0.5 ( tax classes ): the cart's lines, whether the cart came as a list or as an object holding one.
	 *
	 * @return array
	 */
	private function vat_lines() {
		if ( is_object( $this->cart ) && isset( $this->cart->cart ) && is_array( $this->cart->cart ) ) {
			return $this->cart->cart;
		}
		return is_array( $this->cart ) ? $this->cart : array();
	}

	/**
	 * 6.0.5: the VAT rate for a tax class on this order: the class's rate for the destination ( wp_easycart_tax_classes::rate() ),
	 * the standard rate for no class or a class with no rate, the business rate for a business abroad.
	 *
	 * @param string $class Tax class ( '' standard ).
	 * @return float
	 */
	public function class_rate( $class ) {
		$class = class_exists( 'wp_easycart_tax_classes' ) ? wp_easycart_tax_classes::clean( $class ) : '';
		if ( '' === $class || $this->vat_business ) {
			return (float) $this->vat_rate;
		}
		$rate = wp_easycart_tax_classes::rate( $class, $this->shipping_country );
		return ( null === $rate ) ? (float) $this->vat_rate : (float) $rate;
	}

	/**
	 * 6.0.5: the rate a class's prices include when prices include VAT ( the class's rate in the store's country, else the standard
	 * default ), for moving a price to the destination's rate.
	 *
	 * @param string $class Tax class.
	 * @return float
	 */
	public function class_default_rate( $class ) {
		$class = class_exists( 'wp_easycart_tax_classes' ) ? wp_easycart_tax_classes::clean( $class ) : '';
		if ( '' === $class ) {
			return (float) $this->vat_rate_default;
		}
		$home = class_exists( 'wp_easycart_carriers' ) ? (string) wp_easycart_carriers::store_country() : '';
		$rate = wp_easycart_tax_classes::rate( $class, $home );
		return ( null === $rate ) ? (float) $this->vat_rate_default : (float) $rate;
	}

	/**
	 * 6.0.5: the VAT lines' weight by rate, or null when no line has a tax class ( the single rate then applies, as before ).
	 *
	 * @return array|null rate ( as a string ) => line total.
	 */
	private function vat_buckets() {
		if ( ! class_exists( 'wp_easycart_tax_classes' ) ) {
			return null;
		}
		$weights = array();
		$classed = false;
		foreach ( $this->vat_lines() as $line ) {
			if ( ! is_object( $line ) || empty( $line->vat_enabled ) ) {
				continue;
			}
			$class = isset( $line->tax_class ) ? wp_easycart_tax_classes::clean( $line->tax_class ) : '';
			if ( '' !== $class ) {
				$classed = true;
			}
			$rate   = (string) $this->class_rate( $class );
			$amount = isset( $line->total_price ) ? (float) $line->total_price : ( isset( $line->item_total ) ? (float) $line->item_total : 0.0 );
			$weights[ $rate ] = ( isset( $weights[ $rate ] ) ? $weights[ $rate ] : 0.0 ) + $amount;
		}
		if ( ! $classed || empty( $weights ) || count( $weights ) < 1 ) {
			return null;
		}
		if ( 1 === count( $weights ) && (float) key( $weights ) === (float) $this->vat_rate ) {
			return null; /* every class charges the standard rate here */
		}
		return $weights;
	}

	public function is_vat_enabled() {
		$is_vat_enabled = false;
		if ( $this->vat_enabled ) {
			$is_vat_enabled = true;
		}
		return apply_filters( 'wp_easycart_is_vat_enabled', $is_vat_enabled );
	}

}

/* 6.0.6: flex fee rules follow a renamed customer role ( ec_tax::fee_role_renamed() ). */
if ( function_exists( 'add_action' ) ) {
	add_action( 'wpeasycart_user_role_renamed', array( 'ec_tax', 'fee_role_renamed' ), 10, 3 );
}
