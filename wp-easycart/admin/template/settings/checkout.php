<?php
/**
 * Settings › Checkout ( V2 declaration ).
 *
 * Replaces the classic Settings › Checkout page ( cart settings, checkout form,
 * payment page, order statuses, stock control, schedule ) plus the abandoned
 * cart delay that lived under Additional Settings. PRO rows ( secondary email,
 * one-page checkout, abandoned cart, order text notifications ) are declared
 * here and render locked until PRO is licensed; PRO attaches its behavior in
 * wp-easycart-pro/admin/template/settings/checkout.php.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ecst_checkout_render_fields_link' ) ) {
	/** 6.0.2: where the store's own checkout questions are added ( Settings › Checkout fields ). */
	function ecst_checkout_render_fields_link() {
		$url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout-fields' ) : '';
		echo '<p class="ecst-moved">' . esc_html__( 'Need to ask something else, such as a delivery date, a tax ID or how the shopper heard about you? Add your own questions on Settings › Checkout fields.', 'wp-easycart' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Checkout fields', 'wp-easycart' ) . ' &rarr;</a></p>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_onepage_warning' ) ) {
	/**
	 * One-page checkout switched on while the store takes a payment method it cannot handle yet: the store keeps the
	 * classic checkout ( wp_easycart_onepage_incompatible() ), and this says so.
	 *
	 * @since 6.0.2
	 * @param mixed $value New value.
	 * @return string Warning, or ''.
	 */
	function wp_easycart_settings_onepage_warning( $value ) {
		$names = ( $value && function_exists( 'wp_easycart_onepage_incompatible' ) ) ? wp_easycart_onepage_incompatible() : array();
		if ( ! $names ) {
			return '';
		}
		/* translators: %s: payment method names. */
		return sprintf( __( '%s cannot take payments on the one-page checkout yet, so your store keeps the classic checkout until you use another payment method.', 'wp-easycart' ), implode( ', ', $names ) );
	}
}

if ( ! function_exists( 'wp_easycart_settings_subscription_short_warning' ) ) {
	/**
	 * 6.0.5: the short subscription checkout switched on while a tax service works out the tax from the street address: subscription pages
	 * keep the full billing address ( wp_easycart_subscription_short::blocker() ), and this says so as the switch is saved.
	 *
	 * @since 6.0.5
	 * @param mixed $value New value.
	 * @return string Warning, or ''.
	 */
	function wp_easycart_settings_subscription_short_warning( $value ) {
		if ( ! $value || ! class_exists( 'wp_easycart_subscription_short' ) || ! method_exists( 'wp_easycart_subscription_short', 'blocker_text' ) ) {
			return '';
		}
		return wp_easycart_subscription_short::blocker_text();
	}
}

if ( ! function_exists( 'wp_easycart_settings_render_subscription_short_status' ) ) {
	/**
	 * 6.0.5: under the short subscription checkout switch, why subscription pages still ask for the full billing address ( a tax
	 * service that needs the street ), with the way to Settings › Taxes; nothing while the short form is in use.
	 *
	 * @since 6.0.5
	 * @param array $field Field declaration.
	 * @param array $page  Page declaration.
	 * @return void
	 */
	function wp_easycart_settings_render_subscription_short_status( $field, $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
		$text = wp_easycart_settings_subscription_short_warning( true );
		if ( '' === $text ) {
			return;
		}
		$url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ) : '';
		if ( class_exists( 'wp_easycart_admin' ) && method_exists( 'wp_easycart_admin', 'notice_html' ) ) {
			echo wp_easycart_admin::notice_html( 'warning', $text, array( 'dismissible' => false, 'actions' => array( array( 'label' => __( 'Open Taxes', 'wp-easycart' ), 'url' => $url ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes its parts.
			return;
		}
		echo '<p class="ecst-row-msg is-warn">' . esc_html( $text ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Taxes', 'wp-easycart' ) . '</a></p>';
	}
}

if ( ! function_exists( 'wp_easycart_settings_render_kitchen_display_link' ) ) {
	/**
	 * 6.0.8: under Use a kitchen display while it is on: where the display is ( Orders › Kitchen display ) and the address for a tablet,
	 * then ( 6.0.9 ) what WP EasyCart PRO adds ( action wp_easycart_admin_kitchen_display_row: setting up cloud kitchen printers for a store without
	 * pickup locations, or where each location sets up its own ).
	 *
	 * @param array $field Field.
	 * @param array $page  Page.
	 */
	function wp_easycart_settings_render_kitchen_display_link( $field, $page = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- settings render callable signature.
		if ( ! function_exists( 'admin_url' ) ) {
			return;
		}
		$url     = admin_url( 'admin.php?page=wp-easycart-orders&subpage=board' );
		$kitchen = add_query_arg( 'kitchen', '1', $url );
		echo '<p class="ecst-row-desc">' . esc_html__( 'It’s under Orders › Kitchen display. On a kitchen tablet, open it in kitchen mode: the screen stays awake and wp-admin’s menus are hidden.', 'wp-easycart' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the kitchen display', 'wp-easycart' ) . '</a> · <a href="' . esc_url( $kitchen ) . '">' . esc_html__( 'Kitchen mode', 'wp-easycart' ) . '</a></p>';
		/**
		 * More under Use a kitchen display ( WP EasyCart PRO: cloud kitchen printers ).
		 *
		 * @since 6.0.9
		 */
		do_action( 'wp_easycart_admin_kitchen_display_row' );
	}
}

if ( ! function_exists( 'ecv2_checkout_link_target_label' ) ) {
	/**
	 * Title and type hint for a page or post a legal link points at.
	 *
	 * @since 6.0.0
	 * @return array( label, hint )
	 */
	function ecv2_checkout_link_target_label( $post ) {
		$title = function_exists( 'get_the_title' ) ? trim( (string) get_the_title( $post ) ) : '';
		if ( '' === $title ) {
			/* translators: %d: post id */
			$title = sprintf( __( '(no title) #%d', 'wp-easycart' ), (int) $post->ID );
		}
		$type = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post->post_type ) : null;
		$hint = ( $type && isset( $type->labels->singular_name ) ) ? (string) $type->labels->singular_name : (string) $post->post_type;
		if ( 'publish' !== $post->post_status ) {
			/* translators: %s: post status such as draft */
			$hint = sprintf( __( 'not published (%s)', 'wp-easycart' ), $post->post_status );
		}
		return array( $title, $hint );
	}
}

if ( ! function_exists( 'ecv2_checkout_search_link_targets' ) ) {
	/**
	 * 'search_callback' for the terms and privacy page pickers: published pages and
	 * posts whose title or content matches, twenty at a time. The row value is the
	 * permalink, because the option stores a URL ( the storefront links straight to it ),
	 * and the picker writes that permalink into the URL field.
	 *
	 * @since 6.0.0
	 * @return array rows of value ( permalink ) / label / hint
	 */
	function ecv2_checkout_search_link_targets( $term, $field, $limit ) {
		if ( ! class_exists( 'WP_Query' ) || ! function_exists( 'get_permalink' ) ) {
			return array();
		}
		$term = trim( (string) $term );
		$args = array(
			'post_type'              => array( 'page', 'post' ),
			'post_status'            => 'publish',
			'posts_per_page'         => 20,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'orderby'                => ( '' === $term ) ? 'modified' : 'relevance',
			'order'                  => 'DESC',
		);
		if ( '' !== $term ) {
			$args['s'] = $term;
		}
		$query = new WP_Query( $args );
		$ids   = is_array( $query->posts ) ? array_map( 'intval', $query->posts ) : array();
		if ( empty( $ids ) ) {
			return array();
		}
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, false );
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$url  = $post ? (string) get_permalink( $post ) : '';
			if ( ! $post || '' === $url ) {
				continue;
			}
			$label  = ecv2_checkout_link_target_label( $post );
			$rows[] = array( 'value' => $url, 'label' => $label[0], 'hint' => $label[1] );
		}
		return $rows;
	}
}

if ( ! function_exists( 'ecv2_checkout_lookup_link_targets' ) ) {
	/**
	 * 'validate_callback' for the terms and privacy page pickers: the page or post a
	 * stored URL resolves to on this site ( url_to_postid ), so the chip beside the URL
	 * can name it. An external or unresolvable URL returns nothing and shows no chip.
	 *
	 * @since 6.0.0
	 * @return array rows of value ( the URL as given ) / label / hint
	 */
	function ecv2_checkout_lookup_link_targets( $values, $field ) {
		if ( ! function_exists( 'url_to_postid' ) || ! function_exists( 'get_post' ) ) {
			return array();
		}
		$rows = array();
		foreach ( (array) $values as $value ) {
			$url = trim( (string) $value );
			if ( '' === $url ) {
				continue;
			}
			$id = (int) url_to_postid( $url );
			if ( $id <= 0 ) {
				continue;
			}
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$label  = ecv2_checkout_link_target_label( $post );
			$rows[] = array( 'value' => $url, 'label' => $label[0], 'hint' => $label[1] );
		}
		return $rows;
	}
}

if ( ! function_exists( 'wp_easycart_settings_checkout_country_options' ) ) {
	/**
	 * iso2 => name for the country rows. An 'options' callable, so the table is read
	 * only when the Checkout page renders or one of those rows saves, never when the
	 * declarations are loaded for search or another page. Read straight from the table
	 * so the declaration does not depend on wp_easycart_admin()->init_shipping_data();
	 * empty outside WordPress ( migration map generator ).
	 *
	 * @since 6.0.0
	 */
	function wp_easycart_settings_checkout_country_options() {
		static $countries = null;
		if ( null !== $countries ) {
			return $countries;
		}
		$countries = array();
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'get_results' ) ) {
			$rows = $GLOBALS['wpdb']->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country ORDER BY sort_order ASC, name_cnt ASC' );
			foreach ( (array) $rows as $row ) {
				$countries[ (string) $row->iso2_cnt ] = (string) $row->name_cnt;
			}
		}
		return $countries;
	}
}

if ( ! function_exists( 'wp_easycart_settings_checkout_next_order_id' ) ) {
	/**
	 * Live AUTO_INCREMENT of ec_order: the 'current' value of the next-order-number row
	 * ( it is not an option ). Read when that row renders or saves. 0 when unavailable.
	 *
	 * @since 6.0.0
	 */
	function wp_easycart_settings_checkout_next_order_id() {
		static $next = null;
		if ( null !== $next ) {
			return $next;
		}
		$next = 0;
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'get_var' ) ) {
			$next = (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT `AUTO_INCREMENT` FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', $GLOBALS['wpdb']->dbname, 'ec_order' ) );
		}
		return $next;
	}
}

$wp_easycart_checkout_minutes = array();
foreach ( array( 5, 10, 15, 20, 30, 60 ) as $wp_easycart_checkout_minute ) {
	/* translators: %d: number of minutes. */
	$wp_easycart_checkout_minutes[ (string) $wp_easycart_checkout_minute ] = sprintf( __( '%d minutes', 'wp-easycart' ), $wp_easycart_checkout_minute );
}
$wp_easycart_checkout_prep_times = array();
for ( $wp_easycart_checkout_minute = 5; $wp_easycart_checkout_minute <= 90; $wp_easycart_checkout_minute += 5 ) {
	/* translators: %d: number of minutes. */
	$wp_easycart_checkout_prep_times[ (string) $wp_easycart_checkout_minute ] = sprintf( __( '%d minutes', 'wp-easycart' ), $wp_easycart_checkout_minute );
}

/* 6.0.4: the migration map's entry for the withdrawal button's rows ( new, no classic setting before them ). */
$ecst_withdrawal_legacy = array(
	'page'    => 'checkout',
	'section' => 'Withdrawal button',
	'label'   => 'New in 6.0.4',
);

return array(
	'slug'        => 'checkout',
	'title'       => __( 'Checkout', 'wp-easycart' ),
	'description' => __( 'What shoppers see in the cart, what the checkout form asks for, order numbers and statuses, the EU withdrawal button, stock alerts and pickup scheduling.', 'wp-easycart' ),
	'group'       => 'cart-checkout',
	'order'       => 10,
	'icon'        => 'cart',
	'docs'        => array( 'settings', 'checkout', 'settings' ),
	'legacy'      => array( 'checkout' ),
	'upsell'      => 'default',
	'sections'    => array(

		'cart' => array(
			'title'  => __( 'Cart page', 'wp-easycart' ),
			'hint'   => __( 'What shoppers can do before they start checkout', 'wp-easycart' ),
			'fields' => array(
				'ec_option_use_estimate_shipping' => array(
					'type'     => 'toggle',
					'label'    => __( 'Shipping estimator', 'wp-easycart' ),
					'desc'     => __( 'Adds a box to the cart page where shoppers can estimate shipping before they check out.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'estimate', 'shipping calculator', 'postage', 'delivery' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Estimate Shipping' ),
				),
				'ec_option_estimate_shipping_zip' => array(
					'type'     => 'toggle',
					'label'    => __( 'Estimator asks for a postal code', 'wp-easycart' ),
					'desc'     => __( 'The estimate uses the shopper’s ZIP or postal code, which most carriers need for an accurate rate.', 'wp-easycart' ),
					'default'  => 1,
					'parent'   => 'ec_option_use_estimate_shipping',
					'keywords' => array( 'zip', 'postcode', 'estimate' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Estimate Shipping: Enable Postal Code' ),
				),
				'ec_option_estimate_shipping_country' => array(
					'type'     => 'toggle',
					'label'    => __( 'Estimator asks for a country', 'wp-easycart' ),
					'desc'     => __( 'Shoppers pick their country so international rates can be estimated.', 'wp-easycart' ),
					'default'  => 1,
					'parent'   => 'ec_option_use_estimate_shipping',
					'keywords' => array( 'country', 'international', 'estimate' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Estimate Shipping: Enable Country' ),
				),
				'ec_option_show_coupons' => array(
					'type'     => 'toggle',
					'label'    => __( 'Coupon code box', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can enter a coupon code on the cart page.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'promo code', 'discount', 'voucher' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Coupons' ),
				),
				'ec_option_show_coupon_message' => array(
					'type'     => 'toggle',
					'label'    => __( 'Show the coupon’s message instead of its code', 'wp-easycart' ),
					'desc'     => __( 'After checkout, receipts and order details display the message text saved with the coupon rather than the code the shopper typed.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'keywords' => array( 'promo message', 'receipt', 'coupon display' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Coupon Display: Message' ),
				),
				'ec_option_show_discount_codes' => array(
					'type'     => 'toggle',
					'label'    => __( 'Show discount codes on receipts and documents', 'wp-easycart' ),
					'desc'     => __( 'Receipts, invoices, order emails, the order confirmation and My Account print the code beside its discount. Turn it off to show the discount alone, so a private code is never printed.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'coupon code', 'promo code', 'offer code', 'receipt', 'invoice', 'hide code', 'private code' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Discount codes on documents ( 6.0.5 )' ),
				),
				'ec_option_show_giftcards' => array(
					'type'     => 'toggle',
					'label'    => __( 'Gift card box', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can redeem a gift card on the cart page.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'gift certificate', 'redeem', 'voucher' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Gift Cards' ),
				),
				'ec_option_gift_card_shipping_allowed' => array(
					'type'     => 'toggle',
					'label'    => __( 'Gift cards cover the grand total', 'wp-easycart' ),
					'desc'     => __( 'A gift card pays like any other payment: shipping, tax, fees and tips as well as the products. Off, it pays for the products only.', 'wp-easycart' ),
					'default'  => 1,
					'parent'   => 'ec_option_show_giftcards',
					'keywords' => array( 'gift card shipping', 'gift card tax', 'gift card fees', 'gift card tips', 'grand total', 'subtotal' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Gift Cards: Apply to Grand Total' ),
				),
				'ec_option_cancel_return_giftcard' => array(
					'type'     => 'toggle',
					'label'    => __( 'Give gift card balances back when an order is cancelled', 'wp-easycart' ),
					'desc'     => __( 'The amount a cancelled order took from a gift card goes back onto the card. Moving the order back out of Cancelled takes it again.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'gift card balance', 'cancel', 'cancelled order', 'restore', 'refund gift card' ),
				),
				'ec_option_enable_tips' => array(
					'type'     => 'toggle',
					'label'    => __( 'Tips and gratuity', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can add a tip during checkout. The wording is editable in the language editor.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'gratuity', 'tipping', 'restaurant', 'donation' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Enable Tips / Gratuity' ),
				),
				'ec_option_default_tips' => array(
					'type'        => 'text',
					'label'       => __( 'Suggested tip percentages', 'wp-easycart' ),
					'desc'        => __( 'Comma-separated percentages offered as buttons, e.g. 15,20,25. Shoppers can also enter their own amount.', 'wp-easycart' ),
					'default'     => '15,18,20,25',
					'placeholder' => '15,18,20,25',
					'parent'      => 'ec_option_enable_tips',
					'sanitize'    => function ( $raw, $field ) {
						$clean = preg_replace( '/[^0-9\.\,]/', '', (string) $raw );
						$final = array();
						foreach ( explode( ',', $clean ) as $tip_rate ) {
							if ( (float) $tip_rate > 0 ) {
								$final[] = $tip_rate;
							}
						}
						return implode( ',', $final );
					},
					'keywords'    => array( 'tip amounts', 'gratuity', 'percent' ),
					'legacy'      => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Default Tip Values' ),
				),
				'ec_option_minimum_order_total' => array(
					'type'        => 'number',
					'label'       => __( 'Minimum order subtotal', 'wp-easycart' ),
					'desc'        => __( 'Shoppers cannot check out until the cart subtotal reaches this amount. Leave at 0 for no minimum.', 'wp-easycart' ),
					'default'     => '0.00',
					'placeholder' => '0.00',
					'min'         => 0,
					'step'        => 0.01,
					'sanitize'    => function ( $raw, $field ) {
						$clean = preg_replace( '/[^0-9\.\,]/', '', trim( (string) $raw ) );
						if ( '' === $clean ) {
							return '0.00';
						}
						$clean = str_replace( ',', '', $clean );
						if ( ! is_numeric( $clean ) ) {
							return new WP_Error( 'number', __( 'Enter an amount such as 25.00.', 'wp-easycart' ) );
						}
						return number_format( (float) $clean, 2, '.', '' );
					},
					'keywords'    => array( 'minimum purchase', 'min order', 'order minimum' ),
					'legacy'      => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Minimum Order Total' ),
				),
				'ec_option_cart_item_order' => array(
					'type'     => 'pills',
					'label'    => __( 'Order of items in the cart', 'wp-easycart' ),
					'desc'     => __( 'How the cart and checkout list what a shopper added. Orders keep the same order.', 'wp-easycart' ),
					'default'  => 'added',
					'options'  => array(
						'added'  => __( 'In the order added', 'wp-easycart' ),
						'newest' => __( 'Newest first', 'wp-easycart' ),
						'title'  => __( 'A to Z', 'wp-easycart' ),
					),
					'keywords' => array( 'sort', 'cart order', 'alphabetical', 'shuffle', 'line order' ),
				),
				'ec_option_return_to_store_page_url' => array(
					'type'        => 'url',
					'label'       => __( 'Continue shopping link', 'wp-easycart' ),
					'desc'        => __( 'Where the Continue Shopping buttons send shoppers. Leave blank to use your store page.', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => 'https://www.example.com/shop/',
					'advanced'    => true,
					'keywords'    => array( 'back to store', 'return url', 'keep shopping' ),
					'legacy'      => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Custom Continue Shopping URL' ),
				),
				'ec_option_cache_prevent' => array(
					'type'     => 'toggle',
					'label'    => __( 'Load the cart dynamically', 'wp-easycart' ),
					'desc'     => __( 'Cart, checkout and account pages fetch their contents with JavaScript so page caching plugins never show another shopper’s cart or stale totals.', 'wp-easycart' ),
					'default'  => 1,
					'advanced' => true,
					'keywords' => array( 'caching', 'cache plugin', 'ajax cart', 'stale' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Prevent Cart Caching Problems' ),
				),
				'ec_option_load_ssl' => array(
					'type'     => 'toggle',
					'label'    => __( 'Force HTTPS on every page', 'wp-easycart' ),
					'desc'     => __( 'Redirects the whole site to https://. Only turn this on once your SSL certificate is installed and working, or the site becomes unreachable.', 'wp-easycart' ),
					'default'  => ( function_exists( 'is_ssl' ) && is_ssl() ) ? 1 : 0,
					'advanced' => true,
					'keywords' => array( 'ssl', 'secure', 'https redirect', 'certificate' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Force Website HTTPS Secured' ),
				),
			),
		),

		'checkout-flow' => array(
			'title'  => __( 'Checkout flow', 'wp-easycart' ),
			'hint'   => __( 'The steps a shopper goes through to place an order', 'wp-easycart' ),
			'fields' => array(
				'ec_option_onepage_checkout' => array(
					'type'     => 'toggle',
					'label'    => __( 'One-page checkout', 'wp-easycart' ),
					'desc'     => __( 'Recommended: shoppers enter their details, pick shipping and pay on one page, with no page reloads between steps.', 'wp-easycart' ),
					'validate' => 'wp_easycart_settings_onepage_warning',
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'single page', 'one page', 'no reload' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'One Page Checkout (Beta)', 'note' => 'hidden in the classic admin ( PRO hook disabled ), saveable by key' ),
				),
				'ec_option_onepage_checkout_tabbed' => array(
					'type'      => 'toggle',
					'label'     => __( 'Show one-page checkout as steps', 'wp-easycart' ),
					'desc'      => __( 'When shipping is required the one-page checkout is split into steps with a breadcrumb trail.', 'wp-easycart' ),
					'default'   => 0,
					'pro'       => true,
					'parent'    => 'ec_option_onepage_checkout',
					'keywords'  => array( 'breadcrumbs', 'tabbed', 'steps' ),
					'legacy'    => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'One Page Checkout Format: Enable Breadcrumbs Display', 'note' => 'hidden in the classic admin ( PRO hook disabled ), saveable by key' ),
				),
				'ec_option_onepage_checkout_cart_first' => array(
					'type'      => 'toggle',
					'label'     => __( 'Show the cart before the one-page checkout', 'wp-easycart' ),
					'desc'      => __( 'Shoppers land on the cart first. Off sends them straight into checkout.', 'wp-easycart' ),
					'default'   => 0,
					'pro'       => true,
					'parent'    => 'ec_option_onepage_checkout',
					'keywords'  => array( 'cart first', 'entry', 'landing' ),
					'legacy'    => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'One Page Checkout Entry: Cart First', 'note' => 'hidden in the classic admin ( PRO hook disabled ), saveable by key' ),
				),
				'ec_option_onepage_checkout_quantity_adjust_on' => array(
					'type'      => 'toggle',
					'label'     => __( 'Items can be changed on the one-page checkout', 'wp-easycart' ),
					'desc'      => __( 'Shoppers can change quantities and remove items in the order summary instead of going back to the cart.', 'wp-easycart' ),
					'default'   => 0,
					'pro'       => true,
					'parent'    => 'ec_option_onepage_checkout',
					'keywords'  => array( 'quantity', 'adjust', 'edit cart', 'remove', 'order summary' ),
					'legacy'    => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'One Page Checkout: Quantity Adjust on Checkout', 'note' => 'hidden in the classic admin ( PRO hook disabled ), saveable by key' ),
				),
				'ec_option_allow_guest' => array(
					'type'     => 'toggle',
					'label'    => __( 'Guest checkout', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can order without creating an account. Downloads, subscriptions and gift cards still require one.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'no account', 'guest', 'register', 'anonymous' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Guest Checkout' ),
				),
				'ec_option_skip_shipping_page' => array(
					'type'     => 'toggle',
					'label'    => __( 'Skip the shipping method step', 'wp-easycart' ),
					'desc'     => __( 'Shoppers go straight from their details to payment and the first available shipping method is used.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'keywords' => array( 'bypass shipping', 'shipping selection', 'fewer steps' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Bypass Shipping Selection Page' ),
				),
			),
		),

		'checkout-form' => array(
			'title'  => __( 'Checkout form', 'wp-easycart' ),
			'hint'   => __( 'Which details shoppers are asked for', 'wp-easycart' ),
			'render' => 'ecst_checkout_render_fields_link', /* 6.0.2 */
			'fields' => array(
				'ec_option_use_contact_name' => array(
					'type'     => 'toggle',
					'label'    => __( 'Name fields when creating an account', 'wp-easycart' ),
					'desc'     => __( 'Shoppers who create an account during checkout enter a first and last name for the account, separate from the billing name.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'first name', 'last name', 'contact', 'register' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Contact Name for Account Creation' ),
				),
				/* 6.0.5: the subscription page, and a checkout whose order needs an account, ask for the email first ( wp_easycart_subscription_signup,
				   wp_easycart_checkout_signup ); on, a new email goes straight to the address and payment. */
				'ec_option_subscription_password_after_purchase' => array(
					'type'     => 'toggle',
					'label'    => __( 'New customers choose a password after paying', 'wp-easycart' ),
					'desc'     => __( 'When a purchase needs an account ( a subscription, a download, a members-only page, or no guest checkout ), a new email goes straight to the address and payment. The account is made when they pay, and they set its password on the next page or later with Forgot your password.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'subscription', 'download', 'password', 'sign up', 'register', 'account', 'email first', 'guest' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => '( new in 6.0.5 )' ),
				),
				/* 6.0.5: the short subscription checkout ( wp_easycart_subscription_short ); never for a subscription that ships, or while a tax service works out the tax. */
				'ec_option_subscription_short_checkout' => array(
					'type'     => 'toggle',
					'label'    => __( 'Short subscription checkout', 'wp-easycart' ),
					'desc'     => __( 'For a subscription that ships nothing, the subscription page asks only for the name, country, state and postcode, with the payment on the same screen. Not used while a tax service works out the tax from the street address.', 'wp-easycart' ),
					'validate' => 'wp_easycart_settings_subscription_short_warning',
					'default'  => 0,
					'keywords' => array( 'subscription', 'billing address', 'short', 'simple', 'one screen', 'postcode', 'zip' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => '( new in 6.0.5 )' ),
				),
				/* 6.0.5: why subscription pages still ask the full address while it is on ( a tax service that needs the street ). */
				'ecst_subscription_short_status' => array(
					'type'      => 'html',
					'label'     => __( 'Short subscription checkout', 'wp-easycart' ),
					'parent'    => 'ec_option_subscription_short_checkout',
					'show_when' => '1',
					'render'    => 'wp_easycart_settings_render_subscription_short_status',
				),
				/* 6.0.7 ( D23 ): never saved = off; a new store starts at 'auto' ( wp_easycart_renewal_consent ). */
				'ec_option_subscription_renewal_consent' => array(
					'type'     => 'pills',
					'label'    => __( 'A separate yes to subscription renewals', 'wp-easycart' ),
					'desc'     => __( 'A box under the terms box on the subscription page: “I agree that my plan renews automatically at $29.00/mo until I cancel.” Sign Up waits for it, and the first order keeps the words the customer agreed to. California’s auto-renewal law asks for it.', 'wp-easycart' ),
					'default'  => '0',
					'options'  => array(
						'0'    => __( 'Off', 'wp-easycart' ),
						'auto' => __( 'For a US store', 'wp-easycart' ),
						'1'    => __( 'On', 'wp-easycart' ),
					),
					'keywords' => array( 'auto-renewal', 'automatic renewal', 'california', 'subscription consent', 'renewal terms' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => '( new in 6.0.7 )' ),
				),
				'ec_option_enable_extra_email' => array(
					'type'     => 'toggle',
					'label'    => __( 'Secondary email address', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can add an optional second email that also receives the order emails.', 'wp-easycart' ),
					'default'  => 0,
					'pro'      => true,
					'keywords' => array( 'additional email', 'cc', 'second email', 'copy' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Additional Email' ),
				),
				'ec_option_collect_user_phone' => array(
					'type'     => 'toggle',
					'label'    => __( 'Phone number', 'wp-easycart' ),
					'desc'     => __( 'Adds a phone field to the address form. Carriers and pickup orders often need it.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'telephone', 'mobile', 'contact number' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Phone Number' ),
				),
				'ec_option_user_phone_required' => array(
					'type'     => 'toggle',
					'label'    => __( 'Phone number is required', 'wp-easycart' ),
					'desc'     => __( 'Shoppers cannot continue without entering a phone number.', 'wp-easycart' ),
					'default'  => 1,
					'parent'   => 'ec_option_collect_user_phone',
					'keywords' => array( 'mandatory phone', 'require telephone' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Require Phone Number' ),
				),
				'ec_option_enable_company_name' => array(
					'type'     => 'toggle',
					'label'    => __( 'Company name', 'wp-easycart' ),
					'desc'     => __( 'Adds an optional company field to the address form.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'business', 'organisation', 'b2b' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Company Name' ),
				),
				'ec_option_enable_company_name_required' => array(
					'type'     => 'toggle',
					'label'    => __( 'Company name is required', 'wp-easycart' ),
					'desc'     => __( 'Shoppers cannot continue without entering a company name. Useful for trade-only stores.', 'wp-easycart' ),
					'default'  => 0,
					'parent'   => 'ec_option_enable_company_name',
					'keywords' => array( 'mandatory company', 'trade only', 'b2b' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Require Company Name' ),
				),
				'ec_option_collect_vat_registration_number' => array(
					'type'     => 'toggle',
					'label'    => __( 'VAT registration number', 'wp-easycart' ),
					'desc'     => __( 'Business shoppers can enter their VAT number. Combined with your tax settings it can zero-rate VAT on B2B orders.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'vat', 'tax id', 'b2b', 'eu' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'VAT Registration Number' ),
				),
				'ec_option_use_address2' => array(
					'type'     => 'toggle',
					'label'    => __( 'Address line 2', 'wp-easycart' ),
					'desc'     => __( 'Adds a second address line for apartment, suite or unit numbers.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'apartment', 'suite', 'unit', 'address 2' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Address Line 2' ),
				),
				'ec_option_user_order_notes' => array(
					'type'     => 'toggle',
					'label'    => __( 'Order notes box', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can leave a note with their order. Notes show on the order, the receipt and in the admin.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'customer notes', 'comments', 'special instructions', 'message' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Customer Notes' ),
				),
				'ec_option_require_terms_agreement' => array(
					'type'     => 'toggle',
					'label'    => __( 'Require terms agreement', 'wp-easycart' ),
					'desc'     => __( 'Shoppers must tick a box agreeing to your terms and privacy policy before they can pay. Add the page links below.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'terms and conditions', 'gdpr', 'consent', 'legal' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Terms Agreement' ),
				),
				/* The two legal links stay URLs ( the storefront links straight to them ) with a page picker attached:
				 * picking a page or post writes its permalink into the field, which stays editable for an external URL. */
				'ec_option_terms_link' => array(
					'type'              => 'url',
					'create_page'       => 'terms',
					'label'             => __( 'Terms and conditions page', 'wp-easycart' ),
					'desc'              => __( 'Linked from the agreement checkbox. Pick a page or post on this site, or type any URL.', 'wp-easycart' ),
					'default'           => 'http://yoursite.com/termsandconditions',
					'placeholder'       => 'https://www.yoursite.com/terms/',
					'parent'            => 'ec_option_require_terms_agreement',
					'attach'            => 'page_picker',
					'attach_placeholder' => __( 'Search pages and posts…', 'wp-easycart' ),
					'search_callback'   => 'ecv2_checkout_search_link_targets',
					'validate_callback' => 'ecv2_checkout_lookup_link_targets',
					'keywords'          => array( 'terms url', 'conditions', 'legal page' ),
					'legacy'            => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Terms URL' ),
				),
				'ec_option_privacy_link' => array(
					'type'              => 'url',
					'create_page'       => 'privacy',
					'label'             => __( 'Privacy policy page', 'wp-easycart' ),
					'desc'              => __( 'Linked from the agreement checkbox. Pick a page or post on this site, or type any URL.', 'wp-easycart' ),
					'default'           => 'http://yoursite.com/privacypolicy',
					'placeholder'       => 'https://www.yoursite.com/privacy/',
					'parent'            => 'ec_option_require_terms_agreement',
					'attach'            => 'page_picker',
					'attach_placeholder' => __( 'Search pages and posts…', 'wp-easycart' ),
					'search_callback'   => 'ecv2_checkout_search_link_targets',
					'validate_callback' => 'ecv2_checkout_lookup_link_targets',
					'keywords'          => array( 'privacy url', 'gdpr', 'legal page' ),
					'legacy'            => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Privacy Policy URL' ),
				),
				/* 6.0.7 ( D22 ): never saved = off; new stores start with it on ( wp_easycart_checkout_policies ). */
				'ec_option_checkout_policy_links' => array(
					'type'     => 'toggle',
					'label'    => __( 'Link your terms, privacy and returns pages at the foot of checkout', 'wp-easycart' ),
					'desc'     => __( 'Shows the published ones. The returns page is the one under Search & AI › Returns.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'policy links', 'footer', 'refund policy', 'returns page', 'legal pages' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => '( new in 6.0.7 )' ),
				),
			),
		),

		'address-fields' => array(
			'title'  => __( 'Country and state fields', 'wp-easycart' ),
			'hint'   => __( 'How the address form asks for country and state', 'wp-easycart' ),
			'fields' => array(
				'ec_option_use_country_dropdown' => array(
					'type'     => 'toggle',
					'label'    => __( 'Country as a drop-down list', 'wp-easycart' ),
					'desc'     => __( 'Shoppers pick from your active countries instead of typing. Always on with Square, Stripe, Intuit or live shipping rates.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'country select', 'combo box', 'country list' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Country: Combo Box' ),
				),
				'ec_option_default_country' => array(
					'type'     => 'select',
					'label'    => __( 'Preselected country', 'wp-easycart' ),
					'desc'     => __( 'The country chosen when a shopper has not picked one yet.', 'wp-easycart' ),
					'default'  => '0',
					'parent'   => 'ec_option_use_country_dropdown',
					'options'  => function () {
						return array( '0' => __( 'None', 'wp-easycart' ) ) + wp_easycart_settings_checkout_country_options();
					},
					'keywords' => array( 'default country', 'home country', 'preselect' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Country: Default Selection' ),
				),
				'ec_option_display_country_top' => array(
					'type'     => 'toggle',
					'label'    => __( 'Country field first', 'wp-easycart' ),
					'desc'     => __( 'Puts the country at the top of the address form so the address layout and state list can follow the choice.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'country position', 'form order', 'address layout' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'Country: Start of Form' ),
				),
				'ec_option_use_state_dropdown' => array(
					'type'     => 'toggle',
					'label'    => __( 'State as a drop-down list', 'wp-easycart' ),
					'desc'     => __( 'Shoppers pick their state or province from a list instead of typing. Always on with Square payments or live shipping rates.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'state select', 'province', 'combo box' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'State: Combo Box' ),
				),
				'ec_option_use_smart_states' => array(
					'type'     => 'toggle',
					'label'    => __( 'State list follows the country', 'wp-easycart' ),
					'desc'     => __( 'The state or province list updates to match the selected country. Always on with Square payments or live shipping rates.', 'wp-easycart' ),
					'default'  => 1,
					'advanced' => true,
					'keywords' => array( 'smart states', 'province', 'dynamic states' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Form', 'label' => 'State: Change with Country' ),
				),
			),
		),

		'payment-page' => array(
			'title'  => __( 'Payment page', 'wp-easycart' ),
			'hint'   => __( 'The last step before the order is placed', 'wp-easycart' ),
			'fields' => array(
				'ec_option_show_card_holder_name' => array(
					'type'     => 'toggle',
					'label'    => __( 'Ask for the cardholder name', 'wp-easycart' ),
					'desc'     => __( 'Adds a name-on-card field to the credit card form, which some gateways and compliance rules expect.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'name on card', 'credit card', 'cardholder', 'compliance' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Payment Page Options', 'label' => 'Collect Card Holder Name' ),
				),
				'ec_option_default_payment_type' => array(
					'type'     => 'pills',
					'label'    => __( 'Preselected payment method', 'wp-easycart' ),
					'desc'     => __( 'Which option is selected when the payment page opens. Most stores choose Credit card.', 'wp-easycart' ),
					'default'  => 'manual_bill',
					'options'  => array(
						'credit_card' => __( 'Credit card', 'wp-easycart' ),
						'third_party' => __( 'Third party', 'wp-easycart' ),
						'manual_bill' => __( 'Manual billing', 'wp-easycart' ),
					),
					'keywords' => array( 'default payment', 'paypal', 'bill later', 'selected method' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Payment Page Options', 'label' => 'Payment: Default Selection' ),
				),
			),
		),

		'orders' => array(
			'title'  => __( 'Order numbers and statuses', 'wp-easycart' ),
			'hint'   => __( 'How orders are numbered and the statuses they can move through', 'wp-easycart' ),
			'fields' => array(
				'ec_option_current_order_id' => array(
					'type'     => 'number',
					'label'    => __( 'Next order number', 'wp-easycart' ),
					'desc'     => __( 'The number the next order will receive. It can only be raised, never lowered.', 'wp-easycart' ),
					'default'  => 0,
					'current'  => 'wp_easycart_settings_checkout_next_order_id',
					'min'      => 1,
					'step'     => 1,
					'advanced' => true,
					'sanitize' => function ( $raw, $field ) {
						$next = (int) preg_replace( '/[^0-9]/', '', trim( (string) $raw ) );
						if ( $next <= 0 ) {
							return new WP_Error( 'number', __( 'Enter a whole number.', 'wp-easycart' ) );
						}
						$floor = wp_easycart_settings_checkout_next_order_id();
						if ( $floor > 0 && $next < $floor ) {
							/* translators: %d: the current next order number. */
							return new WP_Error( 'min', sprintf( __( 'The next order number is already %d and cannot be lowered.', 'wp-easycart' ), $floor ) );
						}
						return $next;
					},
					'on_save'  => function ( $value, $old, $field ) {
						global $wpdb;
						$wpdb->query( $wpdb->prepare( 'ALTER TABLE ec_order AUTO_INCREMENT = %d', (int) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						/* Not a real option: the live value comes from the table, so drop the stored copy
						 * and let the row fall back to its default ( the current AUTO_INCREMENT ). */
						delete_option( 'ec_option_current_order_id' );
					},
					'keywords' => array( 'order id', 'invoice number', 'starting number', 'sequence' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Cart Settings', 'label' => 'Next Order Number' ),
				),
			),
			/* Order status editor. Saves through the classic AJAX handlers in wp_easycart_admin_order_statuses.php
			 * ( add / save / save_approved / archieve ), which take a 'wp-easycart-settings-checkout' nonce. */
			'enqueue' => function ( $page, $section ) {
				$css = plugins_url( '/admin/css/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
				$js  = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
				wp_enqueue_style( 'wp_easycart_admin_settings_checkout_v2_css', $css . 'settings-checkout-v2.css', array( 'wp_easycart_admin_settings_page_v2_css' ), EC_CURRENT_VERSION );
				wp_enqueue_script( 'wp_easycart_admin_settings_checkout_v2_js', $js . 'settings-checkout-v2.js', array( 'jquery', 'wp_easycart_admin_settings_page_v2_js' ), EC_CURRENT_VERSION, true );
				wp_localize_script( 'wp_easycart_admin_settings_checkout_v2_js', 'ecst_checkout_vars', array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'wp-easycart-settings-checkout' ),
					'i18n'  => array(
						'saving'         => __( 'Saving…', 'wp-easycart' ),
						'saved'          => __( 'Saved', 'wp-easycart' ),
						'failed'         => __( 'Could not save', 'wp-easycart' ),
						'name_required'  => __( 'Enter a status name first.', 'wp-easycart' ),
						'confirm_title'  => __( 'Delete this status?', 'wp-easycart' ),
						'confirm_text'   => __( 'Orders already in this status keep it, but it can no longer be chosen.', 'wp-easycart' ),
						'delete'         => __( 'Delete', 'wp-easycart' ),
						'added'          => __( 'Status added.', 'wp-easycart' ),
						'deleted'        => __( 'Status deleted.', 'wp-easycart' ),
						'status_name'    => __( 'Status name', 'wp-easycart' ),
						/* translators: %s: order status name */
						'color_for'     => __( 'Color for %s', 'wp-easycart' ),
						/* translators: %s: order status name */
						'delete_named'   => __( 'Delete %s', 'wp-easycart' ),
					),
				) );
			},
			'render' => function ( $page, $section ) {
				global $wpdb;
				$statuses = $wpdb->get_results( 'SELECT status_id, order_status, color_code, is_approved FROM ec_orderstatus WHERE is_archieved = 0 ORDER BY status_id ASC' );
				$builtin_max = defined( 'wp_easycart_admin_order_statuses::BUILTIN_STATUS_MAX' ) ? wp_easycart_admin_order_statuses::BUILTIN_STATUS_MAX : 19; // Statuses 1–19 ship with the plugin.
				$builtin  = array();
				$custom   = array();
				foreach ( (array) $statuses as $status ) {
					if ( (int) $status->status_id <= $builtin_max ) {
						$builtin[] = $status;
					} else {
						$custom[] = $status;
					}
				}
				/* One status: swatch ( native color input under a round button ), quiet inline name, paid chip, delete. */
				$print_item = function ( $status, $locked ) {
					$id    = (int) $status->status_id;
					$color = sanitize_hex_color( (string) $status->color_code );
					$color = $color ? $color : '#e5e7eb';
					$paid  = (bool) $status->is_approved;
					?>
					<li class="ecos-item<?php echo $locked ? ' is-builtin' : ''; ?>" data-id="<?php echo esc_attr( $id ); ?>">
						<label class="ecos-swatch" style="--ecos-c:<?php echo esc_attr( $color ); ?>" title="<?php esc_attr_e( 'Change color', 'wp-easycart' ); ?>">
							<input type="color" class="ecos-color" value="<?php echo esc_attr( $color ); ?>" aria-label="<?php /* translators: %s: order status name */ echo esc_attr( sprintf( __( 'Color for %s', 'wp-easycart' ), $status->order_status ) ); ?>" />
						</label>
						<span class="ecos-name-wrap">
							<input type="text" class="ecos-name" value="<?php echo esc_attr( $status->order_status ); ?>" aria-label="<?php esc_attr_e( 'Status name', 'wp-easycart' ); ?>" />
							<span class="ecst-state ecos-state" aria-live="polite"></span>
						</span>
						<?php if ( $locked ) : ?>
							<span class="ecos-paid-chip is-fixed<?php echo $paid ? ' is-on' : ''; ?>" title="<?php esc_attr_e( 'Built-in status — whether it counts as paid is fixed.', 'wp-easycart' ); ?>"><?php echo $paid ? esc_html__( 'Paid', 'wp-easycart' ) : esc_html__( 'Unpaid', 'wp-easycart' ); ?></span>
						<?php else : ?>
							<label class="ecos-paid-chip<?php echo $paid ? ' is-on' : ''; ?>" title="<?php esc_attr_e( 'Click to switch between Paid and Unpaid. Paid statuses count as revenue.', 'wp-easycart' ); ?>">
								<input type="checkbox" class="ecos-paid" value="1"<?php checked( $paid ); ?> />
								<span class="ecos-paid-text" data-on="<?php esc_attr_e( 'Paid', 'wp-easycart' ); ?>" data-off="<?php esc_attr_e( 'Unpaid', 'wp-easycart' ); ?>"><?php echo $paid ? esc_html__( 'Paid', 'wp-easycart' ) : esc_html__( 'Unpaid', 'wp-easycart' ); ?></span>
							</label>
							<button type="button" class="ecos-del" aria-label="<?php /* translators: %s: order status name */ echo esc_attr( sprintf( __( 'Delete %s', 'wp-easycart' ), $status->order_status ) ); ?>" title="<?php esc_attr_e( 'Delete', 'wp-easycart' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
						<?php endif; ?>
					</li>
					<?php
				};
				?>
				<div class="ecos" id="ecst_orderstatus">
					<p class="ecos-intro"><?php esc_html_e( 'Click a color or name to change it; changes save as you go. Paid statuses count as revenue in reports and release downloads and gift cards.', 'wp-easycart' ); ?></p>

					<div class="ecos-group">
						<div class="ecos-group-head">
							<span class="ecos-group-title"><?php esc_html_e( 'Built-in', 'wp-easycart' ); ?></span>
							<span class="ecos-group-n"><?php echo (int) count( $builtin ); ?></span>
							<span class="ecos-group-hint"><?php esc_html_e( 'Used by payments, stock and reports, so they cannot be deleted and their paid setting is fixed.', 'wp-easycart' ); ?></span>
						</div>
						<ul class="ecos-grid">
							<?php foreach ( $builtin as $status ) { $print_item( $status, true ); } ?>
						</ul>
					</div>

					<div class="ecos-group">
						<div class="ecos-group-head">
							<span class="ecos-group-title"><?php esc_html_e( 'Your statuses', 'wp-easycart' ); ?></span>
							<span class="ecos-group-n" id="ecst_orderstatus_custom_n"><?php echo (int) count( $custom ); ?></span>
							<span class="ecos-group-hint"><?php esc_html_e( 'Extra steps for your own workflow, such as “Out for delivery”.', 'wp-easycart' ); ?></span>
						</div>
						<ul class="ecos-grid" id="ecst_orderstatus_rows">
							<?php foreach ( $custom as $status ) { $print_item( $status, false ); } ?>
						</ul>
						<p class="ecos-empty" id="ecst_orderstatus_empty"<?php echo $custom ? ' hidden' : ''; ?>><?php esc_html_e( 'No statuses of your own yet.', 'wp-easycart' ); ?></p>

						<div class="ecos-add" id="ecst_orderstatus_add">
							<label class="ecos-swatch" style="--ecos-c:#6b7280" title="<?php esc_attr_e( 'Change color', 'wp-easycart' ); ?>">
								<input type="color" class="ecos-color" id="ecst_orderstatus_add_color" value="#6b7280" aria-label="<?php esc_attr_e( 'New status color', 'wp-easycart' ); ?>" />
							</label>
							<span class="ecos-name-wrap">
								<input type="text" class="ecos-name" id="ecst_orderstatus_add_name" value="" placeholder="<?php esc_attr_e( 'New status name', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'New status name', 'wp-easycart' ); ?>" />
								<span class="ecst-state ecos-state" aria-live="polite"></span>
							</span>
							<label class="ecos-paid-chip" title="<?php esc_attr_e( 'Click to switch between Paid and Unpaid. Paid statuses count as revenue.', 'wp-easycart' ); ?>">
								<input type="checkbox" class="ecos-paid" id="ecst_orderstatus_add_paid" value="1" />
								<span class="ecos-paid-text" data-on="<?php esc_attr_e( 'Paid', 'wp-easycart' ); ?>" data-off="<?php esc_attr_e( 'Unpaid', 'wp-easycart' ); ?>"><?php esc_html_e( 'Unpaid', 'wp-easycart' ); ?></span>
							</label>
							<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecst_orderstatus_add_btn"><?php esc_html_e( 'Add status', 'wp-easycart' ); ?></button>
						</div>
					</div>
				</div>
				<?php
			},
		),

		/* 6.0.4: the EU withdrawal button ( Article 11a of the Consumer Rights Directive, applied from 19 June 2026 ). The rules,
		 * the storefront and the emails are wp_easycart_withdrawals; the page picker, the Create page action, the sentence for the
		 * store's terms and the statements that matched no order are wp_easycart_admin_withdrawals. */
		'withdrawal' => array(
			'title'   => __( 'Withdrawal button ( EU )', 'wp-easycart' ),
			'hint'    => __( 'Since 19 June 2026, EU shoppers must be able to withdraw from an order online: a “Withdraw from contract here” button, a short form, a separate confirm step and a receipt by email', 'wp-easycart' ),
			'icon'    => 'scale',
			'fields'  => array(
				'ec_option_withdrawal_enabled'       => array(
					'type'     => 'toggle',
					'label'    => __( 'Withdrawal button', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can withdraw from an order online while its withdrawal period is open. Nothing on the order changes by itself: you get an email and the order is flagged for you.', 'wp-easycart' ),
					'default'  => 0,
					'current'  => array( 'wp_easycart_admin_withdrawals', 'current_enabled' ),
					'on_save'  => array( 'wp_easycart_admin_withdrawals', 'enabled_saved' ),
					'keywords' => array( 'withdrawal', 'withdraw from contract', 'right of withdrawal', 'cancel order', 'cancellation', 'returns', 'eu', 'eea', 'consumer rights', 'directive', 'widerruf', 'widerrufsbutton', 'rétractation', 'desistimiento', 'recesso', 'fortrydelse', 'herroeping', '14 days', 'cooling off' ),
					'legacy'   => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_scope'         => array(
					'type'      => 'select',
					'label'     => __( 'Offer it on', 'wp-easycart' ),
					'desc'      => __( 'The law covers consumers in the EU and the EEA. Orders are matched by their billing or shipping country; an order with no country gets the button.', 'wp-easycart' ),
					'default'   => 'eu',
					'options'   => array(
						'eu'  => __( 'Orders to the EU and the EEA', 'wp-easycart' ),
						'all' => __( 'Every order', 'wp-easycart' ),
					),
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_days'          => array(
					'type'      => 'number',
					'label'     => __( 'Days to withdraw', 'wp-easycart' ),
					'desc'      => __( 'At least 14, as the law sets. You can give more.', 'wp-easycart' ),
					'default'   => 14,
					'min'       => 14,
					'max'       => 365,
					'step'      => 1,
					'unit'      => __( 'days', 'wp-easycart' ),
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'sanitize'  => function ( $raw ) {
						return (string) max( 14, min( 365, (int) $raw ) );
					},
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_start'         => array(
					'type'      => 'select',
					'label'     => __( 'The days start', 'wp-easycart' ),
					'desc'      => __( 'For items that ship. Downloads, services and gift cards always count from the order date, as the law sets.', 'wp-easycart' ),
					'default'   => 'delivered',
					'options'   => array(
						'delivered' => __( 'When the order is delivered ( the law for goods )', 'wp-easycart' ),
						'shipped'   => __( 'When the order ships', 'wp-easycart' ),
						'ordered'   => __( 'On the order date', 'wp-easycart' ),
					),
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_delivery_days' => array(
					'type'      => 'number',
					'label'     => __( 'Days allowed for delivery', 'wp-easycart' ),
					'desc'      => __( 'When an order shipped but no delivery was recorded ( a Delivered status or carrier tracking ), its days start this long after it shipped.', 'wp-easycart' ),
					'default'   => 7,
					'min'       => 0,
					'max'       => 60,
					'step'      => 1,
					'unit'      => __( 'days', 'wp-easycart' ),
					'advanced'  => true,
					'parent'    => 'ec_option_withdrawal_start',
					'show_when' => 'delivered',
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_page'          => array(
					'type'      => 'select',
					'label'     => __( 'Withdrawal page', 'wp-easycart' ),
					'desc'      => __( 'The page with the [ec_withdrawal] shortcode. Without one, your account page shows the form. “Create the page” below makes one for you.', 'wp-easycart' ),
					'default'   => '0',
					'options'   => array( 'wp_easycart_admin_withdrawals', 'page_options' ),
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_footer'        => array(
					'type'      => 'toggle',
					'label'     => __( 'Show the button at the foot of every page', 'wp-easycart' ),
					'desc'      => __( 'The law asks for the button to be easy to find. Switch this off once it is in your own footer or menu ( the WP EasyCart block’s Withdrawal button, or [ec_withdrawal_button] ).', 'wp-easycart' ),
					'default'   => 1,
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'legacy'    => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_recipients'    => array(
					'type'        => 'text',
					'label'       => __( 'Send the store’s copy to', 'wp-easycart' ),
					'desc'        => __( 'Email addresses, separated by commas. Leave it empty to use your order notification addresses ( else the site’s admin email ).', 'wp-easycart' ),
					'default'     => '',
					'placeholder' => __( 'Your order notification addresses', 'wp-easycart' ),
					'parent'      => 'ec_option_withdrawal_enabled',
					'show_when'   => '1',
					'sanitize'    => array( 'wp_easycart_admin_withdrawals', 'sanitize_emails' ),
					'legacy'      => $ecst_withdrawal_legacy,
				),
				'ec_option_withdrawal_next_steps'    => array(
					'type'        => 'textarea',
					'label'       => __( 'What happens next', 'wp-easycart' ),
					'desc'        => __( 'Optional. Shown on the confirmation page and in the shopper’s receipt: where to send the items back, and how the refund works.', 'wp-easycart' ),
					'default'     => '',
					'rows'        => 4,
					'placeholder' => __( 'Please send the items back within 14 days to …', 'wp-easycart' ),
					'parent'      => 'ec_option_withdrawal_enabled',
					'show_when'   => '1',
					'legacy'      => $ecst_withdrawal_legacy,
				),
				'ecst_withdrawal_terms'              => array(
					'type'      => 'html',
					'parent'    => 'ec_option_withdrawal_enabled',
					'show_when' => '1',
					'render'    => array( 'wp_easycart_admin_withdrawals', 'render_terms' ),
				),
				'ecst_withdrawal_unmatched'          => array(
					'type'   => 'html',
					'render' => array( 'wp_easycart_admin_withdrawals', 'render_unmatched' ),
				),
			),
			'actions' => array(
				array(
					'id'       => 'withdrawal_page',
					'label'    => __( 'Withdrawal page', 'wp-easycart' ),
					'desc'     => __( 'Make a published page with the withdrawal form, titled with the button’s words ( also its menu label ), and choose it above.', 'wp-easycart' ),
					'button'   => __( 'Create the page', 'wp-easycart' ),
					'callback' => array( 'wp_easycart_admin_withdrawals', 'create_page' ),
				),
			),
			'enqueue' => array( 'wp_easycart_admin_withdrawals', 'enqueue' ),
		),

		'stock-alerts' => array(
			'title'  => __( 'Stock alerts', 'wp-easycart' ),
			'hint'   => __( 'What counts as low stock, and the emails that go with it', 'wp-easycart' ),
			'fields' => array(
				'ec_option_low_stock_trigger_total' => array(
					'type'     => 'number',
					'label'    => __( 'Low stock threshold', 'wp-easycart' ),
					'desc'     => __( 'One number for the whole store: it marks items Low on the Inventory and Products screens and triggers the low stock email below. A product or variation with its own reorder point uses that instead.', 'wp-easycart' ),
					'default'  => '10',
					'min'      => 0,
					'step'     => 1,
					'unit'     => __( 'units', 'wp-easycart' ),
					'keywords' => array( 'trigger quantity', 'reorder point', 'minimum stock', 'low stock', 'inventory threshold' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Stock Control', 'label' => 'Low Stock: Trigger Quantity' ),
				),
				'ec_option_send_low_stock_emails' => array(
					'type'     => 'toggle',
					'label'    => __( 'Email me when stock runs low', 'wp-easycart' ),
					'desc'     => __( 'Sends a low stock email to the store admin address the first time an item drops to the threshold above. It does not repeat until the item is restocked past it.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'low inventory', 'stock warning', 'notify admin' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Stock Control', 'label' => 'Low Stock: Notify Admin' ),
				),
				'ec_option_send_out_of_stock_emails' => array(
					'type'     => 'toggle',
					'label'    => __( 'Email me when a product sells out', 'wp-easycart' ),
					'desc'     => __( 'Sends an out of stock email to the store admin address when an item reaches zero, for a whole product or a single option combination.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'sold out', 'zero stock', 'notify admin' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Stock Control', 'label' => 'Out of Stock: Notify Admin' ),
				),
			),
		),

		'abandoned-cart' => array(
			'title'  => __( 'Abandoned cart', 'wp-easycart' ),
			'hint'   => __( 'The classic daily reminder email', 'wp-easycart' ),
			'pro'    => true,
			'fields' => array(
				'ec_option_abandoned_cart_days' => array(
					'type'     => 'number',
					'label'    => __( 'Reminder email delay', 'wp-easycart' ),
					'desc'     => __( 'Days a cart sits untouched before the daily reminder goes out. Multi-step recovery sequences are set up under Marketing › Abandoned carts.', 'wp-easycart' ),
					'default'  => 3,
					'min'      => 1,
					'step'     => 1,
					'unit'     => __( 'days', 'wp-easycart' ),
					'keywords' => array( 'abandoned', 'recovery', 'reminder', 'cart email' ),
					'legacy'   => array( 'page' => 'miscellaneous', 'section' => 'Additional Settings', 'label' => 'Abandoned Cart Email' ),
				),
			),
		),

		'pickup-schedule' => array(
			'title'  => __( 'Pickup scheduling', 'wp-easycart' ),
			'hint'   => __( 'Pickup times for restaurant and pre-order products, multiple locations and a kitchen display', 'wp-easycart' ),
			'fields' => array(
				'ec_option_restaurant_allow_scheduling' => array(
					'type'     => 'toggle',
					'label'    => __( 'Restaurant orders can be scheduled', 'wp-easycart' ),
					'desc'     => __( 'Shoppers can choose a later pickup time for restaurant-style products instead of ASAP only.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'restaurant', 'schedule', 'pickup time', 'food' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Restaurants: Allow Scheduling' ),
				),
				/* 6.0.7 ( the AI store makeover's Batch 3, case study L37 ): a closed restaurant takes orders for pickup when it next opens. */
				'ec_option_restaurant_order_ahead' => array(
					'type'     => 'toggle',
					'label'    => __( 'Take restaurant orders while you’re closed', 'wp-easycart' ),
					'desc'     => __( 'Shoppers order now for pickup when you next open ( as soon as you open, or a time that day when orders can be scheduled ). Off, checkout waits until you open. Either way the store, product and cart pages say when you open.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'restaurant', 'closed', 'order ahead', 'preorder', 'opening hours', 'pickup', 'cafe' ),
				),
				'ec_option_restaurant_schedule_range' => array(
					'type'     => 'select',
					'label'    => __( 'Pickup time slot interval', 'wp-easycart' ),
					'desc'     => __( 'Gap between the pickup times shoppers can choose.', 'wp-easycart' ),
					'default'  => '15',
					'options'  => $wp_easycart_checkout_minutes,
					'keywords' => array( 'interval', 'time slots', 'minutes', 'restaurant' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Restaurant Orders: Scheduling Range' ),
				),
				'ec_option_restaurant_pickup_asap_length' => array(
					'type'     => 'select',
					'label'    => __( 'Expected preparation time', 'wp-easycart' ),
					'desc'     => __( 'Minutes from ordering to pickup for ASAP restaurant orders.', 'wp-easycart' ),
					'default'  => '30',
					'options'  => $wp_easycart_checkout_prep_times,
					'keywords' => array( 'prep time', 'asap', 'ready in', 'restaurant' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Restaurant Orders: Expected Prep Time' ),
				),
				/* 6.0.8 ( the restaurant orders plan's 3b, D12 ): orders per pickup slot ( each pickup location can set its own ). */
				'ec_option_restaurant_slot_orders' => array(
					'type'     => 'number',
					'label'    => __( 'Orders per pickup time', 'wp-easycart' ),
					'desc'     => __( 'The most restaurant orders your kitchen takes for each pickup time. ASAP moves to the next time with room, and full times are greyed out at checkout. 0 takes any number. Each pickup location can set its own.', 'wp-easycart' ),
					'default'  => 0,
					'min'      => 0,
					'max'      => 9999,
					'step'     => 1,
					'unit'     => __( 'orders', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'capacity', 'throttle', 'slot', 'limit', 'orders per hour', 'kitchen', 'restaurant', 'busy', 'pickup time' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Orders per pickup time ( new in 6.0.8 )' ),
				),
				'ec_option_restaurant_slot_items' => array(
					'type'     => 'number',
					'label'    => __( 'Items per pickup time', 'wp-easycart' ),
					'desc'     => __( 'The most restaurant items your kitchen makes for each pickup time, counting each item of an order. 0 takes any number.', 'wp-easycart' ),
					'default'  => 0,
					'min'      => 0,
					'max'      => 9999,
					'step'     => 1,
					'unit'     => __( 'items', 'wp-easycart' ),
					'pro'      => true,
					'keywords' => array( 'capacity', 'throttle', 'slot', 'limit', 'items', 'kitchen', 'restaurant', 'pickup time' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Items per pickup time ( new in 6.0.8 )' ),
				),
				'ec_option_restaurant_slot_free_categories' => array(
					'type'              => 'multiselect',
					'separator'         => ',',
					'label'             => __( 'Items that don’t count', 'wp-easycart' ),
					'desc'              => __( 'Items in these categories never count toward the items per pickup time, such as drinks the kitchen doesn’t make. Type to find a category.', 'wp-easycart' ),
					'placeholder'       => __( 'Search categories…', 'wp-easycart' ),
					'default'           => '',
					'pro'               => true,
					'display'           => 'remote',
					'search_callback'   => function ( $term, $field, $limit ) {
						return function_exists( 'wp_easycart_settings_products_picker_search' ) ? wp_easycart_settings_products_picker_search( 'categories', $term, $limit ) : array();
					},
					'validate_callback' => function ( $values, $field ) {
						return function_exists( 'wp_easycart_settings_products_picker_lookup' ) ? wp_easycart_settings_products_picker_lookup( 'categories', $values ) : $values;
					},
					'keywords'          => array( 'drinks', 'slot', 'items', 'kitchen', 'restaurant', 'capacity' ),
					'legacy'            => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Items that don’t count ( new in 6.0.8 )' ),
				),
				/* 6.0.8 ( the restaurant orders plan's Phase 2, Matt: most stores never need it ): the kitchen display ( WP EasyCart PRO's
				   order board ), off until switched on. The rows after it only apply while it is on. */
				'ec_option_order_board_enabled' => array(
					'type'            => 'toggle',
					'label'           => __( 'Use a kitchen display', 'wp-easycart' ),
					'desc'            => __( 'A screen for your kitchen or counter: new pickup orders chime until someone accepts them, then move to preparing, ready and picked up. Leave it off if you work from the orders list.', 'wp-easycart' ),
					'default'         => 0,
					'pro'             => true,
					'pro_min_version' => '6.0.8',
					'keywords'        => array( 'kitchen display', 'kds', 'order board', 'kitchen screen', 'tablet', 'restaurant', 'cafe', 'pickup orders', 'chime', 'accept orders' ),
					'legacy'          => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Kitchen display ( new in 6.0.8 )' ),
				),
				'ecst_order_board_open' => array(
					'type'      => 'html',
					'label'     => __( 'Kitchen display', 'wp-easycart' ),
					'parent'    => 'ec_option_order_board_enabled',
					'show_when' => '1',
					'render'    => 'wp_easycart_settings_render_kitchen_display_link',
				),
				/* 6.0.8 ( the restaurant orders plan's 2b / 2c, D9 ). */
				'ec_option_order_board_alert_minutes' => array(
					'type'            => 'number',
					'label'           => __( 'Email the location when nobody accepts an order', 'wp-easycart' ),
					'desc'            => __( 'Minutes a new pickup order can wait on the kitchen display before its location’s alert addresses get an email. 0 sends none.', 'wp-easycart' ),
					'default'         => 3,
					'min'             => 0,
					'max'             => 60,
					'step'            => 1,
					'unit'            => __( 'minutes', 'wp-easycart' ),
					'parent'          => 'ec_option_order_board_enabled',
					'show_when'       => '1',
					'pro'             => true,
					'pro_min_version' => '6.0.8',
					'keywords'        => array( 'kitchen display', 'order board', 'kitchen', 'missed order', 'not accepted', 'alert', 'restaurant', 'ring' ),
					'legacy'          => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Kitchen display alert ( new in 6.0.8 )' ),
				),
				'ec_option_order_board_accept_email' => array(
					'type'            => 'toggle',
					'label'           => __( 'Email customers when their order is accepted', 'wp-easycart' ),
					'desc'            => __( 'The We’re making your order email, with when it will be ready, sent when an order is accepted on the kitchen display. The Ready for pickup email goes out either way.', 'wp-easycart' ),
					'default'         => 0,
					'parent'          => 'ec_option_order_board_enabled',
					'show_when'       => '1',
					'pro'             => true,
					'pro_min_version' => '6.0.8',
					'keywords'        => array( 'kitchen display', 'order board', 'accepted', 'order confirmed', 'ready time', 'restaurant', 'customer email' ),
					'legacy'          => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'Order accepted email ( new in 6.0.8 )' ),
				),
				/* 6.0.8 ( the restaurant orders plan's 4b ): I'm here ( wp_easycart_pickup_arrival ), shown to staff on the kitchen display. */
				'ec_option_pickup_arrival' => array(
					'type'            => 'toggle',
					'label'           => __( 'Let customers tell you they’re here', 'wp-easycart' ),
					'desc'            => __( 'The Ready for pickup email and the order’s page get an I’m here button. The customer says where they are, such as their car or parking spot, and the kitchen display shows them as here until you hand the order over.', 'wp-easycart' ),
					'default'         => 1,
					'parent'          => 'ec_option_order_board_enabled',
					'show_when'       => '1',
					'pro'             => true,
					'pro_min_version' => '6.0.8',
					'keywords'        => array( 'curbside', 'i am here', 'arrived', 'parking', 'car', 'kitchen display', 'order board', 'restaurant', 'pickup' ),
					'legacy'          => array( 'page' => 'checkout', 'section' => 'Pickup scheduling', 'label' => 'I’m here ( new in 6.0.8 )' ),
				),
				'ec_option_shedule_pickup_preorder' => array(
					'type'        => 'textarea',
					'label'       => __( 'Pre-order pickup instructions', 'wp-easycart' ),
					'desc'        => __( 'Shown in the box where shoppers choose a pickup date for pre-order products.', 'wp-easycart' ),
					'default'     => '',
					'rows'        => 3,
					'placeholder' => __( 'Enter a customer message', 'wp-easycart' ),
					'advanced'    => true,
					'keywords'    => array( 'preorder', 'pickup message', 'instructions', 'date' ),
					'legacy'      => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Cart Schedule: Preorder for Pickup Instructions' ),
				),
				'ec_option_shedule_pickup_restaurant' => array(
					'type'        => 'textarea',
					'label'       => __( 'Restaurant pickup instructions', 'wp-easycart' ),
					'desc'        => __( 'Shown in the box where shoppers choose a pickup time for restaurant-style products.', 'wp-easycart' ),
					'default'     => '',
					'rows'        => 3,
					'placeholder' => __( 'Enter a customer message', 'wp-easycart' ),
					'advanced'    => true,
					'keywords'    => array( 'restaurant message', 'pickup instructions', 'time' ),
					'legacy'      => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Cart Schedule: Restaurant Pickup Instructions' ),
				),
				'ec_option_pickup_enable_locations' => array(
					'type'     => 'toggle',
					'label'    => __( 'Multiple pickup locations', 'wp-easycart' ),
					'desc'     => __( 'Shoppers choose a pickup location and products can be tied to specific locations. Needs the multiple locations add-on.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'keywords' => array( 'locations', 'stores', 'branches', 'pickup point' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Preorder Pickup: Enable Multiple Locations' ),
				),
				'ec_option_multiple_location_schedules_enabled' => array(
					'type'     => 'toggle',
					'label'    => __( 'Separate schedule per location', 'wp-easycart' ),
					'desc'     => __( 'Each location follows its own store schedule. Add the locations to your schedules first.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'parent'   => 'ec_option_pickup_enable_locations',
					'keywords' => array( 'location hours', 'schedules', 'opening times' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Preorder Pickup: Enable Location Based Schedules' ),
				),
				'ec_option_pickup_location_select_enabled' => array(
					'type'     => 'toggle',
					'label'    => __( 'Ask shoppers to choose a location when the store loads', 'wp-easycart' ),
					'desc'     => __( 'Shows a location picker on arrival so products and schedules match the chosen location.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'parent'   => 'ec_option_pickup_enable_locations',
					'keywords' => array( 'location selector', 'choose store', 'picker' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Preorder Pickup: Enable Location Selector' ),
				),
				'ec_option_pickup_location_show_km' => array(
					'type'     => 'pills',
					'label'    => __( 'Distance units', 'wp-easycart' ),
					'desc'     => __( 'How far each location is from the shopper in the location picker.', 'wp-easycart' ),
					'default'  => 0,
					'advanced' => true,
					'parent'   => 'ec_option_pickup_location_select_enabled',
					'options'  => array(
						'0' => __( 'Miles', 'wp-easycart' ),
						'1' => __( 'Kilometres', 'wp-easycart' ),
					),
					'keywords' => array( 'miles', 'kilometres', 'distance' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Preorder Pickup: Distance Format', 'note' => 'classic save handler never accepted this key' ),
				),
				'ec_option_pickup_location_google_site_key' => array(
					'type'     => 'text',
					'label'    => __( 'Google Maps API key', 'wp-easycart' ),
					'desc'     => __( 'Geocodes shopper searches and your locations automatically. Without it you must enter each location’s latitude and longitude by hand.', 'wp-easycart' ),
					'default'  => '',
					'advanced' => true,
					'parent'   => 'ec_option_pickup_location_select_enabled',
					'keywords' => array( 'google api', 'geocoding', 'maps key' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Google API Key' ),
				),
				'ec_option_pickup_location_unavailable' => array(
					'type'     => 'select',
					'label'    => __( 'Products not stocked at the chosen location', 'wp-easycart' ),
					'desc'     => __( 'How products that are not available at the selected pickup location appear in the store.', 'wp-easycart' ),
					'default'  => '3',
					'advanced' => true,
					'parent'   => 'ec_option_pickup_location_select_enabled',
					'options'  => array(
						'1' => __( 'Show as normal', 'wp-easycart' ),
						'2' => __( 'Hide', 'wp-easycart' ),
						'3' => __( 'Show but disable purchase', 'wp-easycart' ),
					),
					'keywords' => array( 'unavailable', 'not at location', 'hide products' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Checkout Schedule Settings', 'label' => 'Preorder Pickup: Product Not At Location' ),
				),
			),
		),

		'text-notifications' => array(
			'title'  => __( 'Order text notifications', 'wp-easycart' ),
			'hint'   => __( 'SMS alerts to shoppers through the WP EasyCart cloud texting service', 'wp-easycart' ),
			'pro'    => true,
			'fields' => array(
				'ec_option_enable_cloud_messages' => array(
					'type'     => 'toggle',
					'label'    => __( 'Send text notifications', 'wp-easycart' ),
					'desc'     => __( 'Turns on the triggers and messages set up below. Leave off while you are still writing them.', 'wp-easycart' ),
					'default'  => 0,
					'keywords' => array( 'sms', 'text message', 'cloud messaging', 'twilio' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Order Text Notifications', 'label' => 'Enable Cloud Messaging' ),
				),
				'ec_option_cloud_messages_default_country' => array(
					'type'     => 'select',
					'label'    => __( 'Default phone country', 'wp-easycart' ),
					'desc'     => __( 'Used for the phone country code when the shopper’s country cannot be detected from their IP address.', 'wp-easycart' ),
					'default'  => 'US',
					'parent'   => 'ec_option_enable_cloud_messages',
					'options'  => 'wp_easycart_settings_checkout_country_options',
					'keywords' => array( 'country code', 'dial code', 'phone country' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Order Text Notifications', 'label' => 'Country: Default Country' ),
				),
				/* Stored as a PHP array of ISO codes ( the storefront phone widget reads it as an array ). */
				'ec_option_cloud_messages_preferred_countries' => array(
					'type'      => 'multiselect',
					'separator' => 'array',
					'label'     => __( 'Preferred phone countries', 'wp-easycart' ),
					'desc'      => __( 'Countries pinned to the top of the phone country-code list.', 'wp-easycart' ),
					'default'   => array( 'US', 'CA', 'AU' ),
					'pro'       => true,
					'parent'    => 'ec_option_enable_cloud_messages',
					'options'   => 'wp_easycart_settings_checkout_country_options',
					'placeholder' => __( 'Search countries…', 'wp-easycart' ),
					'keywords'  => array( 'preferred countries', 'dial code', 'phone list' ),
					'legacy'   => array( 'page' => 'checkout', 'section' => 'Order Text Notifications', 'label' => 'Cloud Messaging Preferred Countries' ),
				),
			),
		),
	),
);
