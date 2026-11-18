<?php

class ec_shipping {
	/**
	 * 6.0.2: every rate reaches the Offers shipping filters by its own id ( a method or live row's shippingrate_id ), and
	 * the charged price of a live or method rate asks wp_easycart_trigger_rate with that id. WP EasyCart PRO reads it to
	 * know it need not discount a live rate itself.
	 *
	 * @since 6.0.2
	 */
	const OFFER_RATE_IDS = 1;

	protected $mysqli;
	public $shipper;
	public $has_live_rates;
	public $change_shipping_js_func = 'ec_cart_shipping_method_change';

	private $fraktjakt;

	private $display_type;

	private $price_based = array();
	private $weight_based = array();
	private $method_based = array();
	private $quantity_based = array();
	private $percentage_based = array();
	private $live_based = array();
	private $fraktjakt_shipping_options;

	private $handling;

	public $subtotal;
	private $weight;
	private $width;
	private $height;
	private $length;
	private $quantity;
	private $express_price;
	private $ship_express;
	private $destination_zip;
	private $destination_state;
	private $destination_country;

	private $cart;

	public $shipping_method;

	public $shipping_promotion_text;

	private $freeshipping;

	/**
	 * 6.0.8 ( #841 ): the store charges live rates, the cart ships, and no carrier priced any service for this address the last time
	 * the price was worked out. Checkout used to charge 0 then ( a US address with no ZIP got $0.00 shipping ).
	 *
	 * @var bool
	 */
	private $live_rate_missing = false;

	/**
	 * 6.0.2: lines a fulfillment partner ships ( wp_easycart_shipping_groups::for_shipping() ); null for every other cart.
	 *
	 * @var array|null
	 */
	private $shipping_groups = null;

	function __construct( $subtotal, $weight, $quantity = 1, $display_type = 'RADIO', $freeshipping = false, $length = 1, $width = 1, $height = 1, $cart = array() ) {
		$this->mysqli = new ec_db();
		$this->shipping_method = apply_filters( 'wp_easycart_shipping_method', $GLOBALS['ec_setting']->get_shipping_method() );

		$this->cart = $cart;

		$email_user = '';

		if ( $this->shipping_method == 'live' ) {
			if ( class_exists( 'ec_shipper' ) ) {
				$this->shipper = new ec_shipper();
			} else {
				$this->shipping_method = 'price';
			}
		}

		$this->freeshipping = $freeshipping;

		if ( get_option( 'ec_option_use_shipping' ) ) {
			$setting_row = $GLOBALS['ec_setting']->setting_row;
			$this->handling = $setting_row->shipping_handling_rate;
			$shipping_rows = $this->mysqli->get_shipping_data();

			if ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_zip ) && $GLOBALS['ec_cart_data']->cart_data->shipping_zip != '' ) {
				$this->destination_zip = $GLOBALS['ec_cart_data']->cart_data->shipping_zip;

			} else if ( isset( $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip ) && $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip != '' ) {
				$this->destination_zip = $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip;

			} else if ( $GLOBALS['ec_user'] && $GLOBALS['ec_user']->shipping && $GLOBALS['ec_user']->shipping->zip ) {
				$this->destination_zip = $GLOBALS['ec_user']->shipping->zip;
			}

			if ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_state ) && $GLOBALS['ec_cart_data']->cart_data->shipping_state != '' ) {
				$this->destination_state = $GLOBALS['ec_cart_data']->cart_data->shipping_state;

			} else if ( isset( $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_state ) && $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_state != '' ) {
				$this->destination_state = $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_state;

			} else if ( $GLOBALS['ec_user'] && $GLOBALS['ec_user']->shipping && $GLOBALS['ec_user']->shipping->state ) {
				$this->destination_state = $GLOBALS['ec_user']->shipping->state;
			}

			if ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_country ) && $GLOBALS['ec_cart_data']->cart_data->shipping_country != '' ) {
				$this->destination_country = $GLOBALS['ec_cart_data']->cart_data->shipping_country;

			} else if ( isset( $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_country ) && $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_country != '' ) {
				$this->destination_country = $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_country;

			} else if ( $GLOBALS['ec_user'] && $GLOBALS['ec_user']->shipping && $GLOBALS['ec_user']->shipping->country ) {
				$this->destination_country = $GLOBALS['ec_user']->shipping->country;
			}

			/* 6.0.2: lines a fulfillment partner ships are priced by the partner ( wp_easycart_shipping_groups ). When the store
			 * ships nothing, the partner's services are the choices whatever the shipping mode, with no store handling. */
			if ( class_exists( 'wp_easycart_shipping_groups' ) ) {
				$this->shipping_groups = wp_easycart_shipping_groups::for_shipping( $this->cart, $this->destination_country, $this->destination_state, $this->destination_zip );
				if ( null !== $this->shipping_groups && $this->shipping_groups['all_partner'] ) {
					$this->shipping_method = 'group';
					$this->handling = 0;
				}
			}

			if ( $this->shipping_method == 'fraktjakt' ) {
				$this->fraktjakt = new ec_fraktjakt();
				$this->fraktjakt_shipping_options = $this->fraktjakt->get_shipping_options();
			}

			$zone_obj = $this->mysqli->get_zone_ids( $this->destination_country, $this->destination_state );
			$zones = array();
			foreach ( $zone_obj as $zone ) {
				$zones[] = $zone->zone_id;
			}

			/* 6.0.7 ( D5 ): with the zone rule only, an address in a zone with rates of a table gets only that zone's rows of it. */
			$zoned_kinds = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::zoned_kinds( $shipping_rows, $zones ) : array();

			foreach ( $shipping_rows as $shipping_row ) {
				if ( $zoned_kinds && (int) $shipping_row->zone_id <= 0 && isset( $zoned_kinds[ wp_easycart_shipping_test::kind_of( $shipping_row ) ] ) ) {
					continue;
				}

				if ( $shipping_row->is_price_based && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->price_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
					}
				} else if ( $shipping_row->is_price_based ) {
					array_push( $this->price_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
				} else if ( $shipping_row->is_weight_based && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->weight_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
					}
				} else if ( $shipping_row->is_weight_based ) {
					array_push( $this->weight_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
				} else if ( $shipping_row->is_method_based && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->method_based, array( $shipping_row->shipping_rate, wp_easycart_language()->convert_text( $shipping_row->shipping_label ), $shipping_row->shippingrate_id, $shipping_row->free_shipping_at, $shipping_row->shipping_order ) );
					}
				} else if ( $shipping_row->is_method_based ) {
					array_push( $this->method_based, array( $shipping_row->shipping_rate, wp_easycart_language()->convert_text( $shipping_row->shipping_label ), $shipping_row->shippingrate_id, $shipping_row->free_shipping_at, $shipping_row->shipping_order ) );
				} else if ( $shipping_row->is_quantity_based && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->quantity_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
					}
				} else if ( $shipping_row->is_quantity_based ) {
					array_push( $this->quantity_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
				} else if ( $shipping_row->is_percentage_based && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->percentage_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
					}
				} else if ( $shipping_row->is_percentage_based ) {
					array_push( $this->percentage_based, array( $shipping_row->trigger_rate, $shipping_row->shipping_rate ) );
				} else if ( $this->is_live_based( $shipping_row ) && $shipping_row->zone_id > 0 ) {
					if ( in_array( $shipping_row->zone_id, $zones ) ) {
						array_push( $this->live_based, array( $shipping_row->shipping_code, wp_easycart_language()->convert_text( $shipping_row->shipping_label ), $shipping_row->shippingrate_id, $this->get_live_type( $shipping_row ), $shipping_row->shipping_override_rate, $shipping_row->free_shipping_at ) );
					}
				} else if ( $this->is_live_based( $shipping_row ) ) {
					array_push( $this->live_based, array( $shipping_row->shipping_code, wp_easycart_language()->convert_text( $shipping_row->shipping_label ), $shipping_row->shippingrate_id, $this->get_live_type( $shipping_row ), $shipping_row->shipping_override_rate, $shipping_row->free_shipping_at ) );
				}
			}

			$this->live_based = apply_filters( 'wpeasycart_live_based_codes', $this->live_based );
			usort( $this->method_based, function( $a, $b ) {
				$order_a = (int) ( isset( $a[4] ) ? $a[4] : 0 );
				$order_b = (int) ( isset( $b[4] ) ? $b[4] : 0 );
				if ( $order_a == $order_b ) {
					return (int) $a[2] - (int) $b[2]; // Deterministic tie-break by shippingrate_id, matches admin list order.
				}
				return $order_a - $order_b;
			} );
			$this->method_based = apply_filters( 'wpeasycart_method_based_shipping', $this->method_based );
			
			/* Offers v2 core patch: publish the cart-wide fee components so the
			 * offer system can decompose a displayed rate (base + handling +
			 * per-product fees) when a shipping offer waives only part of it.
			 * Both values are per-cart constants across every rate option. */
			$GLOBALS['wpeasycart_shipping_fee_components'] = array(
				'base_handling' => (float) $this->handling,
				'product_fees' => (float) $this->add_cart_handling( 0 ),
			);

			$this->subtotal = $subtotal - $GLOBALS['wpeasycart_current_coupon_discount'];
			if ( null !== $this->shipping_groups ) {
				/* 6.0.2: only the store's part of the discount comes off the store's shipping subtotal. */
				$this->subtotal = wp_easycart_shipping_groups::store_subtotal( $this->shipping_groups, $subtotal, isset( $GLOBALS['wpeasycart_current_coupon_discount'] ) ? $GLOBALS['wpeasycart_current_coupon_discount'] : 0 );
			}
			$this->weight = $weight;
			$this->width = $width;
			$this->height = $height;
			$this->length = $length;
			$this->quantity = $quantity;
			$this->express_price = (float) number_format( $GLOBALS['ec_setting']->get_setting( 'shipping_expedite_rate' ), 2, '.', '' );
			if ( isset( $GLOBALS['ec_cart_data']->cart_data->expedited_shipping ) && $GLOBALS['ec_cart_data']->cart_data->expedited_shipping != '' ) {
				$this->ship_express = $GLOBALS['ec_cart_data']->cart_data->expedited_shipping;
			} else {
				$this->ship_express = false;
			}

			$this->display_type = $display_type;
		}
	}

	private function is_live_based( $shipping_row ) {
		$is_live_based = false;
		if ( $shipping_row->is_ups_based || $shipping_row->is_usps_based || $shipping_row->is_fedex_based || $shipping_row->is_auspost_based || $shipping_row->is_dhl_based || $shipping_row->is_canadapost_based ) {
			$is_live_based = true;
		}
		return apply_filters( 'wp_easycart_shipping_is_live_based', $is_live_based );
	}

	private function get_live_type( $shipping_row ) {
		$live_type = 'none';
		if ( $shipping_row->is_ups_based ) {
			$live_type = 'ups';
		} else if ( $shipping_row->is_usps_based ) {
			$live_type = 'usps';
		} else if ( $shipping_row->is_fedex_based ) {
			$live_type = 'fedex';
		} else if ( $shipping_row->is_auspost_based ) {
			$live_type = 'auspost';
		} else if ( $shipping_row->is_dhl_based ) {
			$live_type = 'dhl';
		} else if ( $shipping_row->is_canadapost_based ) {
			$live_type = 'canadapost';
		}
		return apply_filters( 'wp_easycart_shipping_live_type', $live_type );
	}

	public function get_shipping_options( $standard_text, $express_text, $coupon = false ) {
		ob_start();
		$this->print_shipping_options( $standard_text, $express_text, $coupon );
		return ob_get_clean();
	}

	public function print_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( $this->groups_only() ) {
			/* 6.0.2: every line the store would ship is made and shipped by a fulfillment partner: its services are the choices. */
			$this->has_live_rates = wp_easycart_shipping_groups::print_options( $this->shipping_groups, $this->change_shipping_js_func, $this->groups_store_free( '', $coupon ), ( 'SELECT' == $this->display_type ) ? 'SELECT' : 'RADIO' );
			wp_easycart_shipping_groups::print_note( $this->shipping_groups, $this->groups_amounts() );
			return;
		}
		$this->print_store_shipping_options( $standard_text, $express_text, $coupon );
		if ( null !== $this->shipping_groups ) {
			wp_easycart_shipping_groups::print_note( $this->shipping_groups, $this->groups_amounts() ); /* 6.0.2: partner items ship separately */
		}
	}

	private function print_store_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( apply_filters( 'wp_easycart_shipping_should_print_custom_options', false ) ) {
			do_action( 'wp_easycart_shipping_print_custom_shipping_options' );

		} else if ( $this->shipping_method == 'price' ) {
			$this->get_price_based_shipping_options( $standard_text, $express_text, $coupon );

		} else if ( $this->shipping_method == 'weight' ) {
			$this->get_weight_based_shipping_options( $standard_text, $express_text, $coupon );

		} else if ( $this->shipping_method == 'method' ) {
			$this->get_method_based_shipping_options( $standard_text, $express_text, $coupon );

		} else if ( $this->shipping_method == 'quantity' ) {
			$this->get_quantity_based_shipping_options( $standard_text, $express_text, $coupon );

		} else if ( $this->shipping_method == 'percentage' ) {
			$this->get_percentage_based_shipping_options( $standard_text, $express_text, $coupon );

		} else if ( $this->shipping_method == 'live' ) {
			$this->get_live_based_shipping_options( $standard_text, $express_text, $coupon );
			if ( ! $this->has_live_rates ) {
				echo '<div class="ec_cart_no_shipping_methods">' . wp_easycart_language()->get_text( 'cart_shipping_method', 'cart_shipping_no_rates_available' ) . '</div>';
			}
		} else if ( $this->shipping_method == 'fraktjakt' ) {
			$this->get_fraktjakt_based_shipping_options();
		}
	}

	private function get_price_based_rate() {
		for ( $i = 0; $i < count( $this->price_based ); $i++ ) {
			if ( $this->subtotal >= $this->price_based[ $i ][0] ) {
				return $this->price_based[ $i ][1];
			}
		}
		return 0;
	}

	private function get_weight_based_rate() {
		 for ( $i = 0; $i < count( $this->weight_based ); $i++ ) {
			if ( $this->weight >= $this->weight_based[ $i ][0] ) {
				return $this->weight_based[ $i ][1];
			}
		}
		return 0;
	}

	private function get_quantity_based_rate() {
		 for ( $i = 0; $i < count( $this->quantity_based ); $i++ ) {
			if ( $this->quantity >= $this->quantity_based[ $i ][0] ) {
				return $this->quantity_based[ $i ][1];
			}
		}
		return 0;
	}

	private function get_percentage_based_rate() {
		 for ( $i = 0; $i < count( $this->percentage_based ); $i++ ) {
			if ( $this->subtotal >= $this->percentage_based[ $i ][0] ) {
				return $this->subtotal * $this->percentage_based[ $i ][1] / 100;
			}
		}
		return 0;
	}

	public function get_shipping_rate_data( $standard_text, $express_text, $multiplier = 100, $coupon = false ) {
		if ( $this->groups_only() ) {
			return apply_filters( 'wp_easycart_shipping_get_rate_data', wp_easycart_shipping_groups::rate_rows( $this->shipping_groups, $multiplier, $this->groups_store_free( '', $coupon ) ) ); /* 6.0.2 */
		}
		$rates = array();
		$handling_total = $this->handling;
		$handling_total = $this->add_cart_handling( $handling_total );
		/* 6.0.2: the wallets' rates take an Offers shipping discount as the charged price does ( offer_rate(), then the fees a
		 * free-shipping offer waives ). */
		$offer_product_fees = $this->add_cart_handling( 0 );
		$promotion = new ec_promotion();
		if ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'quantity' || $this->shipping_method == 'percentage' ) {
			if ( $this->shipping_method == 'price' ) {
				$standard_price = $this->get_price_based_rate();
			} else if ( $this->shipping_method == 'weight' ) {
				$standard_price = $this->get_weight_based_rate();
			} else if ( $this->shipping_method == 'quantity' ) {
				$standard_price = $this->get_quantity_based_rate();
			} else if ( $this->shipping_method == 'percentage' ) {
				$standard_price = $this->get_percentage_based_rate();
			}
			$standard_price = $this->offer_rate( $standard_price, $this->shipping_method );

			if ( 'FREE' == strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free',
					);
				}
			}

			if ( $GLOBALS['ec_cart_data']->cart_data->expedited_shipping == 'shipexpress' ) {
				if ( $this->express_price > 0 ) {
					$express_base = $this->offer_fees_waived( $standard_price + $this->express_price + $handling_total, 'shipexpress', $offer_product_fees );
					$express_discount = $promotion->get_shipping_discounts( $this->subtotal, $express_base, $this->shipping_promotion_text );
					$express_price = $express_base - $express_discount;
					$express_price = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $express_price ) ) : floatval( $express_price );
					$express_rate = ( $multiplier == 100 ) ? (int) number_format( ( $express_price ) * $multiplier, 0, '', '' ) : number_format( $express_price, 2, '.', '' );
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ),
						'amount' => $express_rate,
						'id' => 'shipexpress',
					);
				}
			}

			if ( $promotion->has_free_shipping_promotion( $this->cart ) ) {
				$standard_rate = 0;
			} else {
				$standard_base = $this->offer_fees_waived( $standard_price + $handling_total, 'standard', $offer_product_fees );
				$standard_discount = $promotion->get_shipping_discounts( $this->subtotal, $standard_base, $this->shipping_promotion_text );
				$display_price = $standard_base - $standard_discount;
				$display_price = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $display_price ) ) : floatval( $display_price );
				$standard_rate = ( $multiplier == 100 ) ? (int) number_format( $display_price * $multiplier, 0, '', '' ) : number_format( $display_price, 2, '.', '' );
			}
			$rates[] = (object) array(
				'label' => $standard_text,
				'amount' => $standard_rate,
				'id' => 'standard',
			);

			if ( $GLOBALS['ec_cart_data']->cart_data->expedited_shipping != 'shipexpress' ) {
				if ( $this->express_price > 0 ) {
					$express_base = $this->offer_fees_waived( $standard_price + $this->express_price + $handling_total, 'shipexpress', $offer_product_fees );
					$express_discount = $promotion->get_shipping_discounts( $this->subtotal, $express_base, $this->shipping_promotion_text );
					$express_price = $express_base - $express_discount;
					$express_price = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $express_price ) ) : floatval( $express_price );
					$express_rate = ( $multiplier == 100 ) ? (int) number_format( $express_price * $multiplier, 0, '', '' ) : number_format( $express_price, 2, '.', '' );
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ),
						'amount' => $express_rate,
						'id' => 'shipexpress',
					);
				}
			}

			if ( 'FREE' != strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free',
					);
				}
			}
		} else if ( $this->shipping_method == 'method' ) {
			if ( 'FREE' == strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free',
					);
				}
			}

			for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->method_based[ $i ][2] ) {
					if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
						$rate = 0;
					} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
						$rate = $this->offer_fees_waived( $this->offer_rate( $this->method_based[ $i ][0] * $this->quantity, $this->method_based[ $i ][2] ) + $handling_total, $this->method_based[ $i ][2], $offer_product_fees );
					} else {
						$rate = $this->offer_fees_waived( $this->offer_rate( $this->method_based[ $i ][0], $this->method_based[ $i ][2] ) + $handling_total, $this->method_based[ $i ][2], $offer_product_fees );
					}
					$discount = $promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
					$rate = floatval( $rate ) - floatval( $discount );
					$rate = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $rate ) ) : floatval( $rate );
					$rate = ( $multiplier == 100 ) ? (int) number_format( floatval( $rate ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ), 2, '.', '' );
					$rates[] = (object) array(
						'label' => $this->method_based[ $i ][1],
						'amount' => $rate,
						'id' => $this->method_based[ $i ][2],
					);
				}
			}

			for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != $this->method_based[ $i ][2] ) {
					if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
						$rate = 0;
					} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
						$rate = $this->offer_fees_waived( $this->offer_rate( $this->method_based[ $i ][0] * $this->quantity, $this->method_based[ $i ][2] ) + $handling_total, $this->method_based[ $i ][2], $offer_product_fees );
					} else {
						$rate = $this->offer_fees_waived( $this->offer_rate( $this->method_based[ $i ][0], $this->method_based[ $i ][2] ) + $handling_total, $this->method_based[ $i ][2], $offer_product_fees );
					}
					$discount = $promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
					$rate = floatval( $rate ) - floatval( $discount );
					$rate = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $rate ) ) : floatval( $rate );
					$rate = ( $multiplier == 100 ) ? (int) number_format( floatval( $rate ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ), 2, '.', '' );
					$rates[] = (object) array(
						'label' => $this->method_based[ $i ][1],
						'amount' => $rate,
						'id' => $this->method_based[ $i ][2],
					);
				}
			}

			if ( 'FREE' != strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free',
					);
				}
			}

		} else if ( $this->shipping_method == 'live' ) {
			if ( 'FREE' == strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free',
					);
				}
			}

			$count            = 0;
			$wpec_live_before = count( $rates ); /* 6.0.8: the live rates added below ( for the backup rate ) */
			for ( $i = 0; $i < count( $this->live_based ); $i++ ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->live_based[ $i ][2] ) {
					$service_days = 0;
					if ( $this->live_based[ $i ][4] !== null && get_option( 'ec_option_live_override_always' ) ) {
						if ( $this->live_based[ $i ][4] == 0 ) {
							$rate = 'FREE';
						} else {
							$rate = $this->live_based[ $i ][4];
						}
					} else if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) {
						$rate = 'FREE';
					} else {
						$rate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
						$service_days = $this->shipper->get_service_days( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
					}

					if ( $rate != 'ERROR' ) {
						$id = $this->live_based[ $i ][2];
						$label = $this->live_based[ $i ][1];
						if ( $service_days > 0 && get_option( 'ec_option_show_delivery_days_live_shipping' ) ) {
							$label .= ' (' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_in' ) . ' ' . $service_days . '-' . ($service_days+1) . ' ' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_days' ) . ')';
						}

						if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
							if ( $this->live_based[ $i ][4] == 0 ) {
								$rate = 'FREE';
							} else {
								$rate = $this->live_based[ $i ][4];
							}
						}

						if ( 'FREE' == strtoupper( (string) $rate ) ) {
							$rate = 0;
						} else {
							$rate = $this->offer_fees_waived( floatval( $this->offer_rate( $rate, $id ) ) + floatval( $handling_total ), $id, $offer_product_fees );
						}

						$discount = $promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
						$rate = floatval( $rate ) - floatval( $discount );
						$rate = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $rate ) ) : floatval( $rate );
						$rate = ( $multiplier == 100 ) ? (int) number_format( floatval( $rate ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ), 2, '.', '' );
						$rates[] = (object) array(
							'label' => $label,
							'amount' => $rate,
							'id' => $id,
						);
					}
				}
			}

			 for ( $i = 0; $i < count( $this->live_based ); $i++ ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != $this->live_based[ $i ][2] ) {
					$service_days = 0;
					if ( $this->live_based[ $i ][4] !== null && get_option( 'ec_option_live_override_always' ) ) {
						if ( $this->live_based[ $i ][4] == 0 ) {
							$rate = 'FREE';
						} else {
							$rate = $this->live_based[ $i ][4];
						}
					} else if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) {
						$rate = 'FREE';

					} else {
						$rate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
						$service_days = $this->shipper->get_service_days( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
					}

					if ( $rate != 'ERROR' ) {
						if ( 'FREE' == strtoupper( (string) $rate ) ) {
							$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', 0 );
						} else {
							$rate = $this->offer_fees_waived( floatval( $this->offer_rate( $rate, $this->live_based[ $i ][2] ) ) + floatval( $handling_total ), $this->live_based[ $i ][2], $offer_product_fees );
						}
						$id = $this->live_based[ $i ][2];
						$label = $this->live_based[ $i ][1];
						if ( $service_days > 0 && get_option( 'ec_option_show_delivery_days_live_shipping' ) ) {
							$label .= ' (' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_in' ) . ' ' . $service_days . '-' . ($service_days+1) . ' ' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_days' ) . ')';
						}
						if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
							if ( $this->live_based[ $i ][4] == 0 ) {
								$rate = 'FREE';
							} else {
								$rate = $this->offer_rate( $this->live_based[ $i ][4], $id );
							}
						}

						$discount = $promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
						$rate = ( $multiplier == 100 ) ? (int) number_format( ( floatval( $rate ) - floatval( $discount ) ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ) - floatval( $discount ), 2, '.', '' );
						$rates[] = (object) array(
							'label' => $label,
							'amount' => $rate,
							'id' => $id
						);
					}
				}
			}

			/* 6.0.8: no carrier priced a service and the store charges a backup rate then ( live_rate_fallback() ). */
			$wpec_fallback = self::live_rate_fallback();
			if ( count( $rates ) === $wpec_live_before && ! empty( $this->live_based ) && 'backup' === $wpec_fallback['mode'] ) {
				$rate     = $this->offer_fees_waived( floatval( $this->offer_rate( $wpec_fallback['amount'], 'backup' ) ) + floatval( $handling_total ), 'backup', $offer_product_fees );
				$discount = $promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
				$rate     = floatval( $rate ) - floatval( $discount );
				$rate     = ( is_object( $coupon ) ) ? floatval( $coupon->discount_shipping( $rate ) ) : floatval( $rate );
				$rates[]  = (object) array(
					'label'  => $wpec_fallback['label'],
					'amount' => ( 100 === (int) $multiplier ) ? (int) number_format( $rate * $multiplier, 0, '', '' ) : number_format( $rate, 2, '.', '' ),
					'id'     => 'backup',
				);
			}

			if ( 'FREE' != strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$rates[] = (object) array(
						'label' => wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ),
						'amount' => ( $multiplier == 100 ) ? 0 : '0.00',
						'id' => 'free'
					);
				}
			}

		} else if ( $this->shipping_method == 'fraktjakt' ) {

			foreach ( $this->fraktjakt_shipping_options as $shipping_option ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == $shipping_option['id'] ) {
					$id = $shipping_option['id'];
					$label = $shipping_option['description'];
					$discount = $promotion->get_shipping_discounts( $this->subtotal, $shipping_option['price'] + $handling_total, $this->shipping_promotion_text );
					$rate = $shipping_option['price'] + $handling_total;
					$rates[] = (object) array(
						'label' => $label,
						'amount' => ( $multiplier == 100 ) ? (int) number_format( ( floatval( $rate ) - floatval( $discount ) ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ) - floatval( $discount ), 2, '.', '' ),
						'id' => $id
					);
				}
			}

			foreach ( $this->fraktjakt_shipping_options as $shipping_option ) {
				if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != $shipping_option['id'] ) {
					$id = $shipping_option['id'];
					$label = $shipping_option['description'];
					$discount = $promotion->get_shipping_discounts( $this->subtotal, $shipping_option['price'] + $handling_total, $this->shipping_promotion_text );
					$rate = $shipping_option['price'] + $handling_total;
					$rates[] = (object) array(
						'label' => $label,
						'amount' => ( $multiplier == 100 ) ? (int) number_format( ( floatval( $rate ) - floatval( $discount ) ) * $multiplier, 0, '', '' ) : number_format( floatval( $rate ) - floatval( $discount ), 2, '.', '' ),
						'id' => $id
					);
				}
			}
		}

		if ( null !== $this->shipping_groups ) {
			/* 6.0.2: each rate includes what the fulfillment partners charge for their lines. */
			foreach ( $rates as $rate ) {
				$rate->amount = wp_easycart_shipping_groups::add_to_amount( $rate->amount, wp_easycart_shipping_groups::share( $this->shipping_groups, $this->groups_store_free( $rate->id, $coupon ) ), $multiplier );
			}
		}
		$rates = apply_filters( 'wp_easycart_shipping_get_rate_data', $rates );
		return $rates;
	}

	private function get_price_based_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( count( $this->price_based ) > 0 ) {
			$found = false;
			$price_based_count = count( $this->price_based );
			for ( $i = 0; $i < $price_based_count && ! $found; $i++) {
				if ( $this->subtotal >= $this->price_based[ $i ][0] ) {
					$this->get_single_shipping_price_content( $standard_text, $express_text, apply_filters( 'wp_easycart_trigger_rate', $this->price_based[ $i ][1], 'price' ), $coupon );
					$found = true;
				}
			}
			if ( ! $found ) {
				echo '<div class="ec_cart_shipping_method_row">' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_error' ) . '</div>';
			}
		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the EasyCart Admin -> Store Admin -> Rates and add at least one price trigger. If you have done this, check to ensure no gaps in triggers.', 'wp-easycart' ) . '</div>';
		}
	}

	private function get_weight_based_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( count( $this->weight_based ) > 0 ) {
			$found = false;
			$weight_based_count = count( $this->weight_based );
			for ( $i = 0; $i < $weight_based_count && ! $found; $i++ ) {
				if ( $this->weight >= $this->weight_based[ $i ][0] ) {
					$this->get_single_shipping_price_content( $standard_text, $express_text, apply_filters( 'wp_easycart_trigger_rate', $this->weight_based[ $i ][1], 'weight' ), $coupon );
					$found = true;
				}
			}
			if ( ! $found ) {
				echo '<div class="ec_cart_shipping_method_row">' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_error' ) . '</div>';
			}
		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the WP EasyCart -> Settings -> Shipping Rates and add at least one weight trigger. If you have done this, check to ensure no gaps in triggers.', 'wp-easycart' ) . '</div>';
		}
	}

	private function get_method_based_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( count( $this->method_based ) > 0 ) { 
			$shippable_total = 0;
			for ( $i = 0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}
			if ( 0 == $shippable_total ) {
				$this->method_based[] = array( 0, $standard_text, 0, 0 );
				$this->get_method_based_radio( count( $this->method_based ) - 1, $coupon );
				array_pop( $this->method_based );

			} else {
				if ( get_option( 'ec_option_add_local_pickup' ) ) {
					$this->method_based[] = array(
						'0',
						wp_easycart_language()->convert_text( wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ) ),
						'free',
						0
					);
					$this->get_method_based_radio( count( $this->method_based ) - 1 );
					array_pop( $this->method_based );
				}

				echo wp_easycart_escape_html( apply_filters( 'wp_easycart_method_rate_pre', '' ) );
				do_action( 'wp_easycart_method_rate_pre_rates' );

				if ( $this->display_type == 'SELECT' ) {
					echo '<select name="ec_cart_shipping_method" onchange="' . esc_attr( $this->change_shipping_js_func ) . '();">';
				}

				 for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
					if ( $this->display_type == 'RADIO' ) {
						$this->get_method_based_radio( $i, $coupon );
					} else if ( $this->display_type == 'SELECT' ) {
						$this->get_method_based_select( $i, $coupon );
					} else {
						$this->print_method_based_div( $i, $coupon );
					}
				}

				if ( $this->display_type == 'SELECT' ) {
					echo '</select>';
				}
			}

		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the WP EasyCart -> Settings -> Shipping Rates and add at least one shipping method.', 'wp-easycart' ) . '</div>';
		}
	}

	private function get_quantity_based_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( count( $this->quantity_based ) > 0 ) {
			$found = false;
			$quantity_based_count = count( $this->quantity_based );
			for ( $i = 0; $i < $quantity_based_count && ! $found; $i++ ) {
				if ( $this->quantity >= $this->quantity_based[ $i ][0] ) {
					$this->get_single_shipping_price_content( $standard_text, $express_text, apply_filters( 'wp_easycart_trigger_rate', $this->quantity_based[ $i ][1], 'quantity' ), $coupon );
					$found = true;
				}
			}
			if ( ! $found ) {
				echo '<div class="ec_cart_shipping_method_row">' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_error' ) . '</div>';
			}
		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the WP EasyCart -> Settings -> Shipping Rates and add at least one quantity trigger. If you have done this, check to ensure no gaps in triggers.', 'wp-easycart' ) . '</div>';
		}
	}

	private function get_percentage_based_shipping_options( $standard_text, $express_text, $coupon = false ) {
		if ( count( $this->percentage_based ) > 0 ) {
			$found = false;
			$percentage_based_count = count( $this->percentage_based );
			for ( $i = 0; $i < $percentage_based_count && ! $found; $i++ ) {
				if ( $this->subtotal >= $this->percentage_based[ $i ][0] ) {
					$this->get_single_shipping_price_content( $standard_text, $express_text, apply_filters( 'wp_easycart_trigger_rate', $this->subtotal * ( $this->percentage_based[ $i ][1] / 100 ), 'percentage' ), $coupon );
					$found = true;
				}
			}
			if ( ! $found ) {
				echo '<div class="ec_cart_shipping_method_row">' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_error' ) . '</div>';
			}
		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the WP EasyCart -> Settings -> Shipping Rates and add at least one quantity trigger. If you have done this, check to ensure no gaps in triggers.', 'wp-easycart' ) . '</div>';
		}
	}

	private function filter_by_class() {

		$found_count = 0;
		$last_rate_id = 0;
		$allowed_live_rates = array();
		$class_lines = ( null !== $this->shipping_groups ) ? wp_easycart_shipping_groups::store_lines( $this->cart ) : $this->cart; /* 6.0.2: a partner's lines never limit the store's carriers */
		$applicable_rate_ids = $this->mysqli->get_rates_by_class( $class_lines );
		if ( count( $applicable_rate_ids ) ) {
			 for ( $i=0; $i<count( $applicable_rate_ids ); $i++ ) {
				if ( $last_rate_id != $applicable_rate_ids[ $i ]->shipping_rate_id ) {
					$found_count = 0;
					$last_rate_id = $applicable_rate_ids[ $i ]->shipping_rate_id;
				}
				 for ( $j=0; $j<count( $class_lines ); $j++ ) {
					if ( $applicable_rate_ids[ $i ]->shipping_class_id == $class_lines[$j]->shipping_class_id )
						$found_count++;
				}
				if ( $found_count == count( $class_lines ) ) {
					$allowed_live_rates[] = $last_rate_id;
				}
			}
			$new_live_based = array();
			$matched = 0;
			foreach( $this->live_based as $live_based ) {
				if ( in_array( $live_based[2], $allowed_live_rates ) ) {
					$new_live_based[] = $live_based;
					$matched++;
				} else if ( $this->keeps_extension_rate( $live_based ) ) {
					/* 6.0.2: an extension's rate ( e.g. a WP EasyCart PRO rate provider ) has no rate row a class can list, so it stays. */
					$new_live_based[] = $live_based;
				}
			}
			if ( 0 == $matched ) { // Need to offer multiple options
				return false;
			} else {
				$this->live_based = $new_live_based;
				return true;
			}
		}

	}

	/**
	 * Whether shipping classes leave an extension's live rate on offer. Its id is not a number ( "optimalship",
	 * "shippo_<group>" ), so no class can list it; it stays unless the extension says otherwise.
	 *
	 * @since 6.0.2
	 * @param array $live_based Row: code, label, id, live type, override rate, free shipping at.
	 * @return bool
	 */
	private function keeps_extension_rate( $live_based ) {
		if ( ! isset( $live_based[2] ) || '' === (string) $live_based[2] || is_numeric( $live_based[2] ) ) {
			return false;
		}
		/**
		 * Filter whether shipping classes leave an extension's live rate on offer.
		 *
		 * @since 6.0.2
		 * @param bool  $keep       True.
		 * @param array $live_based The rate's row.
		 * @param array $cart       Cart items.
		 */
		return (bool) apply_filters( 'wpeasycart_shipping_class_keeps_extension_rate', true, $live_based, $this->cart );
	}

	private function get_live_based_shipping_options_by_class( $standard_text, $express_text ) {

		$last_rate_id = 0;
		$allowed_live_rates = array();
		$new_rate = 0;
		$applicable_rate_ids = $this->mysqli->get_rates_by_class( $this->cart );
		 for ( $i=0; $i<count( $applicable_rate_ids ); $i++ ) {
			if ( $last_rate_id != $applicable_rate_ids[ $i ]->shipping_rate_id ) {
				$found_count = 0;
				$last_rate_id = $applicable_rate_ids[ $i ]->shipping_rate_id;
				$allowed_live_rates[] = $last_rate_id;
			}
		}
		$new_live_based = array();
		foreach( $this->live_based as $live_based ) {
			if ( in_array( $live_based[2], $allowed_live_rates ) )
				$new_live_based[] = $live_based;
		}
		$this->live_based = $new_live_based;

	}

	private function get_live_based_shipping_options_no_rates( $standard_text, $express_text ) {}

	private function get_live_based_shipping_options( $standard_text, $express_text, $coupon = false ) {

		$this->has_live_rates = false;

		if ( count( $this->live_based ) > 0 ) { 

			$filter_success = $this->filter_by_class();
			$count = 0;

			if ( $this->display_type == 'SELECT' ) {
				echo '<select name="ec_cart_shipping_method" onchange="' . esc_attr( $this->change_shipping_js_func ) . '();">';
			}
			if ( get_option( 'ec_option_add_local_pickup' ) ) {
				$this->live_based[] = array(
					'FREE',
					wp_easycart_language()->convert_text( wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ) ),
					'free',
					'',
					0,
					0
				);
				$this->get_live_based_radio( 0, count( $this->live_based ) - 1, 'free', 0 );
				array_pop( $this->live_based );
				$count++;
			}

			echo wp_easycart_escape_html( apply_filters( 'wp_easycart_live_rate_pre', '' ) );
			do_action( 'wp_easycart_live_rate_pre_rates' );

			$shippable_total = 0;
			for ( $i = 0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}
			if ( 0 == $shippable_total ) {
				$this->live_based[] = array( 0, $standard_text, 0, '', 0, 0 );
				$this->get_live_based_radio( 0, count( $this->live_based ) - 1, 0, 0, $coupon );
				array_pop( $this->live_based );
				$count++;
				$this->has_live_rates = true;

			} else {
				$wpec_priced = 0; /* 6.0.8: services a carrier priced ( local pickup is not one ) */
				for ( $i=0; $i<count( $this->live_based ); $i++) {
					$service_days = 0;
					if ( $this->live_based[ $i ][4] !== null && get_option( 'ec_option_live_override_always' ) ) {
						if ( $this->live_based[ $i ][4] == 0 ) {
							$rate = 'FREE';
						} else {
							$rate = $this->live_based[ $i ][4];
						}
					} else if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) {
						$rate = 'FREE';

					} else {
						$rate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
						$service_days = $this->shipper->get_service_days( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
					}

					if ( $rate != 'ERROR' ) {
						if ( $this->display_type == 'RADIO' ) {
							$this->get_live_based_radio( $count, $i, $rate, $service_days, $coupon );

						} else if ( $this->display_type == 'SELECT' ) {
							$this->get_live_based_select( $count, $i, $rate );

						} else {
							$this->print_live_based_div( $count, $i, $rate );
						}
						$count++;
						++$wpec_priced;
					}
				}

				/* 6.0.8: no carrier priced a service and the store charges a backup rate then ( live_rate_fallback() ): that rate, as one choice. */
				$wpec_fallback = self::live_rate_fallback();
				if ( 0 === $wpec_priced && 'backup' === $wpec_fallback['mode'] ) {
					$this->live_based[] = $this->backup_row( $wpec_fallback );
					$wpec_backup_i      = count( $this->live_based ) - 1;
					if ( 'RADIO' === $this->display_type ) {
						$this->get_live_based_radio( $count, $wpec_backup_i, $wpec_fallback['amount'], 0, $coupon );
					} elseif ( 'SELECT' === $this->display_type ) {
						$this->get_live_based_select( $count, $wpec_backup_i, $wpec_fallback['amount'] );
					} else {
						$this->print_live_based_div( $count, $wpec_backup_i, $wpec_fallback['amount'] );
					}
					array_pop( $this->live_based );
					++$count;
				}

				if ( $this->display_type == 'SELECT' ) {
					echo '</select>';
				}

				if ( $count > 0 ){
					$this->has_live_rates = true;
				}
			}

		} else {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row">' . esc_attr__( 'Shipping Rate Setup ERROR: Please visit the WP EasyCart -> Settings -> Shipping Rates and add at least one shipping method for your selected live based shipping company. If you have done this and are still seeing this error, then likely there is a setup error in the live based company settings. Feel free to contact us at www.wpeasycart.com to get help troubleshooting.', 'wp-easycart' ) . '</div>';
		}
	}

	public function has_shipping_option() {
		if ( $this->groups_only() ) {
			return '' !== wp_easycart_shipping_groups::selected_id( $this->shipping_groups ); /* 6.0.2: a partner service to choose */
		}
		if ( apply_filters( 'wp_easycart_shipping_should_print_custom_options', false ) ) {
			return apply_filters( 'wp_easycart_shipping_has_custom_shipping_options', true );

		} else if ( $this->shipping_method == 'price' ) {
			return ( count( $this->price_based ) > 0 );

		} else if ( $this->shipping_method == 'weight' ) {
			return ( count( $this->weight_based ) > 0 );

		} else if ( $this->shipping_method == 'method' ) {
			return ( count( $this->method_based ) > 0 );

		} else if ( $this->shipping_method == 'quantity' ) {
			return ( count( $this->quantity_based ) > 0 );

		} else if ( $this->shipping_method == 'percentage' ) {
			return ( count( $this->percentage_based ) > 0 );

		} else if ( $this->shipping_method == 'live' ) {
			return ( count( $this->live_based ) > 0 );

		} else if ( $this->shipping_method == 'fraktjakt' ) {
			return true;
		}
	}

	private function get_fraktjakt_based_shipping_options() {
		$i = 0;
		$selected_method = 0;
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' ) {
			$selected_method = $GLOBALS['ec_cart_data']->cart_data->shipping_method;
		}
		foreach ( $this->fraktjakt_shipping_options as $shipping_option ) {
			echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row"><input type="radio" class="no_wrap" name="ec_cart_shipping_method" id="ec_cart_shipping_method" value="' . esc_attr( $shipping_option['id'] ) . '"';
			if ( ( !$selected_method && $i == 0 ) || ( $selected_method == $shipping_option['id'] ) ) {
				echo ' checked="checked"';
			}
			echo '>' . esc_attr( $shipping_option['description'] ) . ' (' . esc_attr( $GLOBALS['currency']->get_symbol() ) . '<span id="ec_cart_standard_shipping_price">' . esc_attr( $GLOBALS['currency']->get_number_only( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $shipping_option['price'] + $this->handling, $shipping_option['id'] ), $shipping_option['id'] ) ) ) . '</span>)</div>';
			$i++;
		}
	}

	private function get_method_based_radio( $i, $coupon = false ) {
		if ( 'FREE' == strtoupper( (string) $this->method_based[ $i ][2] ) ) {
			$rate = 0;
		} else if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
			$rate = 0;
		} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
			$rate = $this->add_cart_handling( ( $this->method_based[ $i ][0] * $this->quantity ) + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		} else {
			$rate = $this->add_cart_handling( $this->method_based[ $i ][0] + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		}
		$is_selected = ( ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $i==0 ) || ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' && $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->method_based[ $i ][2] ) );
		if ( wp_easycart_onepage_active() ) {
			echo '<label class="ec_cart_full_radio">';
		}
		echo '<div class="ec_cart_shipping_method_row';
		if ( $is_selected ) {
			echo ' ec_method_selected';
		}
		echo '">';
		echo '<input type="radio" class="no_wrap" name="ec_cart_shipping_method" value="' . esc_attr( $this->method_based[ $i ][2] ) . '" onchange="' . esc_attr( $this->change_shipping_js_func ) . '(\'' . esc_attr( $this->method_based[ $i ][2] ) . '\', \'' . esc_attr( $rate ) . '\', \'' . esc_attr( wp_create_nonce( 'wp-easycart-update-shipping-method-' . $GLOBALS['ec_cart_data']->ec_cart_id . '-' . esc_attr( $this->method_based[ $i ][2] ) ) ) . '\');"';
		if ( $is_selected ) {
			echo ' checked="checked"';
		}
		echo ' /> ' . esc_attr( $this->method_based[ $i ][1] ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->method_based[ $i ][2] ), $this->method_based[ $i ][2], $coupon ) ) ) . ')</div>';
		if ( wp_easycart_onepage_active() ) {
			echo '</label>';
		}
	}

	private function get_method_based_select( $i, $coupon = false ) {
		echo '<option value="' . esc_attr( $this->method_based[ $i ][2] ) . '"';
		if ( ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "" && $i==0 ) || ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != "" && $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->method_based[ $i ][2] ) ) {
			echo ' selected="selected"';
		}
		if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
			$rate = 0;
		} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
			$rate = $this->add_cart_handling( ( $this->method_based[ $i ][0] * $this->quantity ) + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		} else {
			$rate = $this->add_cart_handling( $this->method_based[ $i ][0] + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		}
		echo '> ' . esc_attr( $this->method_based[ $i ][1] ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->method_based[ $i ][2] ), $this->method_based[ $i ][2], $coupon ) ) ) . ')</option>';
	}

	private function print_method_based_div( $i, $coupon = false ) {
		if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
			$rate = 0;
		} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
			$rate = $this->add_cart_handling( ( $this->method_based[ $i ][0] * $this->quantity ) + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		} else {
			$rate = $this->add_cart_handling( $this->method_based[ $i ][0] + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		}
		echo '<div class="ec_cart_shipping_method_row" id="' . esc_attr( $this->method_based[ $i ][2] ) . '"> ' . esc_attr( $this->method_based[ $i ][1] ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->method_based[ $i ][2] ), $this->method_based[ $i ][2], $coupon ) ) ) . ')</div>';
	}

	private function get_method_based_div( $i, $coupon = false ) {
		if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
			$rate = 0;
		} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
			$rate = $this->add_cart_handling( ( $this->method_based[ $i ][0] * $this->quantity ) + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		} else {
			$rate = $this->add_cart_handling( $this->method_based[ $i ][0] + $this->handling );
			if ( $coupon && is_object( $coupon ) ) {
				$rate = floatval( $coupon->discount_shipping( $rate ) );
			}
		}
		return '<div class="ec_cart_shipping_method_row" id="' . esc_attr( $this->method_based[ $i ][2] ) . '"> ' . esc_attr( $this->method_based[ $i ][1] ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->method_based[ $i ][2] ), $this->method_based[ $i ][2], $coupon ) ) ) . ')</div>';
	}

	private function get_live_based_radio( $count, $i, $rate, $service_days = 0, $coupon = false ) {
		if ( $rate != 'ERROR' ) {
			if ( 'FREE' == strtoupper( (string) $rate ) ) {
				$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', $this->add_cart_handling( 0 ) );
			} else if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
				$rate = $this->add_cart_handling( $this->live_based[ $i ][4] + floatval( $this->handling ) );
				if ( $coupon && is_object( $coupon ) ) {
					$rate = floatval( $coupon->discount_shipping( $rate ) );
				}
			} else {
				$rate = $this->add_cart_handling( floatval( $rate ) + floatval( $this->handling ) );
				if ( $coupon && is_object( $coupon ) ) {
					$rate = floatval( $coupon->discount_shipping( $rate ) );
				}
			}
			$is_selected = false;
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' && $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->live_based[ $i ][2] ) {
				$is_selected = true;
			} else if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "" && $this->get_lowest_live_based_rate() == $this->live_based[ $i ][2] ) {
				$is_selected = true;
			}
			if ( wp_easycart_onepage_active() ) {
				echo '<label class="ec_cart_full_radio">';
			}
			echo '<div class="ec_cart_shipping_method_row';
			if ( $is_selected ) {
				echo ' ec_method_selected';
			}
			echo '">';
			echo '<input type="radio" class="no_wrap" name="ec_cart_shipping_method" value="' . esc_attr( $this->live_based[ $i ][2] ) . '" onchange="' . esc_attr( $this->change_shipping_js_func ) . '(\'' . esc_attr( $this->live_based[ $i ][2] ) . '\', ' . esc_attr( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->live_based[ $i ][2] ) ) . ', \'' . esc_attr( wp_create_nonce( 'wp-easycart-update-shipping-method-' . $GLOBALS['ec_cart_data']->ec_cart_id . '-' . esc_attr( $this->live_based[ $i ][2] ) ) ) . '\' ); "';
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $this->get_lowest_live_based_rate() == $this->live_based[ $i ][2] ) {
				$GLOBALS['ec_cart_data']->cart_data->shipping_method = $this->live_based[ $i ][2];
				$GLOBALS['ec_cart_data']->save_session_to_db();
			}
			if ( $is_selected ) {
				echo ' checked="checked"';
			}
			echo ' /><span class="label">' . esc_attr( $this->live_based[ $i ][1] );
			if ( $service_days > 0 && get_option( 'ec_option_show_delivery_days_live_shipping' ) ) {
				echo ' (' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_in' ) . ' ' . esc_attr( $service_days ) . '-' . esc_attr( $service_days + 1 ) . ' ' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'delivery_days' ) . ')';
			}
			echo '</span> <span class="price">' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->live_based[ $i ][2] ), $this->live_based[ $i ][2], $coupon ) ) ) . '</span></div>';
			if ( wp_easycart_onepage_active() ) {
				echo '</label>';
			}
		}
	}

	private function get_live_based_select( $count, $i, $rate ) {

		if ( $rate != 'ERROR' ) {
			if ( 'FREE' == strtoupper( (string) $rate ) ) {
				$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', 0 );
			} else if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
				$rate = $this->live_based[ $i ][4];
			} else {
				$rate = floatval( $rate ) + floatval( $this->handling );
			}
			echo '<option value="' . esc_attr( $this->live_based[ $i ][0] ) . '"';
			if ( ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $count == 0 ) || ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' && $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->live_based[ $i ][0] ) ) {
				echo ' selected="selected"';
			}
			echo '> ' . esc_attr( $this->live_based[ $i ][1] ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $this->add_cart_handling( $rate ), $this->live_based[ $i ][2] ), $this->live_based[ $i ][2] ) ) ) . '</option>';
		}
	}

	private function get_live_based_div( $count, $i, $rate, $coupon = false ) {
		if ( $rate != 'ERROR' ) {
			if ( 'FREE' == strtoupper( (string) $rate ) ) {
				$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', 0 );
			} else if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
				$rate = $this->add_cart_handling( $this->live_based[ $i ][4] + floatval( $this->handling ) );
				if ( $coupon && is_object( $coupon ) ) {
					$rate = floatval( $coupon->discount_shipping( $rate ) );
				}
			} else {
				$rate = $this->add_cart_handling( floatval( $rate ) + floatval( $this->handling ) );
				if ( $coupon && is_object( $coupon ) ) {
					$rate = floatval( $coupon->discount_shipping( $rate ) );
				}
			}
			return '<div id="' . esc_attr( $this->live_based[ $i ][0] ) . '"> ' . esc_attr( $this->live_based[ $i ][1] ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $rate, $this->live_based[ $i ][2] ), $this->live_based[ $i ][2], $coupon ) ) ) . '</div>';
		}
		return '';
	}

	private function add_cart_handling( $rate ) {
		$handling_total = 0;
		$handling_added_ids = array( );
		if ( isset( $this->cart ) && is_array( $this->cart ) ) {
			for ( $i = 0; $i < count( $this->cart ); $i++ ) {
				if ( null !== $this->shipping_groups && isset( $this->shipping_groups['claimed'][ $i ] ) ) {
					continue; /* 6.0.2: the store never charges handling on a line a fulfillment partner ships */
				}
				if ( ! in_array( $this->cart[$i]->product_id, $handling_added_ids ) ) {
					$handling_total = $handling_total + floatval( $this->cart[ $i ]->handling_price );
					$handling_added_ids[] = $this->cart[$i]->product_id;
				}
				$handling_total = $handling_total + ( floatval( $this->cart[ $i ]->handling_price_each ) * ( ( isset( $this->cart[ $i ]->quantity ) ) ? $this->cart[ $i ]->quantity : 1 ) );
			}
		}
		return floatval( $rate ) + floatval( $handling_total );
	}

	/**
	 * 6.0.2: a rate's own price ( before handling ) with an Offers shipping discount taken off ( wp_easycart_trigger_rate,
	 * the filter the charged price asks ). Only a price is filtered: 'FREE' and 'ERROR' pass through unchanged.
	 *
	 * @since 6.0.2
	 * @param mixed  $rate The rate's price.
	 * @param string $id   The rate's id: a method or live row's shippingrate_id, else the shipping mode.
	 * @return mixed
	 */
	private function offer_rate( $rate, $id ) {
		if ( ! is_numeric( $rate ) ) {
			return $rate;
		}
		return apply_filters( 'wp_easycart_trigger_rate', $rate, (string) $id );
	}

	/**
	 * 6.0.2: the handling and per-product fees an Offers free-shipping discount waives, taken off a rate that includes
	 * them ( as the charged price does ).
	 *
	 * @since 6.0.2
	 * @param float  $total        The rate with handling and per-product fees.
	 * @param string $id           The rate's id.
	 * @param float  $product_fees The per-product shipping fees in $total.
	 * @return float
	 */
	private function offer_fees_waived( $total, $id, $product_fees ) {
		if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() && class_exists( 'ec_offer_integration' ) ) {
			return ec_offer_integration::apply_shipping_fee_waivers( $total, (string) $id, floatval( $this->handling ), floatval( $product_fees ) );
		}
		return $total;
	}

	/**
	 * 6.0.2: the method row the charged price uses: the chosen one, else the first ( as get_store_shipping_price() does ).
	 *
	 * @since 6.0.2
	 * @return string The row's shippingrate_id, '' when there is none.
	 */
	private function charged_method_id() {
		$selected = ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) ? $GLOBALS['ec_cart_data']->cart_data->shipping_method : '';
		if ( '' != $selected ) {
			foreach ( $this->method_based as $method_row ) {
				if ( $selected == $method_row[2] ) {
					return (string) $method_row[2];
				}
			}
		}
		return ( isset( $this->method_based[0][2] ) ) ? (string) $this->method_based[0][2] : '';
	}

	private function get_live_based_id( $count, $i, $rate ) {
		if ( $rate != 'ERROR' ) {
			if ( 'FREE' == strtoupper( (string) $rate ) ) {
				return 'free';
			} else {
				return $this->live_based[ $i ][2];
			}
		} else {
			return $this->live_based[ 0 ][2];
		}
	}

	private function print_live_based_div( $count, $i, $rate ) {
		if ( $rate != 'ERROR' ) {
			if ( 'FREE' == strtoupper( (string) $rate ) ) {
				$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', 0 );
			} else if ( $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
				$rate = $this->live_based[ $i ][4];
			} else {
				$rate = floatval( $rate ) + floatval( $this->handling );
			}
			echo '<div id="' . esc_attr( $this->live_based[ $i ][0] ) . '"> ' . esc_attr( $this->live_based[ $i ][1] ) . ' ' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $this->add_cart_handling( $rate ), $this->live_based[ $i ][2] ), $this->live_based[ $i ][2] ) ) ) . '</div>';
		}
	}

	public function get_lowest_live_based_rate() {
		if ( $this->groups_only() ) {
			return wp_easycart_shipping_groups::selected_id( $this->shipping_groups ); /* 6.0.2 */
		}
		$lowest_i = 0;
		$lowest = 100000.00;
		$lowest_ship_method = 'ERROR';

		 for ( $i = 0; $i < count( $this->live_based ); $i++ ) {
			$subrate = 'ERROR';
 
			// Find lowest
			if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
				$lowest_i = $i;
				$lowest = floatval( 0 );
				$lowest_ship_method = $this->live_based[ $i ][2];

			} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && get_option( 'ec_option_live_override_always' ) ) {
				$subrate = $this->live_based[ $i ][4];
			} else { 
				$subrate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
			}

			if ( $subrate != 'ERROR' && floatval( $subrate ) < $lowest ) {
				if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && !get_option( 'ec_option_live_override_always' ) ) {
					$subrate = $this->live_based[ $i ][4];
				}
				$lowest_i = $i;
				$lowest = floatval( $subrate );
				$lowest_ship_method = $this->live_based[ $i ][2];
			}

		}

		if ( 'ERROR' === $lowest_ship_method && 'live' === (string) $this->shipping_method && ! empty( $this->live_based ) ) {
			$wpec_fallback = self::live_rate_fallback(); /* 6.0.8: no carrier priced a service: the backup rate, when the store charges one */
			if ( 'backup' === $wpec_fallback['mode'] ) {
				return 'backup';
			}
		}

		return $lowest_ship_method;
	}
	
	public function get_selected_shipping_method_id() {
		if ( $this->groups_only() ) {
			return wp_easycart_shipping_groups::selected_id( $this->shipping_groups ); /* 6.0.2 */
		}
		if ( '' != $GLOBALS['ec_cart_data']->cart_data->shipping_method && '0' != $GLOBALS['ec_cart_data']->cart_data->shipping_method ) {
			return $GLOBALS['ec_cart_data']->cart_data->shipping_method;
		}
		if ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'percentage' || $this->shipping_method == 'quantity' ) {
			if ( $this->ship_express ) {
				return 'express';
			} else {
				return 'standard';
			}
		} else if ( $this->shipping_method == 'method' ) {
			if ( is_array( $this->method_based ) && count( $this->method_based ) > 0 ) {
				return $this->method_based[0][2];
			}
			return 0;

		} else if ( $this->shipping_method == 'live' ) {
			$shippable_total = 0;
			for ( $i = 0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}

			$lowest_i = 0;
			$lowest = 100000.00;
			$lowest_ship_method = 'ERROR';

			for ( $i=0; $i<count( $this->live_based ); $i++ ) {
				$subrate = 'ERROR';

				if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) {
					$lowest_i = $i;
					$lowest = floatval( 0 );
					$lowest_ship_method = $this->live_based[ $i ][2];

				} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && get_option( 'ec_option_live_override_always' ) ) {
					$subrate = $this->live_based[ $i ][4];
				} else {
					$subrate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
				}

				if ( $subrate != 'ERROR' && $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && !get_option( 'ec_option_live_override_always' ) ) {
					$subrate = $this->live_based[ $i ][4];
				}

				if ( $subrate != 'ERROR' && floatval( $subrate ) < $lowest ) {
					$lowest_i = $i;
					$lowest = floatval( $subrate );
					$lowest_ship_method = $this->live_based[ $i ][2];
				}
			}

			if ( $shippable_total <= 0 ) {
				$lowest = .0001;
				$lowest_i = 0;
			}

			return $this->get_live_based_id( $lowest_i, $lowest_i, $lowest );

		} else if ( $this->shipping_method == 'fraktjakt' ) {
			return ( is_array( $this->fraktjakt_shipping_options ) ) ? $this->fraktjakt_shipping_options[0]['id'] : 0;
		}
	}

	public function get_selected_shipping_method( $coupon = false ) {
		if ( $this->groups_only() ) {
			return wp_easycart_shipping_groups::selected_div( $this->shipping_groups, $this->groups_store_free( '', $coupon ) ); /* 6.0.2 */
		}

		$selected_shipping_method_id = 0;
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' ) {
			$selected_shipping_method_id = $GLOBALS['ec_cart_data']->cart_data->shipping_method;
		}

		if ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'percentage' || $this->shipping_method == 'quantity' ) {
			if ( $this->ship_express ) {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' );
			} else if ( 'FREE' == strtoupper( (string) $selected_shipping_method_id ) ) {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' );
			} else {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' );
			}

		} else if ( $this->shipping_method == 'method' ) {
			if ( 'promo_free' == (string) $selected_shipping_method_id ) {
				$promotion = new ec_promotion();
				$cart_obj = (object) array(
					'cart' => $this->cart,
				);
				return '<div id="promo_free">' . esc_attr( $promotion->get_free_shipping_promo_label( $cart_obj ) ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', 0, 'free' ), 'promo_free', $coupon ) ) ) . ')</div>';
			} else if ( 'FREE' == strtoupper( (string) $selected_shipping_method_id ) ) {
				return '<div id="free"> ' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ) . ' ' . $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', 0, 'free' ), 'free', $coupon ) ) . '</div>';
			}

			$shippable_total = 0;
			for ( $i=0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}

			if ( 0 == $shippable_total ) {
				$this->method_based[] = array( 0, wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ), 0, 0 );
				$div = $this->get_method_based_div( count( $this->method_based ) - 1, $coupon );
				array_pop( $this->method_based );
				return $div;

			} else {
				for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
					if ( $this->method_based[ $i ][2] == $selected_shipping_method_id ) {
						return $this->get_method_based_div( $i, $coupon );
					}
				}
				return ( count( $this->method_based ) > 0 ) ? $this->get_method_based_div( 0 ) : '';
			}

		} else if ( $this->shipping_method == 'live' ) {
			if ( 'promo_free' == (string) $selected_shipping_method_id ) {
				$promotion = new ec_promotion();
				$cart_obj = (object) array(
					'cart' => $this->cart,
				);
				return '<div id="promo_free">' . esc_attr( $promotion->get_free_shipping_promo_label( $cart_obj ) ) . ' (' . esc_attr( $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', 0, 'free' ), 'promo_free', $coupon ) ) ) . ')</div>';
			} else if ( 'FREE' == strtoupper( (string) $selected_shipping_method_id ) ) {
				return '<div id="free"> ' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ) . ' ' . $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', 0, 'free' ), 'free', $coupon ) ) . '</div>';
			}

			$shippable_total = 0;
			for ( $i=0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}

			if ( 0 == $shippable_total ) {
				$this->live_based[] = array( 0, wp_easycart_language( )->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ), 0, '', 0, 0 );
				$div = $this->get_live_based_div( 0, count( $this->live_based ) - 1, 0, $coupon );
				array_pop( $this->live_based );
				return $div;

			} else {
				for ( $i=0; $i<count($this->live_based); $i++) {
					if ( $this->live_based[ $i ][2] == $selected_shipping_method_id ) {
						if ( $this->live_based[ $i ][4] !== null && get_option( 'ec_option_live_override_always' ) ) {
							if ( $this->live_based[ $i ][4] == 0 ) {
								$rate = 'FREE';
							} else {
								$rate = $this->live_based[ $i ][4];
							}
							return '<div id="' . $this->live_based[ $i ][0] . '"> ' . $this->live_based[ $i ][1] . ' ' . $GLOBALS['currency']->get_currency_display( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', $this->add_cart_handling( $rate ), $this->live_based[ $i ][2] ), $this->live_based[ $i ][2], $coupon ) ) . '</div>';
						} else if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
							$rate = 'FREE';
						} else {
							$rate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
						}
						return $this->get_live_based_div( $i, $i, $rate, $coupon );
					}
				}

				// Nothing currently selected, lets find lowest value!
				$lowest_i = 0;
				$lowest = 100000.00;
				$lowest_ship_method = 'ERROR';

				 for ( $i=0; $i<count( $this->live_based ); $i++ ) {
					$subrate = 'ERROR';

					// Find lowest
					if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
						$lowest_i = $i;
						$lowest = floatval( 0 );
						$lowest_ship_method = $this->live_based[ $i ][2];

					} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && get_option( 'ec_option_live_override_always' ) ) {
						$subrate = $this->live_based[ $i ][4];
					} else { 
						$subrate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
					}

					if ( $subrate != 'ERROR' && $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && !get_option( 'ec_option_live_override_always' ) ) {
						$subrate = $this->live_based[ $i ][4];
					}

					if ( $subrate != 'ERROR' && floatval( $subrate ) < $lowest ) {
						$lowest_i = $i;
						$lowest = floatval( $subrate );
						$lowest_ship_method = $this->live_based[ $i ][2];
					}

				}

				if ( $shippable_total <= 0 ) {
					$lowest = .0001;
					$lowest_i = 0;
				}

				if ( 'ERROR' === $lowest_ship_method ) {
					$wpec_fallback = self::live_rate_fallback(); /* 6.0.8: no carrier priced a service */
					if ( 'backup' === $wpec_fallback['mode'] && ! empty( $this->live_based ) ) {
						$this->live_based[] = $this->backup_row( $wpec_fallback );
						$div                = $this->get_live_based_div( count( $this->live_based ) - 1, count( $this->live_based ) - 1, $wpec_fallback['amount'], $coupon );
						array_pop( $this->live_based );
						return $div;
					}
				}

				return $this->get_live_based_div( $lowest_i, $lowest_i, $lowest, $coupon );
			}

		} else if ( $this->shipping_method == 'fraktjakt' ) {

			$i = 0;
			$selected_method = 0;
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' )
				$selected_method = $GLOBALS['ec_cart_data']->cart_data->shipping_method;

			$ret_string = '';
			foreach( $this->fraktjakt_shipping_options as $shipping_option ) {
				if ( ( !$selected_method && $i == 0 ) || ( $selected_method == $shipping_option['id'] ) )
					return $shipping_option['description'];

				$i++;
			}
		}

	}

	public function get_selected_shipping_method_label() {
		if ( $this->groups_only() ) {
			return wp_easycart_shipping_groups::selected_label( $this->shipping_groups ); /* 6.0.2 */
		}
		$selected_shipping_method_id = 0;
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' ) {
			$selected_shipping_method_id = $GLOBALS['ec_cart_data']->cart_data->shipping_method;
		}

		if ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'percentage' || $this->shipping_method == 'quantity' ) {
			if ( $this->ship_express ) {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' );
			} else if ( 'FREE' == strtoupper( (string) $selected_shipping_method_id ) ) {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' );
			} else {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' );
			}

		} else if ( $this->shipping_method == 'method' ) {
			 for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
				if ( $this->method_based[ $i ][2] == $selected_shipping_method_id ) {
					return esc_attr( $this->method_based[ $i ][1] );
				}
			}

		} else if ( $this->shipping_method == 'live' ) {
			if ( 'FREE' == strtoupper( (string) $selected_shipping_method_id ) ) {
				return wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' );
			}

			$shippable_total = 0;
			for ( $i=0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}

			for ( $i=0; $i<count($this->live_based); $i++) {
				if ( $this->live_based[ $i ][2] == $selected_shipping_method_id ) {
					return $this->live_based[ $i ][1];
				}
			}

			// Nothing currently selected, lets find lowest value!
			$lowest_i = 0;
			$lowest = 100000.00;
			$lowest_ship_method = 'ERROR';

			 for ( $i=0; $i<count( $this->live_based ); $i++ ) {
				$subrate = 'ERROR';

				// Find lowest
				if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
					$lowest_i = $i;
					$lowest = floatval( 0 );
					$lowest_ship_method = $this->live_based[ $i ][2];

				} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && get_option( 'ec_option_live_override_always' ) ) {
					$subrate = $this->live_based[ $i ][4];
				} else { 
					$subrate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
				}

				if ( $subrate != 'ERROR' && $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && !get_option( 'ec_option_live_override_always' ) ) {
					$subrate = $this->live_based[ $i ][4];
				}

				if ( $subrate != 'ERROR' && floatval( $subrate ) < $lowest ) {
					$lowest_i = $i;
					$lowest = floatval( $subrate );
					$lowest_ship_method = $this->live_based[ $i ][2];
				}

			}

			if ( $shippable_total <= 0 ) {
				$lowest = .0001;
				$lowest_i = 0;
			}

			return $this->live_based[ $lowest_i ][1];

		} else if ( $this->shipping_method == 'fraktjakt' ) {
			$i = 0;
			$selected_method = 0;
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' ) {
				$selected_method = $GLOBALS['ec_cart_data']->cart_data->shipping_method;
			}

			$ret_string = '';
			foreach( $this->fraktjakt_shipping_options as $shipping_option ) {
				if ( ( ! $selected_method && $i == 0 ) || ( $selected_method == $shipping_option['id'] ) ) {
					return $shipping_option['description'];
				}
				$i++;
			}
		}
	}

	public function get_single_shipping_price_content( $standard_text, $express_text, $standard_price, $discount = false ) {
		$promotion = new ec_promotion();
		$express_price = $this->express_price;
		$shippable_total = 0;
		if ( $promotion->has_free_shipping_promotion( $this->cart ) ) {
			$standard_price = 0;
		} else {
			for ( $i=0; $i<count( $this->cart ); $i++ ) {
				if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
					$shippable_total++;
				}
			}

			if ( 0 == $shippable_total ) {
				$standard_price = 0;
			}
			$express_total = apply_filters( 'wp_easycart_shipping_price_display', $this->add_cart_handling( $standard_price + $this->handling + $express_price ), 'express' );
			$standard_price = apply_filters( 'wp_easycart_shipping_price_display', $this->add_cart_handling( $standard_price + $this->handling ), 'standard' );
			if ( $discount && is_object( $discount ) ) {
				$standard_price = floatval( $discount->discount_shipping( $standard_price ) );
				$express_total = floatval( $discount->discount_shipping( $express_total ) );
			}
			if ( $express_total >= 0 && $express_total < $express_price ) {
				$express_price = $express_total;
			} else if ( $express_total < 0 ) {
				$express_price = 0;
			}
		}

		if ( get_option( 'ec_option_add_local_pickup' ) ) {
			echo '<div id="ec_cart_standard_shipping_row_free" class="ec_cart_shipping_method_row"><input type="radio" class="no_wrap" name="ec_cart_shipping_method" id="ec_cart_shipping_method_free" onchange="' . esc_attr( $this->change_shipping_js_func ) . '( \'free\', 0, \'' . esc_attr( wp_create_nonce( 'wp-easycart-update-shipping-method-' . $GLOBALS['ec_cart_data']->ec_cart_id . '-free' ) ) . '\');" value="free"';
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "free" ) {
				echo ' checked="checked"';
			}
			echo ' /><span class="ec_cart_standard_shipping_price_label">' . wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_free' ) . ' (' . esc_attr( $GLOBALS['currency']->get_symbol() ) . '</span> <span id="ec_cart_standard_shipping_price_free">' . esc_attr( $GLOBALS['currency']->get_number_only( $this->with_group_share( apply_filters( 'wp_easycart_shipping_price_display', 0, 'free' ), 'free', $discount ) ) ) . '</span>)</div>';
		}
		echo '<div id="ec_cart_standard_shipping_row" class="ec_cart_shipping_method_row"><input type="radio" class="no_wrap" name="ec_cart_shipping_method" id="ec_cart_shipping_method" onchange="' . esc_attr( $this->change_shipping_js_func ) . '(\'standard\',0, \'' . esc_attr( wp_create_nonce( 'wp-easycart-update-shipping-method-' . $GLOBALS['ec_cart_data']->ec_cart_id . '-standard' ) ) . '\');" value="standard"';
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == "" || $GLOBALS['ec_cart_data']->cart_data->shipping_method == "standard" ) {
			echo ' checked="checked"';
		}
		echo ' /><span class="ec_cart_standard_shipping_price_label">' . esc_attr( $standard_text ) . ' (' . esc_attr( $GLOBALS['currency']->get_symbol() ) . '</span><span id="ec_cart_standard_shipping_price">' . esc_attr( $GLOBALS['currency']->get_number_only( $this->with_group_share( $standard_price, 'standard', $discount ) ) ) . '</span>)</div>';
		if ( $shippable_total > 0 && $this->express_price > 0 ) {
			echo '<div id="ec_cart_express_shipping_row" class="ec_cart_shipping_method_row"><input type="checkbox" name="ec_cart_ship_express" id="ec_cart_ship_express" onchange="' . esc_attr( $this->change_shipping_js_func ) . '(\'shipexpress\',0, \'' . esc_attr( wp_create_nonce( 'wp-easycart-update-shipping-method-' . $GLOBALS['ec_cart_data']->ec_cart_id . '-shipexpress' ) ) . '\');" value="shipexpress"';
			if ( $this->ship_express ) {
				echo ' checked="checked"';
			}
			echo ' /><span class="ec_cart_standard_shipping_price_label">' . esc_attr( $express_text ) . ' (+' . esc_attr( $GLOBALS['currency']->get_symbol() ) . '</span><span id="ec_cart_express_shipping_price">' . esc_attr( $GLOBALS['currency']->get_number_only( apply_filters( 'wp_easycart_express_shipping_price_display', $express_price ) ) ) . '</span>)</div>';
		}
	}

	public function get_shipping_price( $cart_handling = 0, $coupon = false, $include_promotions = true ) {
		if ( null === $this->shipping_groups ) {
			return $this->get_store_shipping_price( $cart_handling, $coupon, $include_promotions );
		}
		/* 6.0.2: what the fulfillment partners charge for their lines is added after the store's own price ( and after every
		 * Offers waiver, which never reaches it ). The store's free shipping only covers it with the covers-partners option. */
		if ( $this->groups_only() ) {
			$amounts = $this->groups_amounts( $include_promotions );
			$price = array_sum( $amounts );
		} else {
			$store = $this->get_store_shipping_price( $cart_handling, $coupon, $include_promotions );
			$amounts = $this->groups_amounts( $include_promotions ); /* after the store's price: it may choose the free-shipping promotion */
			$price = floatval( $store ) + array_sum( $amounts );
		}
		if ( $include_promotions ) {
			$this->shipping_groups['charged'] = $amounts;
			wp_easycart_shipping_groups::remember( $this->shipping_groups, $amounts );
		}
		return $price;
	}

	/**
	 * 6.0.2: what each fulfillment partner is charged for with the saved shipping choice.
	 *
	 * @param bool $include_promotions Promotions count.
	 * @return array Provider => amount.
	 */
	private function groups_amounts( $include_promotions = true ) {
		if ( $this->groups_only() ) {
			return wp_easycart_shipping_groups::amounts( $this->shipping_groups, $this->groups_store_free( '', false, $include_promotions ) );
		}
		$selection = ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) ? (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method : '';
		return wp_easycart_shipping_groups::amounts( $this->shipping_groups, $this->groups_store_free( $selection, false, $include_promotions, true ) );
	}

	/**
	 * 6.0.2: the lines a fulfillment partner ships, and what it charges for them ( wp_easycart_shipping_groups::for_shipping() ).
	 *
	 * @return array|null Null when no line is a partner's.
	 */
	public function get_shipping_groups() {
		return $this->shipping_groups;
	}

	/**
	 * 6.0.2: every line the store would ship is a fulfillment partner's ( the partner's services are the choices ).
	 *
	 * @return bool
	 */
	private function groups_only() {
		return null !== $this->shipping_groups && ! empty( $this->shipping_groups['all_partner'] );
	}

	/**
	 * 6.0.2: a store amount shown to the shopper, with what the fulfillment partners charge added ( after the display
	 * filter, so Offers never waive it ). Unchanged when no line is a partner's.
	 *
	 * @param mixed  $amount Store amount.
	 * @param string $id     The rate's id ( free = local pickup ).
	 * @param mixed  $coupon The checkout's ec_discount.
	 * @return mixed
	 */
	private function with_group_share( $amount, $id = '', $coupon = false ) {
		if ( null === $this->shipping_groups ) {
			return $amount;
		}
		return floatval( $amount ) + wp_easycart_shipping_groups::share( $this->shipping_groups, $this->groups_store_free( $id, $coupon ) );
	}

	/**
	 * 6.0.2: the store's free shipping reaches this rate and covers partner shipping ( ec_option_free_shipping_covers_partners ):
	 * the account ships free, a free-shipping promotion or coupon applies, or the rate row's free-shipping threshold is met.
	 * Local pickup is not free shipping.
	 *
	 * @param string $id                 The rate's id, or the saved choice when $selected.
	 * @param mixed  $coupon             The checkout's ec_discount ( the charged price leaves coupons to ec_discount ).
	 * @param bool   $include_promotions Promotions count.
	 * @param bool   $selected           $id is the saved choice: an empty or unknown one is the rate charged by default.
	 * @return bool
	 */
	private function groups_store_free( $id, $coupon = false, $include_promotions = true, $selected = false ) {
		if ( null === $this->shipping_groups || ! wp_easycart_shipping_groups::covers() ) {
			return false;
		}
		$id = (string) $id;
		if ( $this->freeshipping || 'promo_free' === $id ) {
			return true;
		}
		if ( 'free' !== $id && $this->groups_row_free( $id, $selected ) ) {
			return true;
		}
		return wp_easycart_shipping_groups::store_free( $this->cart, $this->groups_only() || in_array( $this->shipping_method, array( 'price', 'weight', 'quantity', 'percentage' ), true ), $coupon, $include_promotions );
	}

	/**
	 * 6.0.2: a method or live rate row's own free shipping ( its free-shipping threshold is met, or a live row's override is 0 ).
	 *
	 * @param string $id       Rate id.
	 * @param bool   $selected $id is the saved choice: when it matches no row, the row charged by default is checked.
	 * @return bool
	 */
	private function groups_row_free( $id, $selected = false ) {
		if ( 'method' == $this->shipping_method ) {
			foreach ( $this->method_based as $row ) {
				if ( (string) $row[2] === $id ) {
					return $row[3] > 0 && $this->subtotal >= $row[3];
				}
			}
			return $selected && isset( $this->method_based[0] ) && $this->method_based[0][3] > 0 && $this->subtotal >= $this->method_based[0][3];
		} else if ( 'live' == $this->shipping_method ) {
			$any = false;
			foreach ( $this->live_based as $row ) {
				$free = ( $row[5] > 0 && $this->subtotal >= $row[5] ) || ( null !== $row[4] && 0 == $row[4] && get_option( 'ec_option_live_override_always' ) );
				if ( (string) $row[2] === $id ) {
					return $free;
				}
				$any = $any || ( $row[5] > 0 && $this->subtotal >= $row[5] );
			}
			return $selected && '' === $id && $any; /* nothing chosen yet: a row that ships free is the lowest */
		}
		return false;
	}

	private function get_store_shipping_price( $cart_handling = 0, $coupon = false, $include_promotions = true ) {
		$this->live_rate_missing = false; /* 6.0.8: set again by the live rates below */
		if ( $this->freeshipping ) {
			return '0.00';
		}

		$rate = 'ERROR';
		$offer_rate_id = null; /* 6.0.2: the charged method or live row's id, for the Offers filters */
		$shippable_total = 0;
		$cart_subtotal = 0;
		for ( $i = 0; $i<count( $this->cart ); $i++ ) {
			$cart_item_quantity = ( isset( $this->cart[ $i ]->quantity ) ) ? $this->cart[ $i ]->quantity : 1;
			$cart_item_unit_price = ( isset( $this->cart[ $i ]->unit_price ) ) ? $this->cart[ $i ]->unit_price : $this->cart[ $i ]->price;
			if ( $this->cart[$i]->is_shippable && ! $this->cart[$i]->exclude_shippable_calculation ) {
				$shippable_total++;
			}
			$cart_subtotal += floatval( $cart_item_unit_price * $cart_item_quantity );
		}

		$promotion = new ec_promotion();
		if ( 'FREE' == strtoupper( (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method ) || $GLOBALS['ec_cart_data']->cart_data->shipping_method == 'promo_free' ) {
			$rate = 'FREE';

		} else if ( $include_promotions && ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'quantity' || $this->shipping_method == 'percentage' ) && $promotion->has_free_shipping_promotion( $this->cart ) ) {
			$rate = 'FREE';

		} else if ( ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'quantity' || $this->shipping_method == 'percentage' ) && 0 == $shippable_total ) {
			$rate = 0;

		} else if ( $this->shipping_method == 'price' ) {
			 for ( $i=0; $i<count( $this->price_based ); $i++ ) {
				if ( $this->subtotal >= $this->price_based[ $i ][0] ) {
					$rate = apply_filters( 'wp_easycart_trigger_rate', $this->price_based[ $i ][1], 'price' );
					break;
				}
			}
			if ( $this->ship_express ) {
				$rate = floatval( $rate ) + floatval( $this->express_price );
			}

		} else if ( $this->shipping_method == 'weight' ) {
			 for ( $i=0; $i<count( $this->weight_based ); $i++ ) {
				if ( $this->weight >= $this->weight_based[ $i ][0] ) {
					$rate = apply_filters( 'wp_easycart_trigger_rate', $this->weight_based[ $i ][1], 'weight' );
					break;
				}
			}
			if ( $this->ship_express ) {
				$rate = floatval( $rate ) + floatval( $this->express_price );
			}

		} else if ( $this->shipping_method == 'method' ) {
			if ( $this->subtotal <= 0 ) {
				$rate = '0.00';
			} else if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' ) {
				if ( $include_promotions && $promotion->has_free_shipping_promotion( $this->cart ) ) {
					$GLOBALS['ec_cart_data']->cart_data->shipping_method = 'promo_free';
					$GLOBALS['ec_cart_data']->save_session_to_db();
					$rate = 'FREE';
				} else if ( !is_array( $this->method_based ) || count( $this->method_based ) == 0 ) {
					$rate = 0;
				} else if ( $this->method_based[0][3] > 0 && $this->subtotal >= $this->method_based[0][3] ) {
					$rate = 0;
				} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
					$rate = ( $this->method_based[0][0] * $this->quantity );
				} else {
					$rate = $this->method_based[0][0];
				}

			} else {
				$rate_found = false;
				for ( $i = 0; $i < count( $this->method_based ); $i++ ) {
					if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->method_based[ $i ][2] ) {
						if ( $this->method_based[ $i ][3] > 0 && $this->subtotal >= $this->method_based[ $i ][3] ) {
							$rate = 0;
						} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
							$rate = ( $this->method_based[ $i ][0] * $this->quantity );
						} else {
							$rate = $this->method_based[ $i ][0];
						}
						$rate_found = true;
					}
				}

				if ( !$rate_found ) {
					if ( $this->method_based[0][3] > 0 && $this->subtotal >= $this->method_based[0][3] ) {
						$rate = 0;
					} else if ( get_option( 'ec_option_static_ship_items_seperately' ) ) {
						$rate = ( $this->method_based[0][0] * $this->quantity ) + $this->handling;
					} else {
						$rate = $this->method_based[0][0];
					}
				}
			}
			/* 6.0.2: the Offers filter gets the charged row's id ( it got 'method', so "Only these rates" never discounted a
			 * charged method rate ), and 'FREE' stays free. */
			$offer_rate_id = $this->charged_method_id();
			$rate          = $this->offer_rate( $rate, $offer_rate_id );

		} else if ( $this->shipping_method == 'quantity' ) {
			 for ( $i=0; $i<count( $this->quantity_based ); $i++ ) {
				if ( $this->quantity >= $this->quantity_based[ $i ][0] ) {
					$rate = apply_filters( 'wp_easycart_trigger_rate', $this->quantity_based[ $i ][1], 'quantity' );
					break;
				}
			}
			if ( $this->ship_express ) {
				$rate = floatval( $rate ) + floatval( $this->express_price );
			}

		} else if ( $this->shipping_method == 'percentage' ) {
			 for ( $i=0; $i<count( $this->percentage_based ); $i++ ) {
				if ( $this->subtotal >= $this->percentage_based[ $i ][0] ) {
					$rate = apply_filters( 'wp_easycart_trigger_rate', ( $this->subtotal * ( $this->percentage_based[ $i ][1] / 100 ) ), 'percentage' );
					break;
				}
			}
			if ( $this->ship_express ) {
				$rate = floatval( $rate ) + floatval( $this->express_price );
			}

		} else if ( $this->shipping_method == 'live' ) {
			if ( isset( $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip ) && $GLOBALS['ec_cart_data']->cart_data->estimate_shipping_zip == '' && isset( $GLOBALS['ec_cart_data']->cart_data->shipping_method ) && $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $GLOBALS['ec_cart_data']->cart_data->email == '' ) {
				$rate = 0;

			} else {
				if ( $include_promotions && $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $promotion->has_free_shipping_promotion( $this->cart ) ) {
					$GLOBALS['ec_cart_data']->cart_data->shipping_method = 'promo_free';
					$GLOBALS['ec_cart_data']->save_session_to_db();
					$rate = 'FREE';
				}

				if ( 0 == $shippable_total ) {
					$rate = 0;
				} else {
					$lowest = 100000.00;
					$lowest_ship_method = 'ERROR';
					for ( $i=0; $i<count( $this->live_based ); $i++ ) {

						if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' && $GLOBALS['ec_cart_data']->cart_data->shipping_method == $this->live_based[ $i ][2] ) {
							$offer_rate_id = (string) $this->live_based[ $i ][2];
							if ( $this->live_based[ $i ][4] !== null && get_option( 'ec_option_live_override_always' ) ) {
								if ( $this->live_based[ $i ][4] == 0 ) {
									$rate = 'FREE';
								} else {
									$rate = $this->live_based[ $i ][4];
								}
							} else if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
								$rate = apply_filters( 'wp_easycart_live_shipping_free_rate', 'FREE' );
							} else {
								$rate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
								if ( $rate != 'ERROR' && $this->live_based[ $i ][4] !== null && !get_option( 'ec_option_live_override_always' ) ) {
									$rate = $this->live_based[ $i ][4];
								}
							}
						} else {
							if ( $this->live_based[ $i ][5] > 0 && $this->subtotal >= $this->live_based[ $i ][5] ) { // Shipping free at rate
								$subrate = apply_filters( 'wp_easycart_live_shipping_free_rate', 0 );
								$lowest = floatval( $subrate );
								$lowest_ship_method = $this->live_based[ $i ][2];
							} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] > 0 && get_option( 'ec_option_live_override_always' ) ) {
								$subrate = $this->live_based[ $i ][4];
							} else if ( $this->live_based[ $i ][4] !== null && $this->live_based[ $i ][4] == 0 && get_option( 'ec_option_live_override_always' ) ) {
								$subrate = 99999999;
							} else { 
								$subrate = $this->shipper->get_rate( $this->live_based[ $i ][3], $this->live_based[ $i ][0] );
							}
							if ( $subrate != 'ERROR' && $this->live_based[ $i ][4] !== null && ! get_option( 'ec_option_live_override_always' ) ) {
								$subrate = $this->live_based[ $i ][4];
							}
							if ( $subrate != 'ERROR' && floatval( $subrate ) < $lowest ) {
								$lowest = floatval( $subrate );
								$lowest_ship_method = $this->live_based[ $i ][2];
							}
						}
					}
					if ( $rate == 'ERROR' && $lowest_ship_method != 'ERROR' && $lowest < 100000.00 ) {
						$rate = $lowest;
						$offer_rate_id = (string) $lowest_ship_method;
					}
					/* 6.0.8: services set up and none priced. Settings › Shipping › At checkout chooses what follows ( live_rate_fallback() ):
					   the backup rate here, else 0 below, and the store stops the order ( ec_cartpage::live_rate_missing() ) or lets it through. */
					$this->live_rate_missing = ( 'ERROR' === $rate && ! empty( $this->live_based ) );
					if ( $this->live_rate_missing ) {
						$wpec_fallback = self::live_rate_fallback();
						if ( 'backup' === $wpec_fallback['mode'] ) {
							$rate          = $wpec_fallback['amount'];
							$offer_rate_id = 'backup';
						}
					}
					/* 6.0.2: a live rate gets its Offers shipping discount too ( only the display did ), for the row charged. */
					if ( null !== $offer_rate_id ) {
						$rate = $this->offer_rate( $rate, $offer_rate_id );
					}
				}
			}

		} else if ( $this->shipping_method == 'fraktjakt' ) {
			$i = 0;
			$selected_method = 0;
			if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' ) {
				$selected_method = $GLOBALS['ec_cart_data']->cart_data->shipping_method;
			}
			if ( $this->fraktjakt_shipping_options ) {
				$backup = 0.00;
				$frak_is_found = false;
				foreach ( $this->fraktjakt_shipping_options as $shipping_option ) {
					if ( ( ! $selected_method && $i == 0 ) || ( $selected_method == $shipping_option['id'] ) ) {
						$rate = $shipping_option['price'];
						$frak_is_found = true;
					} else if ( $i == 0 )
						$backup = $shipping_option['price'];

					$i++;
				}

				if ( ! $frak_is_found ) {
					$rate = $backup;
				}
			}
		}

		if ( 'FREE' == strtoupper( (string) $rate ) ) {
			if ( ( $this->shipping_method == 'price' || $this->shipping_method == 'weight' || $this->shipping_method == 'quantity' || $this->shipping_method == 'percentage' ) && $this->ship_express ) {
				return $this->express_price;
			} else {
				return 0;
			}
		} else {
			if ( 'ERROR' == $rate ) {
				$rate = 0;
			}
			$rate = floatval( $rate ) + floatval( $this->handling ) + floatval( $cart_handling );
			if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() && class_exists( 'ec_offer_integration' ) ) {
				if ( null === $offer_rate_id ) {
					$offer_rate_id = ( isset( $GLOBALS['ec_cart_data']->cart_data->shipping_method ) ) ? (string) $GLOBALS['ec_cart_data']->cart_data->shipping_method : '';
				}
				$rate = ec_offer_integration::apply_shipping_fee_waivers( $rate, $offer_rate_id, floatval( $this->handling ), floatval( $cart_handling ) ); /* 6.0.2: the charged row's id */
			}
			if ( $include_promotions ) {
				$discount = $promotion->get_shipping_discounts( $cart_subtotal, $rate, $this->shipping_promotion_text );
				$rate = floatval( $rate ) - floatval( $discount );
			}
			return $rate;
		}
	}

	/**
	 * Whether the last live price worked out had no carrier answer for any service ( 6.0.8, #841 ). Checkout charges 0 then, so the
	 * places that take an order ask this first ( ec_cartpage::live_rate_missing() ).
	 *
	 * @since 6.0.8
	 * @return bool
	 */
	public function live_rate_missing() {
		return (bool) $this->live_rate_missing;
	}

	/**
	 * What checkout does when the store charges live rates and no carrier prices any service for the address ( 6.0.8, #841;
	 * Settings › Shipping › At checkout ): stop ( the shopper is asked to check the address, ec_cartpage::live_rate_missing() ), backup
	 * ( a rate the store sets, offered as one choice ) or free ( the order goes through with no shipping charge, as before 6.0.8 ).
	 *
	 * @since 6.0.8
	 * @return array array( 'mode' => stop | backup | free, 'amount' => float, 'label' => string ).
	 */
	public static function live_rate_fallback() {
		$mode  = (string) get_option( 'ec_option_live_rate_missing', 'stop' );
		$label = trim( (string) get_option( 'ec_option_live_rate_backup_label', '' ) );
		$out   = array(
			'mode'   => in_array( $mode, array( 'stop', 'backup', 'free' ), true ) ? $mode : 'stop',
			'amount' => max( 0, (float) get_option( 'ec_option_live_rate_backup_rate', 0 ) ),
			'label'  => ( '' !== $label ) ? wp_easycart_language()->convert_text( $label ) : wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ),
		);
		/**
		 * What checkout does when no carrier prices any live service for the address.
		 *
		 * @since 6.0.8
		 * @param array $out array( 'mode' => stop | backup | free, 'amount' => the backup rate, 'label' => its name at checkout ).
		 */
		$out = (array) apply_filters( 'wp_easycart_live_rate_fallback', $out );
		return array(
			'mode'   => ( isset( $out['mode'] ) && in_array( $out['mode'], array( 'stop', 'backup', 'free' ), true ) ) ? $out['mode'] : 'stop',
			'amount' => isset( $out['amount'] ) ? max( 0, (float) $out['amount'] ) : 0.0,
			'label'  => isset( $out['label'] ) ? (string) $out['label'] : '',
		);
	}

	/**
	 * The backup rate as a live row ( code, name, id 'backup', no carrier, no fixed price, no free-over ).
	 *
	 * @param array $fallback live_rate_fallback().
	 * @return array
	 */
	private function backup_row( $fallback ) {
		return array( 'BACKUP', $fallback['label'], 'backup', '', null, 0 );
	}

	public function get_shipping_promotion_text() {
		$promotion = new ec_promotion();
		$rate = 0;
		$promotion->get_shipping_discounts( $this->subtotal, $rate, $this->shipping_promotion_text );
		return $this->shipping_promotion_text;
	}

	public function submit_fraktjakt_shipping_order() {
		$shipment_id = 0;
		$i = 0;
		$selected_method = 0;
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method != '' )
			$selected_method = $GLOBALS['ec_cart_data']->cart_data->shipping_method;

		foreach( $this->fraktjakt_shipping_options as $shipping_option ) {
			if ( $selected_method == $shipping_option['id'] ) {
				$shipment_id = $shipping_option['shipment_id'];
			}
		}

		return $this->fraktjakt->insert_shipping_order( $shipment_id, $GLOBALS['ec_cart_data']->cart_data->shipping_method );
	}

	public function validate_address( $destination_address, $destination_city, $destination_state, $destination_zip, $destination_country ) {
		if ( $this->shipping_method == 'live' ) {
			return $this->shipper->validate_address( $destination_address, $destination_city, $destination_state, $destination_zip, $destination_country );
		} else if ( $this->shipping_method == 'fraktjakt' ) {
			return $this->fraktjakt->validate_address( $destination_address, $destination_city, $destination_state, $destination_zip, $destination_country );
		} else {
			return true;
		}
	}

	public function skip_shipping_selection_page() {
		if ( $GLOBALS['ec_cart_data']->cart_data->shipping_method == '' && $this->shipping_method == 'live' ) {
			$lowest_method = $this->get_lowest_live_based_rate();
			$GLOBALS['ec_cart_data']->cart_data->shipping_method = $lowest_method;
		}
	}

	public function has_shipping_rates() {
		if ( $this->groups_only() ) {
			return 1; /* 6.0.2: partner shipping, or a note about it, shows in the totals */
		}
		if ( $this->shipping_method == 'price' ) {
			return count( $this->price_based );
		} else if ( $this->shipping_method == 'weight' ) {
			return count( $this->weight_based );
		} else if ( $this->shipping_method == 'method' ) {
			return count( $this->method_based );
		} else if ( $this->shipping_method == 'quantity' ) {
			return count( $this->quantity_based );
		} else if ( $this->shipping_method == 'percentage' ) {
			return count( $this->percentage_based );
		} else if ( $this->shipping_method == 'live' ) {
			return count( $this->live_based );
		} else if ( $this->shipping_method == 'fraktjakt' ) {
			return true;
		}
	}

	public function is_valid_shipping_method( $method_id ) {
		$shipping_rate_data = $this->get_shipping_rate_data( '', '' );
		if ( is_array( $shipping_rate_data ) && count( $shipping_rate_data ) > 0 ) {
			foreach ( $shipping_rate_data as $shipping_rate_item ) {
				if ( $shipping_rate_item->id == $method_id ) {
					return true;
				}
			}
		}
		return false;
	}
}
