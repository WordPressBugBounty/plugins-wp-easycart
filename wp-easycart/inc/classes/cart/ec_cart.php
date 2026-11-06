<?php

class ec_cart{

	protected $mysqli;

	private $session_id;

	public $cart = array( );
	public $user;
	public $subtotal;
	public $taxable_subtotal;
	public $discountable_subtotal;
	public $discount_subtotal;
	public $shipping_subtotal;
	public $vat_subtotal;

	public $weight;
	public $length;
	public $width;
	public $height;
	public $total_items;
	public $shippable_total_items;
	public $excluded_shippable_total_items;
	public $partner_shippable_items = 0; // 6.0.2: units a fulfillment partner ships ( still in shippable_total_items ).
	public $store_shippable_items = 0; // 6.0.2: units the store ships ( what its rates are worked out on ).

	/** 6.0.2: lines a fulfillment partner ships, index => provider ( wp_easycart_shipping_groups::claimed() ). */
	private $claimed_lines = array();

	public $cart_promo_discount;
	public $cart_total_promotion;

	function __construct( $session_id ){
		$this->mysqli = new ec_db( );
		$this->session_id = $session_id;

		if ( ! wp_easycart_offers_active() ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "DELETE FROM ec_tempcart WHERE session_id = %s AND ( free_gift_offer_id > 0 OR bundle_group_key != '' )", $session_id ) );
		}

		$this->cart = $this->mysqli->get_temp_cart( $session_id );
		/* 6.0.4: a line's most counts the same product on the cart's other lines ( the steppers stop where the store would ). */
		if ( class_exists( 'wp_easycart_cart_quantity' ) ) {
			wp_easycart_cart_quantity::share_stock( $this->cart );
		}
		$this->user =& $GLOBALS['ec_user'];
		$this->make_vat_adjustments( );
		$this->update_cart_values();
	}
	
	// Function to adjust VAT prices in the cart 
	// Used when vat is included and a customer should be applied to a different vat rate.
	private function make_vat_adjustments( ){
		$shipping_state = '';
        $shipping_country = '';
        if( isset( $GLOBALS['ec_cart_data']->shipping_state ) && $GLOBALS['ec_cart_data']->shipping_state != '' ){
            $shipping_state = $GLOBALS['ec_cart_data']->shipping_state;
        }else if( isset( $GLOBALS['ec_user']->shipping->state ) && $GLOBALS['ec_user']->shipping->state != '' ){
            $shipping_state = $GLOBALS['ec_user']->shipping->state;
        }
        if( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) && $GLOBALS['ec_cart_data']->cart_data->shipping_country != '' ){
            $shipping_country = $GLOBALS['ec_cart_data']->cart_data->shipping_country;
        }else if( isset( $GLOBALS['ec_user']->shipping->country ) && $GLOBALS['ec_user']->shipping->country != '' ){
            $shipping_country = $GLOBALS['ec_user']->shipping->country;
        }
        $tax = new ec_tax( 0, 0, 0, $shipping_state, $shipping_country );

        for($i=0; $i<count( $this->cart ); $i++){

            if( $this->cart[$i]->vat_enabled ){

                /* 6.0.5: each line by its own tax class's rates ( wp_easycart_tax_classes ). */
                $line_class = isset( $this->cart[$i]->tax_class ) ? $this->cart[$i]->tax_class : '';
                $line_default = method_exists( $tax, 'class_default_rate' ) ? $tax->class_default_rate( $line_class ) : $tax->vat_rate_default;
                $line_rate = method_exists( $tax, 'class_rate' ) ? $tax->class_rate( $line_class ) : $tax->vat_rate;

                if( $tax->vat_included && $line_default != $line_rate ){

                    $default_vat = $line_default / 100;
                    $new_vat = $line_rate / 100;
                    
                    $old_unit_price = $this->cart[$i]->unit_price;
                    $product_actual_price = number_format( $old_unit_price / ( $default_vat + 1 ), 2, '.', '' );
                    $unit_price = $product_actual_price * ( 1 + $new_vat );

                    $total_original_price = $this->cart[$i]->total_price;
                    $total_actual_price = number_format( $total_original_price / ( $default_vat + 1 ), 2, '.', '' );
                    $total_price = $total_actual_price * ( 1 + $new_vat );

                    $converted_original_price = $this->cart[$i]->total_price;
                    $converted_actual_price = number_format( $converted_original_price / ( $default_vat + 1 ), 2, '.', '' );
                    $converted_total_price = $converted_actual_price * ( 1 + $new_vat );

                    $this->cart[$i]->unit_price = $unit_price;
                    $this->cart[$i]->total_price = $total_price;
                    $this->cart[$i]->converted_total_price = $converted_total_price;

                }

            }

        }
	}
	
	//set the subtotal
	private function update_cart_values(){
		
		$this->update_cart_totals( );
		
		if( isset( $GLOBALS['ec_cart_data']->cart_data->coupon_code ) && $GLOBALS['ec_cart_data']->cart_data->coupon_code != "" )
			$coupon_code = $GLOBALS['ec_cart_data']->cart_data->coupon_code;
		else
			$coupon_code = 0;
		
		if( isset( $GLOBALS['ec_cart_data']->cart_data->giftcard ) && $GLOBALS['ec_cart_data']->cart_data->giftcard != "" )
			$gift_card = $GLOBALS['ec_cart_data']->cart_data->giftcard;
		else
			$gift_card = 0;
		
		$promotion = new ec_promotion( );
		$this->cart_promo_discount = $promotion->apply_promotions_to_cart( $this->cart, $this->discountable_subtotal, $this->cart_total_promotion );
		
		//If a promotion happened, need to recalculate subtotal!
		$this->update_cart_totals( );
	}

	public function apply_coupons_to_cart( $discount ) {
		for ( $i = 0; $i < count( $this->cart ); $i++ ) {
			$this->cart[ $i ]->apply_coupon_to_cartitem( $discount );
		}
	}

	public function update_cart_totals() {
		$this->subtotal = 0;
		$this->shipping_subtotal = 0;
		$this->taxable_subtotal = 0;
		$this->discountable_subtotal = 0;
		$this->vat_subtotal = 0;
		$this->weight = 0;
		$this->total_items = 0;
		$this->shippable_total_items = 0;
		$this->excluded_shippable_total_items = 0;
		$this->partner_shippable_items = 0;
		$this->store_shippable_items = 0;
		/* 6.0.2: a fulfillment partner's lines leave the store's shipping subtotal, weight and parcel, and still count as
		 * shippable, so checkout asks for the address they ship to. */
		$this->claimed_lines = ( class_exists( 'wp_easycart_shipping_groups' ) ) ? wp_easycart_shipping_groups::claimed( $this->cart ) : array();

		for ( $i = 0; $i < count( $this->cart ); $i++ ) {
			$is_claimed = isset( $this->claimed_lines[ $i ] );
			$this->subtotal = $this->subtotal + $this->cart[$i]->total_price;

			/* 6.0.4: only a product that ships counts here ( it ships free, so checkout still asks where to ). One with Enable Shipping
			 * off brought up the shipping section with $0 rates when Exclude from Shipping Calculation was also ticked. */
			if ( $this->cart[$i]->is_shippable && $this->cart[$i]->exclude_shippable_calculation ) {
				$this->excluded_shippable_total_items = $this->excluded_shippable_total_items + $this->cart[$i]->quantity;
			}
			if ( $this->cart[$i]->is_taxable ) {
				$this->taxable_subtotal = $this->taxable_subtotal + $this->cart[$i]->total_price;
			}
			if ( $this->cart[$i]->is_shippable && !$this->cart[$i]->exclude_shippable_calculation && ! $is_claimed ) {
				$this->shipping_subtotal = $this->shipping_subtotal + $this->cart[$i]->total_price;
			}
			if ( $this->cart[$i]->vat_enabled ) {
				$this->vat_subtotal = $this->vat_subtotal + $this->cart[$i]->total_price;
			}
			if ( $this->cart[$i]->is_shippable && !$this->cart[$i]->exclude_shippable_calculation && ! $is_claimed ) {
				$this->weight = $this->weight + $this->cart[$i]->get_weight();
			}
			$this->total_items = $this->total_items + $this->cart[$i]->quantity;

			if ( $this->cart[$i]->is_shippable && ( !$this->cart[$i]->exclude_shippable_calculation || $is_claimed ) ) {
				$this->shippable_total_items = $this->shippable_total_items + $this->cart[$i]->quantity;
			}
			if ( $is_claimed ) {
				$this->partner_shippable_items = $this->partner_shippable_items + $this->cart[$i]->quantity;
			} else if ( $this->cart[$i]->is_shippable && !$this->cart[$i]->exclude_shippable_calculation ) {
				$this->store_shippable_items = $this->store_shippable_items + $this->cart[$i]->quantity;
			}
			$this->discountable_subtotal = $this->discountable_subtotal + $this->cart[$i]->total_price;
		}

		$this->taxable_subtotal = $this->taxable_subtotal - $this->cart_promo_discount;
		
		if ( $this->taxable_subtotal < 0 ) {
			$this->taxable_subtotal = 0;
		}
		$this->calculate_parcel();
	}

	// Check for a backordered item
	public function has_backordered_item( ){
		
		$products = array( );
		for( $i=0; $i<count( $this->cart ); $i++ ){
			
			if( $this->cart[$i]->use_optionitem_quantity_tracking ){
				if( $this->cart[$i]->optionitem_stock_quantity < $this->cart[$i]->quantity && $this->cart[$i]->allow_backorders )
					return true;
			
			}else if( $this->cart[$i]->show_stock_quantity ){
				if( isset( $products[$this->cart[$i]->product_id] ) ){
					$products[$this->cart[$i]->product_id] += $this->cart[$i]->quantity;
				}else{
					$products[$this->cart[$i]->product_id] = $this->cart[$i]->quantity;
				}
				if( $this->cart[$i]->stock_quantity < $products[$this->cart[$i]->product_id] && $this->cart[$i]->allow_backorders )
					return true;
			}
			
		}
		
		return false;
	}

	public function has_preorder_items() {
		for( $i = 0; $i < count( $this->cart ); $i++ ) {
			if ( $this->cart[$i]->is_preorder_type ) {
				return true;
			}
		}
		return false;
	}

	public function has_restaurant_items() {
		for( $i = 0; $i < count( $this->cart ); $i++ ) {
			if ( $this->cart[$i]->is_restaurant_type ) {
				return true;
			}
		}
		return false;
	}
	
	/**
	 * The preorder pickup rules a store's copy of an older payment template reads in the browser ( WP EasyCart 6.0.7's own templates
	 * print wp_easycart_pickup::print_preorder_fields() ). 6.0.7: every weekday in order, Sunday first, then the holidays: those pages
	 * read a weekday's rule by its position ( Object.keys( rules )[ date.getDay() ] ), so a store whose weekly rows were in another
	 * order, or that took a day off preorders, offered the wrong days. A day without a rule is closed; a holiday reads its own Closed
	 * switch ( it read the last weekday's ); open and close are whole hours ( those pages match them against the hour list, so a day
	 * opening at 08:30 offered no hour ), and a day with no whole hour is closed.
	 *
	 * @return array
	 */
	public function get_preorder_schedule() {
		$rule = function ( $row, $from ) {
			$minutes = function ( $value ) use ( $from ) {
				$parts = array_pad( array_map( 'abs', array_map( 'intval', explode( ':', (string) $value ) ) ), 4, 0 );
				return ( strtotime( '+' . $parts[0] . ' month +' . $parts[1] . ' day +' . $parts[2] . ' hour +' . $parts[3] . ' minute', $from ) - $from ) / 60;
			};
			$hours = wp_easycart_pickup::hours( $row );
			return array(
				'min'       => $minutes( $row->preorder_start ),
				'max'       => $minutes( $row->preorder_end ),
				'open'      => $hours ? $hours[0] : '00:00',
				'close'     => $hours ? sprintf( '%02d:00', (int) substr( $hours[ count( $hours ) - 1 ], 0, 2 ) + 1 ) : '00:00',
				'is_closed' => ( ! empty( $row->preorder_closed ) || ! $hours ) ? '1' : '0',
			);
		};
		$week = array();
		foreach ( wp_easycart_pickup::rows( false ) as $schedule_day ) {
			$week[ strtoupper( (string) $schedule_day->day_of_week ) ] = $schedule_day;
		}
		$rules = array();
		foreach ( wp_easycart_pickup::DAYS as $i => $code ) {
			if ( isset( $week[ $code ] ) ) {
				$rules[ wp_easycart_pickup::NAMES[ $i ] ] = $rule( $week[ $code ], strtotime( 'next ' . $code ) );
			} else {
				$rules[ wp_easycart_pickup::NAMES[ $i ] ] = array( 'min' => 0, 'max' => 0, 'open' => '00:00', 'close' => '00:00', 'is_closed' => '1' );
			}
		}
		$rules['holidays'] = array();
		foreach ( wp_easycart_pickup::rows( true ) as $holiday ) {
			$rules['holidays'][ $holiday->holiday_date ] = $rule( $holiday, strtotime( $holiday->holiday_date ) );
		}
		return $rules;
	}

	public function get_restaurant_hours() {
		global $wpdb;
		$timezone_string = get_option( 'timezone_string' );
		if ( $timezone_string ) {
			date_default_timezone_set( $timezone_string );
		} else {
			$gmt_offset = get_option('gmt_offset');
			if ( $gmt_offset !== false ) {
				@date_default_timezone_set( 'Etc/GMT' . ( $gmt_offset < 0 ? '+' : '-' ) . abs( $gmt_offset ) );
			}
		}
		/* 6.0.7: now in the store's time zone ( wp_timezone() ). A store set to a UTC offset ( "UTC-6" ) added the offset to time() and
		   printed it in that offset's zone too, so its restaurant read the clock twice the offset away. */
		$now = wp_easycart_pickup::now();
		$start_hour = $start_minute = $end_hour = $end_minute = 0;
		$closed = true; /* 6.0.7: a day marked Closed on the Restaurant card ( or with no restaurant hours ) takes no order, whatever hours it keeps */
		$holiday = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE apply_to_restaurant = 1 && is_holiday = 1 AND holiday_date = %s', $now->format( 'Y-m-d' ) ) );
		if ( $holiday ) {
			$closed = ! empty( $holiday->restaurant_closed );
			$start_time = explode( ':', $holiday->restaurant_start );
			if ( is_array( $start_time ) && count( $start_time ) == 2 ) {
				$start_hour = $start_time[0];
				$start_minute = $start_time[1];
			}
			$end_time = explode( ':', $holiday->restaurant_end );
			if ( is_array( $end_time ) && count( $end_time ) == 2 ) {
				$end_hour = $end_time[0];
				$end_minute = $end_time[1];
			}
		} else {
			$day_of_weeks = array(
				'sunday' => 'SUN',
				'monday' => 'MON',
				'tuesday' => 'TUE',
				'wednesday' => 'WED',
				'thursday' => 'THU',
				'friday' => 'FRI',
				'saturday' => 'SAT',
			);
			$day = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE apply_to_restaurant = 1 && is_holiday = 0 AND day_of_week = %s', $day_of_weeks[ strtolower( $now->format( 'l' ) ) ] ) );
			if ( $day ) {
				$closed = ! empty( $day->restaurant_closed );
				$start_time = explode( ':', $day->restaurant_start );
				if ( is_array( $start_time ) && count( $start_time ) == 2 ) {
					$start_hour = $start_time[0];
					$start_minute = $start_time[1];
				}
				$end_time = explode( ':', $day->restaurant_end );
				if ( is_array( $end_time ) && count( $end_time ) == 2 ) {
					$end_hour = $end_time[0];
					$end_minute = $end_time[1];
				}
			}
		}
		$now_hour = (int) $now->format( 'G' );
		$now_minute = (int) $now->format( 'i' );
		if ( $closed ) {
			$start_hour   = 0;
			$start_minute = 0;
			$end_hour     = 0;
			$end_minute   = 0;
		}
		return (object) array(
			'start_hour' => (int) $start_hour,
			'start_minute' => (int) $start_minute,
			'end_hour' => (int) $end_hour,
			'end_minute' => (int) $end_minute,
			'now_hour' => (int) $now_hour,
			'now_minute' => (int) $now_minute,
			'closed' => (bool) $closed,
		);
	}

	public function is_restaurant_open() {
		$today_hours = $this->get_restaurant_hours();
		if ( ! empty( $today_hours->closed ) ) {
			return false;
		}
		if ( $today_hours->start_hour > $today_hours->now_hour ) {
			return false;
		}
		if ( $today_hours->end_hour < $today_hours->now_hour ) {
			return false;
		}
		if ( $today_hours->start_hour == $today_hours->now_hour && $today_hours->start_minute > $today_hours->now_minute ) {
			return false;
		}
		if ( $today_hours->end_hour == $today_hours->now_hour && $today_hours->end_minute < $today_hours->now_minute ) {
			return false;
		}
		return true;
	}
	
	// Process Adding Item to cart
	public function process_add_to_cart($sessionid, $productid, $quantity, $option1, $option2, $option3, $option4, $option5, $message, $to_name, $from_name ){
		if( $this->is_duplicate($productid, $option1, $option2, $option3, $option4, $option5) )
			return $this->update_cart_item($sessionid, $productid, $quantity, $option1, $option2, $option3, $option4, $option5);
		else
			return $this->add_to_cart_item($sessionid, $productid, $quantity, $option1, $option2, $option3, $option4, $option5, $message, $to_name, $from_name );
	}
	
	// Check if product is already in the cart
	private function is_duplicate($productid, $option1, $option2, $option3, $option4, $option5){
		for($i=0; $i<count($this->cart); $i++){
			if(	$this->cart[$i]->Product->ProductID == $productid &&
				$this->cart[$i]->Options->OptionItem1->OptionItemID == $option1 &&
				$this->cart[$i]->Options->OptionItem2->OptionItemID == $option2 &&
				$this->cart[$i]->Options->OptionItem3->OptionItemID == $option3 &&
				$this->cart[$i]->Options->OptionItem4->OptionItemID == $option4 &&
				$this->cart[$i]->Options->OptionItem5->OptionItemID == $option5){
					return true;
					
			}
		}
		
		return false;	
	}
	
	// Add an item to the cart
	private function add_to_cart_item($sessionid, $productid, $quantity, $option1, $option2, $option3, $option4, $option5, $message, $to_name, $from_name ){
		// Get the Product Information
		$Product = $this->mysqli->get_cart_product( $productid );
		if( $Product['is_gift_card'] )				$this->add_gift_card( $Product, $message, $to_name, $from_name );
		else if( $Product['is_download'] )			$this->add_download( $Product );
		else if( $Product['is_donation'] )			$this->add_donation( $Product );
		else										$this->add_product( $Product );
		
		
		//If successfully added item to cart, return true
		return true;
	}
	
	private function add_gift_card( &$Product, $message, $to_name, $from_name ){
		return $this->mysqli->add_gift_card_to_cart( $Product, $message, $to_name, $from_name );
	}
	
	private function add_download( &$Product ){
		return $this->mysqli->add_download_to_cart( $Product );
	}
	
	private function add_donation( &$Product ){
		return $this->mysqli->add_donation_to_cart( $Product );
	}
	
	private function add_product( &$Product ){
		return $this->mysqli->add_product_to_cart( $Product );
	}
	
	// Update a cart item
	private function update_cart_item($sessionid, $productid, $quantity, $option1, $option2, $option3, $option4, $option5){
		
		//If successfully updated the cart item, return true
		return true;
	}
	
	public function get_total_items( ){
		return $this->total_items;
	}
	
	public function display_cart_items( $vat_enabled, $vat_country_match ){
		for($i=0; $i<count( $this->cart ); $i++){
			$cart_item = $this->cart[$i];
			if( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_page.php' ) )	
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_item.php' );	
			else
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_item.php' );	
		}
	}
	
	public function get_subtotal( $vat_enabled, $vat_country_match ){
		if( $vat_enabled && !$vat_country_match)
			return $this->subtotal - $this->vat_subtotal;
		else
			return $this->subtotal;
	}
	
	public function get_handling_total( ){
		$handling_total = 0;
		$handling_added_ids = array( );
		for( $i=0; $i<count( $this->cart ); $i++ ){
			if ( isset( $this->claimed_lines[ $i ] ) ) {
				continue; // 6.0.2: no store handling on a line a fulfillment partner ships.
			}
			if( !in_array( $this->cart[$i]->product_id, $handling_added_ids ) ){
				$handling_total = $handling_total + $this->cart[$i]->handling_price;
				$handling_added_ids[] = $this->cart[$i]->product_id;
			}
			$handling_total = $handling_total + ( $this->cart[$i]->handling_price_each * ( ( isset( $this->cart[$i]->quantity ) ) ? $this->cart[$i]->quantity : $this->shippable_total_items ) );
		}
		return $handling_total;
	}
	
	public function get_discount_total( ){
		return number_format( $this->discount_subtotal, 2 );
	}
	
	public function get_grand_total( ){
		return number_format( $this->grand_total, 2 );
	}
	
	/**
	 * The parcel this cart would ship in: items laid flat and stacked, longest side first.
	 *
	 * The heuristic is Fraktjakt's and is unchanged — stack each item on the smallest face, keep the
	 * largest footprint seen. Four things around it were wrong before 6.0.1:
	 *
	 *  - quantity was ignored, so ten of something measured the same as one;
	 *  - round( …, 0 ) turned any dimension under half a unit into 0, so a 0.110 inch item reported no
	 *    height at all;
	 *  - the longest side was assigned to width and the shortest to length, the reverse of the comment
	 *    in the loop and of what carriers expect — length is the side girth is measured against;
	 *  - downloads, gift cards and products excluded from shipping were measured along with the rest.
	 *
	 * The result is rounded up rather than to nearest, so a real parcel can never be reported as flat.
	 * USPS does its own packing in PRO; these dimensions are what the other carriers quote against.
	 */
	private function calculate_parcel( ){

		// Create an empty package
		$package_dimensions = array( 0, 0, 0 );

		// Step through each product
		foreach( $this->cart as $cart_index => $cart_item ){

			if ( isset( $cart_item->is_shippable ) && ! $cart_item->is_shippable ) {
				continue;
			}
			if ( isset( $this->claimed_lines[ $cart_index ] ) ) {
				continue; // 6.0.2: a fulfillment partner ships it in its own parcel.
			}
			if ( ! empty( $cart_item->exclude_shippable_calculation ) ) {
				continue;
			}

			$quantity = ( isset( $cart_item->quantity ) ) ? max( 1, (int) $cart_item->quantity ) : 1;

			// Create an array of product dimensions
			$product_dimensions = array( (float) $cart_item->width, (float) $cart_item->height, (float) $cart_item->length );

			// Twist and turn the item, longest side first ([0]=length, [1]=width, [2]=height)
			rsort( $product_dimensions, SORT_NUMERIC); // Sort $product_dimensions by highest to lowest

			// Package height + item height, once for every unit of it in the cart
			$package_dimensions[2] += $product_dimensions[2] * $quantity;

			// If this is the widest item so far, set item width as package width
			if($product_dimensions[1] > $package_dimensions[1])

				$package_dimensions[1] = $product_dimensions[1];

			// If this is the longest item so far, set item length as package length
			if($product_dimensions[0] > $package_dimensions[0])
				$package_dimensions[0] = $product_dimensions[0];

			// Twist and turn the package, longest side first ([0]=length, [1]=width, [2]=height)
			rsort( $package_dimensions, SORT_NUMERIC );

		}

		$this->length = ( $package_dimensions[0] > 0 ) ? ceil( $package_dimensions[0] ) : 0;
		$this->width  = ( $package_dimensions[1] > 0 ) ? ceil( $package_dimensions[1] ) : 0;
		$this->height = ( $package_dimensions[2] > 0 ) ? ceil( $package_dimensions[2] ) : 0;

		return $package_dimensions;
	}

}


?>