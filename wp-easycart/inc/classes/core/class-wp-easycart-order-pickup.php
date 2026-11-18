<?php
/**
 * An order's pickup ( 6.0.8, the restaurant orders plan's 0b ): how the customer collects it ( a restaurant order, preorder items or
 * Free Local Pickup ), where ( the pickup location ) and when ( the time, ASAP ), for every place that shows an order.
 *
 * Before 6.0.8 the location showed only on a preorder order's confirmation page and My Account page: a restaurant or local pickup
 * order never named it, nor did the receipt, its store copy, the packing slip, the invoice PDF or the printable receipt, and an
 * ASAP order read like one scheduled for a time. The pickup kind helpers lived with the admin's orders screen, so nothing outside
 * wp-admin could tell a local pickup order from a shipped one.
 *
 * @package wp-easycart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_local_pickup_labels' ) ) {
	/**
	 * The shipping method text an order carries when the shopper chose Free Local Pickup.
	 *
	 * Checkout stores only the label ( cart_estimate_shipping_free, "Free Local Pickup" by default ) in
	 * ec_order.shipping_method, in whatever language the shopper was using, so every installed language's
	 * wording counts, plus the English default. Stores that renamed the label after taking orders can add the
	 * old wording through the filter. Keys are lower case, tags stripped, entities decoded.
	 *
	 * @since 6.0.1
	 * @return array label => true
	 */
	function wp_easycart_local_pickup_labels() {
		static $labels = null;
		if ( null !== $labels ) {
			return $labels;
		}
		$texts = array( 'Free Local Pickup' );
		if ( function_exists( 'wp_easycart_language' ) ) {
			$data = wp_easycart_language()->get_language_data();
			if ( is_object( $data ) ) {
				foreach ( get_object_vars( $data ) as $language ) {
					if ( isset( $language->options->cart_estimate_shipping->options->cart_estimate_shipping_free->value ) ) {
						$texts[] = (string) $language->options->cart_estimate_shipping->options->cart_estimate_shipping_free->value;
					}
				}
			}
		}
		$texts  = (array) apply_filters( 'wp_easycart_local_pickup_labels', $texts );
		$labels = array();
		foreach ( $texts as $text ) {
			$key = wp_easycart_local_pickup_key( $text );
			if ( '' !== $key ) {
				$labels[ $key ] = true;
			}
		}
		return $labels;
	}
}

if ( ! function_exists( 'wp_easycart_local_pickup_key' ) ) {
	/**
	 * A shipping method label reduced to what wp_easycart_local_pickup_labels() compares.
	 *
	 * @since 6.0.1
	 * @param string $text Label as stored or as written in a language file.
	 * @return string
	 */
	function wp_easycart_local_pickup_key( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( wp_unslash( (string) $text ) ), ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}

if ( ! function_exists( 'wp_easycart_order_is_local_pickup' ) ) {
	/**
	 * Did the shopper choose Free Local Pickup for this order? Such an order is collected, not shipped: it is
	 * fulfilled by marking it Order Picked Up, with no carrier, tracking number or shipped email.
	 *
	 * @since 6.0.1
	 * @param object|array $order An ec_order row, or anything with a shipping_method.
	 * @return bool
	 */
	function wp_easycart_order_is_local_pickup( $order ) {
		$method = '';
		if ( is_object( $order ) && isset( $order->shipping_method ) ) {
			$method = $order->shipping_method;
		} else if ( is_array( $order ) && isset( $order['shipping_method'] ) ) {
			$method = $order['shipping_method'];
		}
		$key     = wp_easycart_local_pickup_key( $method );
		$labels  = wp_easycart_local_pickup_labels();
		$is_pick = '' !== $key && isset( $labels[ $key ] );
		return (bool) apply_filters( 'wp_easycart_order_is_local_pickup', $is_pick, $order );
	}
}

if ( ! function_exists( 'wp_easycart_order_pickup_kind' ) ) {
	/**
	 * How the customer gets this order when they collect it: a restaurant order, preorder items ( picked up on the date
	 * chosen at checkout ) or Free Local Pickup; '' when it ships. The order screen and the orders list offer Mark picked up
	 * for all three, never the shipping flow. wp_easycart_order_is_local_pickup() still answers Free Local Pickup alone
	 * ( packages and document rules read it ).
	 *
	 * @since 6.0.2 bug round 14
	 * @param object|array $order An ec_order row ( includes_restaurant_type, includes_preorder_items, shipping_method ).
	 * @return string restaurant | preorder | local | ''.
	 */
	function wp_easycart_order_pickup_kind( $order ) {
		$row  = is_array( $order ) ? (object) $order : $order;
		$kind = '';
		if ( is_object( $row ) && ! empty( $row->includes_restaurant_type ) ) {
			$kind = 'restaurant';
		} elseif ( is_object( $row ) && ! empty( $row->includes_preorder_items ) ) {
			$kind = 'preorder';
		} elseif ( wp_easycart_order_is_local_pickup( $order ) ) {
			$kind = 'local';
		}
		/**
		 * How the customer gets an order they collect.
		 *
		 * @since 6.0.2
		 * @param string       $kind  restaurant | preorder | local | '' ( shipped ).
		 * @param object|array $order The order.
		 */
		$kind = (string) apply_filters( 'wp_easycart_order_pickup_kind', $kind, $order );
		return in_array( $kind, array( 'restaurant', 'preorder', 'local' ), true ) ? $kind : '';
	}
}

if ( ! function_exists( 'wp_easycart_order_is_pickup' ) ) {
	/**
	 * Is this order collected by the customer ( a restaurant order, preorder items or Free Local Pickup ) rather than
	 * shipped? See wp_easycart_order_pickup_kind().
	 *
	 * @since 6.0.2 bug round 14
	 * @param object|array $order An ec_order row.
	 * @return bool
	 */
	function wp_easycart_order_is_pickup( $order ) {
		return '' !== wp_easycart_order_pickup_kind( $order );
	}
}


if ( ! class_exists( 'wp_easycart_order_pickup' ) ) :

	/**
	 * Where and when an order is collected.
	 */
	class wp_easycart_order_pickup {

		/**
		 * An order as a row: an ec_orderdisplay, an ec_order row, an array, or an order id.
		 *
		 * @param mixed $order The order.
		 * @return object|null
		 */
		public static function row( $order ) {
			if ( is_numeric( $order ) ) {
				global $wpdb;
				return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order WHERE order_id = %d', (int) $order ) );
			}
			if ( is_array( $order ) ) {
				return (object) $order;
			}
			return is_object( $order ) ? $order : null;
		}

		/**
		 * How the customer collects the order: restaurant | preorder | local | '' ( shipped ).
		 *
		 * @param mixed $order The order.
		 * @return string
		 */
		public static function kind( $order ) {
			$row = self::row( $order );
			return $row ? wp_easycart_order_pickup_kind( $row ) : '';
		}

		/**
		 * The order's pickup location row, or null ( none, or one deleted since ).
		 *
		 * @param mixed $order The order.
		 * @return object|null
		 */
		public static function location( $order ) {
			$row = self::row( $order );
			$id  = ( $row && isset( $row->location_id ) ) ? (int) $row->location_id : 0;
			if ( $id <= 0 ) {
				return null;
			}
			if ( class_exists( 'wp_easycart_locations' ) ) {
				return wp_easycart_locations::get( $id );
			}
			global $wpdb;
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_location WHERE location_id = %d', $id ) );
		}

		/**
		 * A location's address on one line ( the parts it has, joined with commas ).
		 *
		 * @param object|null $location An ec_location row.
		 * @return string Plain text.
		 */
		public static function address_text( $location ) {
			if ( ! is_object( $location ) ) {
				return '';
			}
			$get   = function ( $key ) use ( $location ) {
				return isset( $location->{$key} ) ? trim( (string) $location->{$key} ) : '';
			};
			$parts = array_filter(
				array(
					trim( $get( 'address_line_1' ) . ' ' . $get( 'address_line_2' ) ),
					trim( $get( 'city' ) . ' ' . $get( 'state' ) ),
					$get( 'zip' ),
					$get( 'country' ),
				),
				'strlen'
			);
			/** This filter is documented in design/layout/base-responsive-v3/ec_cart_success.php ( a location's address ). */
			return (string) apply_filters( 'wp_easycart_location_address', implode( ', ', $parts ), $location );
		}

		/**
		 * Where the order is collected, in a line: "Pickup at Easton · 4120 Easton Way, Columbus OH, 43219 · (614) 555-0100"; '' for a
		 * shipped order or one with no location.
		 *
		 * @param mixed $order The order.
		 * @return string Plain text.
		 */
		public static function location_text( $order ) {
			$row      = self::row( $order );
			$location = $row ? self::location( $row ) : null; /* first: the kind may read every language's Local Pickup wording */
			if ( ! $location || '' === self::kind( $row ) ) {
				return '';
			}
			$text  = str_replace( '[location]', (string) $location->location_label, self::words( 'cart_payment_information', 'pickup_location_at', 'Pickup at [location]' ) );
			$phone = isset( $location->phone ) ? trim( (string) $location->phone ) : '';
			/**
			 * The line that says where an order is collected.
			 *
			 * @since 6.0.8
			 * @param string $line     Plain text.
			 * @param object $location The ec_location row.
			 * @param object $row      The order.
			 */
			return (string) apply_filters( 'wp_easycart_order_pickup_location_text', implode( ' · ', array_filter( array( $text, self::address_text( $location ), $phone ), 'strlen' ) ), $location, $row );
		}

		/**
		 * The restaurant pickup time as text, followed by "( ASAP )" when the customer asked for it as soon as possible ( the time is
		 * then the one promised ); '' when the order keeps none.
		 *
		 * @param mixed  $order  The order.
		 * @param string $format A date() format.
		 * @return string Plain text.
		 */
		public static function time_text( $order, $format ) {
			$row  = self::row( $order );
			$text = ( $row && isset( $row->pickup_time ) && class_exists( 'wp_easycart_pickup' ) ) ? wp_easycart_pickup::text( $row->pickup_time, $format ) : '';
			if ( '' !== $text && ! empty( $row->pickup_asap ) && ! empty( $row->includes_restaurant_type ) ) {
				$text .= ' ( ' . self::words( 'cart_onepage', 'pickup_asap', 'ASAP' ) . ' )';
			}
			return $text;
		}

		/**
		 * Where a pickup order stands for its customer ( 6.0.8, Matt: My Account still said "you may pick it up at …" after the order was
		 * picked up ): picked_up | ready | preparing | waiting | closed ( refunded or cancelled ); '' for a shipped order, or one whose stage
		 * says nothing more than its pickup time ( an order not placed yet, a store without the kitchen's records ).
		 *
		 * @since 6.0.8
		 * @param mixed $order The order ( an id reads it with its status's is_approved ).
		 * @return string
		 */
		public static function customer_stage( $order ) {
			if ( ! class_exists( 'wp_easycart_order_kitchen' ) ) {
				return '';
			}
			$row = ( is_numeric( $order ) && class_exists( 'wp_easycart_pickup_arrival' ) ) ? wp_easycart_pickup_arrival::order( (int) $order ) : self::row( $order );
			if ( ! $row || ! isset( $row->orderstatus_id ) || '' === self::kind( $row ) ) {
				return '';
			}
			if ( in_array( (int) $row->orderstatus_id, array( 16, 19 ), true ) ) {
				return 'closed';
			}
			$stage = wp_easycart_order_kitchen::stage( $row );
			$stage = 'new' === $stage ? 'waiting' : $stage;
			$stage = in_array( $stage, array( 'picked_up', 'ready', 'preparing', 'waiting' ), true ) ? $stage : '';
			/**
			 * Where a pickup order stands for its customer, as the order confirmation page and My Account show it.
			 *
			 * @since 6.0.8
			 * @param string $stage picked_up | ready | preparing | waiting | closed | ''.
			 * @param object $row   The order.
			 */
			return (string) apply_filters( 'wp_easycart_order_pickup_customer_stage', $stage, $row );
		}

		/**
		 * The line the order confirmation page and My Account show for a stage that replaces the pickup time ( picked up, ready,
		 * refunded or cancelled ) or comes before it ( being made ); '' for the others. The words are I'm here's ( documents section ).
		 *
		 * @since 6.0.8
		 * @param string $stage customer_stage().
		 * @return string HTML.
		 */
		public static function stage_notice_html( $stage ) {
			$keys = array(
				'picked_up' => array( 'pickup_here_done', 'This order was picked up. Enjoy!', 'ec_cart_success' ),
				'ready'     => array( 'pickup_here_ready', 'Your order is ready.', 'ec_cart_success' ),
				'preparing' => array( 'pickup_here_making', 'We’re making your order.', 'ec_cart_notice_row' ),
				'closed'    => array( 'pickup_here_closed', 'This order can’t be picked up.', 'ec_cart_notice_row' ),
			);
			if ( ! isset( $keys[ $stage ] ) ) {
				return '';
			}
			$text = class_exists( 'wp_easycart_pickup_arrival' ) ? wp_easycart_pickup_arrival::text( $keys[ $stage ][0] ) : esc_html( $keys[ $stage ][1] );
			return '<div class="' . esc_attr( $keys[ $stage ][2] ) . ' ec_order_pickup_stage is-' . esc_attr( str_replace( '_', '-', $stage ) ) . '" role="status">' . $text . '</div>';
		}

		/**
		 * Does a stage take the place of the pickup time's line ( picked up, ready, refunded or cancelled )?
		 *
		 * @since 6.0.8
		 * @param string $stage customer_stage().
		 * @return bool
		 */
		public static function stage_replaces_time( $stage ) {
			return in_array( $stage, array( 'picked_up', 'ready', 'closed' ), true );
		}

		/**
		 * The order's pickup for the records ( wp_easycart_records::pickup() ) and the admin: kind, when, ASAP and the location.
		 *
		 * @param mixed $order The order.
		 * @return array|null kind, at ( ISO 8601 in the store's time zone, or null ), accepted_at, ready_at ( ISO 8601 UTC, or null; 6.0.8 ),
		 *                    asap, location_id, location ( id, name, address,
		 *                    phone, email ) or null; null for a shipped order.
		 */
		public static function details( $order ) {
			$row  = self::row( $order );
			$kind = self::kind( $row );
			if ( '' === $kind ) {
				return null;
			}
			$value = '';
			if ( 'restaurant' === $kind ) {
				$value = isset( $row->pickup_time ) ? (string) $row->pickup_time : '';
			} elseif ( 'preorder' === $kind ) {
				$value = isset( $row->pickup_date ) ? (string) $row->pickup_date : '';
			}
			$at = null;
			if ( preg_match( '/^(\d{4})-\d{2}-\d{2}/', trim( $value ), $match ) && (int) $match[1] >= 2000 ) {
				try {
					$date = new DateTime( trim( $value ), function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
					$at   = $date->format( 'c' );
				} catch ( Exception $e ) {
					$at = null;
				}
			}
			$location = self::location( $row );
			/* 6.0.8: when the kitchen accepted it and marked it ready ( the order board ), ISO 8601 UTC or null. */
			$kitchen = array(
				'accepted' => ( class_exists( 'wp_easycart_order_kitchen' ) && isset( $row->accepted_at ) ) ? wp_easycart_order_kitchen::utc( $row->accepted_at ) : 0,
				'ready'    => ( class_exists( 'wp_easycart_order_kitchen' ) && isset( $row->ready_at ) ) ? wp_easycart_order_kitchen::utc( $row->ready_at ) : 0,
			);
			return array(
				'kind'        => $kind,
				'at'          => $at,
				'accepted_at' => $kitchen['accepted'] > 0 ? gmdate( 'c', $kitchen['accepted'] ) : null,
				'ready_at'    => $kitchen['ready'] > 0 ? gmdate( 'c', $kitchen['ready'] ) : null,
				/* 6.0.8 ( 4b ): when the customer said they are here, and where they said they are. */
				'arrived_at'  => ( class_exists( 'wp_easycart_order_kitchen' ) && isset( $row->arrived_at ) && wp_easycart_order_kitchen::utc( $row->arrived_at ) > 0 ) ? gmdate( 'c', wp_easycart_order_kitchen::utc( $row->arrived_at ) ) : null,
				'arrival'     => isset( $row->arrival_note ) ? (string) $row->arrival_note : '',
				'asap'        => 'restaurant' === $kind && 1 === (int) ( isset( $row->pickup_asap ) ? $row->pickup_asap : 0 ),
				'location_id' => isset( $row->location_id ) ? (int) $row->location_id : 0,
				'location'    => $location ? array(
					'id'      => (int) $location->location_id,
					'name'    => (string) $location->location_label,
					'address' => self::address_text( $location ),
					'phone'   => isset( $location->phone ) ? (string) $location->phone : '',
					'email'   => isset( $location->email ) ? (string) $location->email : '',
				) : null,
			);
		}

		/**
		 * The store's copy of a pickup order's receipt as the location's staff should get it ( 6.0.8, the restaurant orders plan's 1d, D5 ):
		 * a subject that leads with where and when ( "New pickup order #1046 · Easton · ASAP 6:56 pm" ), to the location's own alert
		 * addresses and the store's list ( unless the location keeps its orders to its own addresses ). An order that ships, one with no
		 * location, or a store without locations keeps the receipt's subject and the store's list, as before.
		 *
		 * @since 6.0.8
		 * @param mixed  $order  The order ( ec_orderdisplay, row or id ).
		 * @param string $title  The store copy's subject so far.
		 * @param string $emails The store's addresses so far ( ec_option_bcc_email_addresses ).
		 * @return array title, emails.
		 */
		public static function staff_copy( $order, $title, $emails ) {
			$out = array( (string) $title, (string) $emails );
			if ( ! class_exists( 'wp_easycart_locations' ) || ! wp_easycart_locations::enabled() ) {
				return $out;
			}
			$row      = self::row( $order );
			$kind     = self::kind( $row );
			$location = ( '' !== $kind ) ? self::location( $row ) : null;
			if ( ! $location ) {
				return $out;
			}
			$format = (string) get_option( 'time_format' );
			$format = '' !== $format ? $format : 'g:i a';
			$when   = '';
			if ( 'restaurant' === $kind ) {
				$when = self::time_text( $row, $format );
				$day  = class_exists( 'wp_easycart_pickup' ) ? wp_easycart_pickup::text( isset( $row->pickup_time ) ? $row->pickup_time : '', 'Y-m-d' ) : '';
				if ( '' !== $day && class_exists( 'wp_easycart_pickup' ) && wp_easycart_pickup::now()->format( 'Y-m-d' ) !== $day ) {
					$when = wp_easycart_pickup::text( $row->pickup_time, 'D M j' ) . ' ' . $when;
				}
				if ( ! empty( $row->pickup_asap ) ) {
					/* translators: %s: pickup time */
					$when = sprintf( __( 'ASAP %s', 'wp-easycart' ), preg_replace( '/\s*\(\s*[^)]*\)\s*$/', '', $when ) );
				}
			} elseif ( 'preorder' === $kind && class_exists( 'wp_easycart_pickup' ) ) {
				$when = wp_easycart_pickup::text( isset( $row->pickup_date ) ? $row->pickup_date : '', 'D M j ' . $format );
			}
			$parts = array(
				/* translators: %s: order number */
				sprintf( __( 'New pickup order #%s', 'wp-easycart' ), (int) $row->order_id ),
				wp_strip_all_tags( wp_unslash( (string) $location->location_label ) ),
			);
			if ( '' !== trim( $when ) ) {
				$parts[] = trim( $when );
			}
			$title = implode( ' · ', $parts );
			$list  = wp_easycart_locations::alert_emails( $location );
			if ( ! wp_easycart_locations::alert_only( $location ) && '' !== trim( (string) $emails ) ) {
				$list = array_merge( $list, preg_split( '/\s*,\s*/', trim( (string) $emails ) ) );
			}
			$seen  = array();
			$clean = array();
			foreach ( $list as $email ) {
				$key = strtolower( trim( (string) $email ) );
				if ( '' !== $key && ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$clean[]      = trim( (string) $email );
				}
			}
			/**
			 * The store copy of a pickup order's receipt: its subject and who gets it.
			 *
			 * @since 6.0.8
			 * @param array  $copy     title, emails ( comma separated ).
			 * @param object $row      The ec_order row.
			 * @param object $location The ec_location row.
			 */
			return (array) apply_filters( 'wp_easycart_order_staff_copy', array( $title, implode( ', ', $clean ) ), $row, $location );
		}

		/**
		 * A storefront phrase as plain words, else its English.
		 *
		 * @param string $section  Language section.
		 * @param string $key      Key.
		 * @param string $fallback English.
		 * @return string
		 */
		private static function words( $section, $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( $section, $key ) : '';
			return ( is_string( $text ) && '' !== trim( $text ) ) ? html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) : $fallback;
		}
	}

endif;
