<?php
/**
 * WP EasyCart — context-aware PRO / Premium upsell.
 *
 * One catalog drives every locked surface in the free admin:
 *
 *  - show_upgrade( $context )   → locked-page RECREATION: real page header,
 *                                 feature strip, and a mock of the live UI
 *                                 ( see preview_* ) under a soft lock
 *  - load_upsell_popup()        → the modal ( upgrade-screen.php, compact )
 *  - print_feature_strip()      → the clickable feature grid, reused by
 *                                 pages that are only partly locked
 *                                 ( Cart Links )
 *  - ecdv2_upsell( { feature } )→ JS entry point every locked control calls
 *
 * Each context's `features` are keyed; the key is what a locked control
 * passes so the popup can highlight exactly what the user just clicked.
 *
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class wp_easycart_admin_upsell {

	const PRICING_URL = 'https://www.wpeasycart.com/wordpress-shopping-cart-pricing/';

	private static $hook_map = array(
		'wp_easycart_admin_offers_hub'                 => 'offers',
		'wp_easycart_admin_promotion_list'             => 'offers',
		'wp_easycart_admin_promotion_details'          => 'offers',
		'wp_easycart_admin_coupon_list'                => 'coupons',
		'wp_easycart_admin_coupon_details'             => 'coupons',
		'wp_easycart_admin_giftcard_list'              => 'giftcards',
		'wp_easycart_admin_giftcard_details'           => 'giftcards',
		'wp_easycart_admin_abandon_cart_load'          => 'abandoned_cart',
		'wp_easycart_admin_subscription_plans_list'    => 'subscriptions',
		'wp_easycart_admin_subscription_plans_details' => 'subscriptions',
		'wp_easycart_admin_subscriptions_list'         => 'subscriptions',
		'wp_easycart_admin_subscriptions_details'      => 'subscriptions',
		'wp_easycart_admin_downloads_list'             => 'downloads',
		'wp_easycart_admin_downloads_details'          => 'downloads',
		'wp_easycart_admin_fee_list'                   => 'fees',
		'wp_easycart_admin_fee_details'                => 'fees',
		'wp_easycart_admin_schedule_list'              => 'schedules',
		'wp_easycart_admin_schedule_details'           => 'schedules',
		'wp_easycart_admin_location_list'              => 'locations',
		'wp_easycart_admin_location_details'           => 'locations',
		'wp_easycart_admin_order_board'                => 'order_board', /* 6.0.8 */
	);

	private static $stats = null;

	/* ------------------------------------------------------------------ */
	/* License renewal state ( paid licenses only, never trials )          */
	/* ------------------------------------------------------------------ */

	/**
	 * Days until support & updates end, a tone bucket and the renew URL.
	 * tone: 'ok' ( >30 days ), 'soon' ( 8–30 ), 'critical' ( 1–7 ), 'lapsed' ( <=0 ).
	 *
	 * @return array|null null when no paid license is registered.
	 */
	public static function renewal() {
		if ( ! function_exists( 'wp_easycart_admin_license' ) ) {
			return null;
		}
		/* 6.0.5 ( admin review M13 ): only this site's license ( wp_easycart_admin_edition ); another site's registration is not ours to renew. */
		$ld = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::license_data() : wp_easycart_admin_license()->license_data;
		if ( ! $ld || ! empty( $ld->is_trial ) || empty( $ld->support_end_date ) ) {
			return null;
		}
		$end   = strtotime( $ld->support_end_date );
		$days  = self::days_until( $end );
		$model = strtolower( trim( (string) ( isset( $ld->model_number ) ? $ld->model_number : '' ) ) );
		$prem  = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::is_premium() : ( 'ec410' === $model );
		/* 6.0.4: a license on AutoPay renews itself ( no countdown ), and a missed payment is fixed in the WP EasyCart account.
		   6.0.5: every license renews there ( a key bought before AutoPay turns AutoPay on; the one-time renewals are retired ). */
		$auto  = ( class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::is_auto_renew() );
		$elite = ( class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::is_elite() );
		$url   = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::renew_url() : 'https://www.wpeasycart.com/my-account/';
		$tone = 'ok';
		if ( $days <= 0 ) {
			$tone = 'lapsed';
		} else if ( ! $auto && $days <= 7 ) {
			$tone = 'critical';
		} else if ( ! $auto && $days <= 30 ) {
			$tone = 'soon';
		}
		return array(
			'days'    => $days,
			'end'     => $end,
			'end_fmt' => date_i18n( get_option( 'date_format' ), $end ),
			'premium' => $prem,
			'tone'       => $tone,
			'url'        => $url,
			'edition'    => $elite ? __( 'Elite', 'wp-easycart' ) : ( $prem ? __( 'Premium', 'wp-easycart' ) : __( 'Pro', 'wp-easycart' ) ),
			'auto_renew' => $auto,
		);
	}

	/**
	 * Nonce'd URL that deactivates the PRO plugin ( "switch to the free edition" ).
	 * Empty string when PRO is not active or the user cannot manage plugins.
	 */
	public static function pro_deactivate_url() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return '';
		}
		$file = defined( 'WP_EASYCART_ADMIN_PRO_PLUGIN_FILE' ) ? plugin_basename( WP_EASYCART_ADMIN_PRO_PLUGIN_FILE ) : 'wp-easycart-pro/wp-easycart-admin-pro.php';
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active( $file ) ) {
			return '';
		}
		return wp_nonce_url( self_admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $file ) . '&plugin_status=all&paged=1&s=' ), 'deactivate-plugin_' . $file );
	}

	/**
	 * Whole calendar days from today until a timestamp ( date-to-date, ignoring time of day ).
	 * Every screen must use this so "days left" agrees everywhere.
	 */
	public static function days_until( $ts ) {
		$today = strtotime( date( 'Y-m-d' ) );
		$day   = strtotime( date( 'Y-m-d', (int) $ts ) );
		return (int) round( ( $day - $today ) / DAY_IN_SECONDS );
	}

	/**
	 * What lapsing costs this store, as short strings — the most concrete ones first.
	 * Uses live counts where they exist so the list reads as "your store", not a brochure.
	 */
	public static function renewal_stakes( $r = null ) {
		$r = $r ? $r : self::renewal();
		$s = self::stats();
		$n = function( $v ) { return number_format_i18n( (int) $v ); };
		$lapsed = ( $r && 'lapsed' === $r['tone'] );
		$plan   = ( $r && $r['premium'] ) ? __( 'Premium', 'wp-easycart' ) : __( 'Pro', 'wp-easycart' );
		$out = array();
		if ( ! empty( $s['pro_products'] ) ) {
			$out[] = $lapsed
				/* translators: %s: number of products. */
				? sprintf( _n( '%s subscription, download, gift card or donation product is not selling', '%s subscription, download, gift card and donation products are not selling', $s['pro_products'], 'wp-easycart' ), $n( $s['pro_products'] ) )
				/* translators: %s: number of products. */
				: sprintf( _n( '%s subscription, download, gift card or donation product stops selling', '%s subscription, download, gift card and donation products stop selling', $s['pro_products'], 'wp-easycart' ), $n( $s['pro_products'] ) );
		}
		if ( ! empty( $s['active_offers'] ) ) {
			$out[] = $lapsed
				? sprintf( _n( '%s active promotion is switched off at checkout', '%s active promotions are switched off at checkout', $s['active_offers'], 'wp-easycart' ), $n( $s['active_offers'] ) )
				: sprintf( _n( '%s active promotion switches off at checkout', '%s active promotions switch off at checkout', $s['active_offers'], 'wp-easycart' ), $n( $s['active_offers'] ) );
		}
		if ( ! empty( $s['orders_30d'] ) && $s['orders_30d'] >= 3 && ! empty( $s['avg_order'] ) ) {
			$out[] = $lapsed
				? sprintf( __( 'the 2%% gateway fee is being charged — about %s a month at your current volume', 'wp-easycart' ), self::money( $s['orders_30d'] * $s['avg_order'] * 0.02 ) )
				: sprintf( __( 'the 2%% gateway fee returns — about %s a month at your current volume', 'wp-easycart' ), self::money( $s['orders_30d'] * $s['avg_order'] * 0.02 ) );
		} else {
			$out[] = $lapsed ? __( 'the 2% gateway fee is being charged on Stripe, Square and PayPal payments', 'wp-easycart' ) : __( 'the 2% gateway fee returns on Stripe, Square and PayPal payments', 'wp-easycart' );
		}
		/* translators: %s: plan name, Pro or Premium. */
		$out[] = $lapsed ? sprintf( __( 'every %s admin panel is locked ( data is kept, not editable )', 'wp-easycart' ), $plan ) : sprintf( __( 'every %s admin panel locks ( data is kept, not editable )', 'wp-easycart' ), $plan );
		$out[] = $lapsed ? __( 'security fixes, updates and priority support are not being delivered', 'wp-easycart' ) : __( 'security fixes, updates and priority support stop', 'wp-easycart' );
		if ( $r && $r['premium'] ) {
			/* 6.0.2: extensions keep running on a lapsed license; changing, installing and updating them waits for a renewal. */
			$out[] = $lapsed ? __( 'your Premium extensions run without updates, and their settings are locked', 'wp-easycart' ) : __( 'your Premium extensions keep running, but their updates stop and their settings lock', 'wp-easycart' );
		}
		return $out;
	}

	/**
	 * Should the lapsed-license gate auto-open on this request? Key working pages only,
	 * once per user per day, and never while the license is current.
	 */
	public static function renewal_gate_due( $r = null ) {
		$r = $r ? $r : self::renewal();
		if ( ! $r || 'lapsed' !== $r['tone'] ) {
			return false;
		}
		$page = isset( $_GET['page'] ) ? $_GET['page'] : '';
		$sub  = isset( $_GET['subpage'] ) ? $_GET['subpage'] : '';
		$key_pages = array( 'wp-easycart-products', 'wp-easycart-orders', 'wp-easycart-users', 'wp-easycart-dashboard', 'wp-easycart-status' );
		if ( ! in_array( $page, $key_pages, true ) ) {
			return false;
		}
		if ( 'wp-easycart-products' === $page && '' !== $sub && 'products' !== $sub ) {
			return false;
		}
		return ( (int) get_user_meta( get_current_user_id(), 'wpec_renewal_gate_snooze', true ) <= time() );
	}

	/* ------------------------------------------------------------------ */
	/* Store stats                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Store-wide counts behind the upsell copy. Eleven aggregates, so the array is cached 12 hours in the
	 * wpec_upsell_stats transient ( @since 6.0.0 ), stamped with wp_easycart_admin::order_fingerprint() so a
	 * new order from any code path recomputes it; flush_order_caches() drops it on admin-side order changes.
	 * The 30 / 90 day figures are bounded on the indexed order_date / last_changed_date columns.
	 * Returned keys are unchanged.
	 */
	public static function stats() {
		if ( null !== self::$stats ) {
			return self::$stats;
		}
		$fingerprint = ( class_exists( 'wp_easycart_admin' ) && method_exists( 'wp_easycart_admin', 'order_fingerprint' ) ) ? wp_easycart_admin::order_fingerprint() : '';
		$cached      = get_transient( 'wpec_upsell_stats' );
		if ( is_array( $cached ) && isset( $cached['fp'], $cached['stats'] ) && $cached['fp'] === $fingerprint && is_array( $cached['stats'] ) && isset( $cached['stats']['avg_order'] ) ) {
			self::$stats = apply_filters( 'wp_easycart_upsell_stats', $cached['stats'] );
			return self::$stats;
		}
		global $wpdb;
		$s = array(
			'orders'        => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_order' ),
			'orders_30d'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_order WHERE order_date > DATE_SUB( NOW(), INTERVAL 30 DAY )' ),
			'products'      => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1' ),
			'customers'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_user' ),
			/* 6.0.2: carts that were abandoned ( ec_abandoned_cart ), not every cart session that changed. */
			'abandoned_30d' => ( 'ec_abandoned_cart' === $wpdb->get_var( "SHOW TABLES LIKE 'ec_abandoned_cart'" ) ) ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_abandoned_cart WHERE abandoned_at > DATE_SUB( NOW(), INTERVAL 30 DAY )' ) : (int) $wpdb->get_var( 'SELECT COUNT( DISTINCT session_id ) FROM ec_tempcart WHERE last_changed_date > DATE_SUB( NOW(), INTERVAL 30 DAY )' ),
			'downloads'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE is_download = 1' ),
			'tracked'       => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND ( show_stock_quantity = 1 OR use_optionitem_quantity_tracking = 1 )' ),
			'pro_products'  => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND ( is_subscription_item = 1 OR is_download = 1 OR is_giftcard = 1 OR is_donation = 1 )' ),
			'active_offers' => (int) $wpdb->get_var( "SHOW TABLES LIKE 'ec_offer'" ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_offer WHERE offer_status = 'active'" ) : 0,
			'low_stock'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND show_stock_quantity = 1 AND use_optionitem_quantity_tracking = 0 AND stock_quantity <= 10' ),
			'avg_order'     => (float) $wpdb->get_var( 'SELECT AVG( grand_total ) FROM ec_order WHERE order_date > DATE_SUB( NOW(), INTERVAL 90 DAY )' ),
		);
		set_transient( 'wpec_upsell_stats', array( 'fp' => $fingerprint, 'stats' => $s ), 12 * HOUR_IN_SECONDS );
		self::$stats = apply_filters( 'wp_easycart_upsell_stats', $s );
		return self::$stats;
	}

	public static function money( $v ) {
		return isset( $GLOBALS['currency'] ) ? $GLOBALS['currency']->get_currency_display( (float) $v ) : '$' . number_format( (float) $v, 2 );
	}

	/** Personalized one-liner; '' when the store has no meaningful numbers. */
	private static function stat_line( $context ) {
		$s    = self::stats();
		$n    = 'number_format_i18n';
		$plan = self::plan_label();
		switch ( $context ) {
			case 'offers':
			case 'coupons':
				if ( $s['orders_30d'] >= 5 ) {
					return sprintf( __( 'You took %s orders in the last 30 days. A single "spend %s more, get free shipping" offer typically lifts average order value 10–20%%.', 'wp-easycart' ), $n( $s['orders_30d'] ), self::money( max( 10, round( $s['avg_order'] * 0.25, -1 ) ) ) );
				}
				if ( $s['products'] >= 3 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. 6.0.6: true for a free trial too. */
					return sprintf( __( 'With %1$s products in your catalog, bundle and buy-one-get-one offers are ready to run as soon as you have %2$s.', 'wp-easycart' ), $n( $s['products'] ), $plan );
				}
				break;
			case 'abandoned_cart':
				if ( $s['abandoned_30d'] >= 3 ) {
					$rec = max( 1, round( $s['abandoned_30d'] * 0.1 ) );
					$val = $s['avg_order'] > 0 ? ' ' . sprintf( __( '— roughly %s in sales.', 'wp-easycart' ), self::money( $rec * $s['avg_order'] ) ) : '.';
					return sprintf( __( '%s shoppers left items in their cart in the last 30 days. Recovering even 1 in 10 means %s extra orders%s', 'wp-easycart' ), $n( $s['abandoned_30d'] ), $n( $rec ), $val );
				}
				break;
			case 'google_feed':
				if ( $s['products'] >= 1 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. */
					return sprintf( __( 'Your %1$s products can show on Google Shopping for free. %2$s keeps their feed up to date so they never expire there.', 'wp-easycart' ), $n( $s['products'] ), $plan );
				}
				break;
			case 'giftcards':
				if ( $s['customers'] >= 10 ) {
					return sprintf( __( 'You have %s customers. Gift cards let each of them bring you a new one — and the balance is paid up front.', 'wp-easycart' ), $n( $s['customers'] ) );
				}
				break;
			case 'subscriptions':
				if ( $s['orders'] >= 10 ) {
					return sprintf( __( '%s one-time orders so far. Turning your best sellers into subscriptions makes next month\'s revenue predictable.', 'wp-easycart' ), $n( $s['orders'] ) );
				}
				break;
			case 'downloads':
				if ( $s['downloads'] > 0 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. */
					return sprintf( __( 'You already sell %1$s downloadable products. %2$s adds download limits, expiry, and per-order delivery tracking.', 'wp-easycart' ), $n( $s['downloads'] ), $plan );
				}
				break;
			case 'products':
				if ( $s['products'] >= 3 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. 6.0.6: true for a free trial too. */
					return sprintf( __( 'You have %1$s active products. Stock per variation and tiered pricing apply to any of them as soon as you have %2$s.', 'wp-easycart' ), $n( $s['products'] ), $plan );
				}
				break;
			case 'reports':
				if ( $s['abandoned_30d'] >= 3 ) {
					/* translators: 1: number of carts, 2: plan name, Pro or Premium. */
					return sprintf( __( '%1$s carts were abandoned in the last 30 days. The free reports count them; %2$s recovers them and shows what came back.', 'wp-easycart' ), $n( $s['abandoned_30d'] ), $plan );
				}
				if ( $s['orders_30d'] >= 5 ) {
					/* translators: 1: number of orders, 2: plan name, Pro or Premium. */
					return sprintf( __( '%1$s orders in the last 30 days. %2$s tells you which products, customers and codes drove them.', 'wp-easycart' ), $n( $s['orders_30d'] ), $plan );
				}
				break;
			case 'orders':
				if ( $s['orders_30d'] >= 5 ) {
					/* translators: 1: number of orders, 2: plan name, Pro or Premium. */
					return sprintf( __( '%1$s orders in the last 30 days. With %2$s, every address fix, size swap or partial refund on those is a drawer away instead of a new order.', 'wp-easycart' ), $n( $s['orders_30d'] ), $plan );
				}
				break;
			case 'inventory':
				if ( $s['low_stock'] >= 1 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. */
					return sprintf( _n( '%1$s product is running low right now. %2$s emails you before it sells out and records every change so you know where the stock went.', '%1$s products are running low right now. %2$s emails you before they sell out and records every change so you know where the stock went.', $s['low_stock'], 'wp-easycart' ), $n( $s['low_stock'] ), $plan );
				}
				if ( $s['tracked'] >= 1 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. */
					return sprintf( __( 'You track stock on %1$s products. %2$s adds a reason and a timestamp to every adjustment, reorder alerts, and CSV import.', 'wp-easycart' ), $n( $s['tracked'] ), $plan );
				}
				break;
			case 'cart_links':
				if ( $s['products'] >= 1 ) {
					/* translators: 1: number of products, 2: plan name, Pro or Premium. */
					return sprintf( __( 'Any of your %1$s products can become a one-click cart link — %2$s lets you attach a discount and a QR code to it.', 'wp-easycart' ), $n( $s['products'] ), $plan );
				}
				break;
		}
		if ( 0 === strpos( $context, 'shipping_' ) && $s['orders_30d'] >= 5 ) {
			return sprintf( __( 'You shipped %s orders last month. Live carrier rates end the guesswork on every one of them.', 'wp-easycart' ), $n( $s['orders_30d'] ) );
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Catalog                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * The plan name for upsell copy: 'Pro/Premium' on the free edition, else the store's own plan.
	 *
	 * @since 6.0.0
	 */
	public static function plan_label() {
		return class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::plan_name() : __( 'Pro/Premium', 'wp-easycart' );
	}

	/**
	 * Badge text for a catalog entry's plan ( 'pro' or 'premium' ).
	 *
	 * @since 6.0.0
	 */
	public static function plan_badge( $plan = 'pro' ) {
		if ( class_exists( 'wp_easycart_admin_edition' ) ) {
			return wp_easycart_admin_edition::badge( $plan );
		}
		return ( 'premium' === $plan ) ? __( 'Premium', 'wp-easycart' ) : __( 'Pro/Premium', 'wp-easycart' );
	}

	private static function f( $icon, $title, $desc ) {
		return array( 'icon' => $icon, 'title' => $title, 'desc' => $desc );
	}

	public static function catalog() {
		static $catalog = null;
		if ( null !== $catalog ) {
			return $catalog;
		}
		$plan = self::plan_label();
		$catalog = array(
			'default' => array(
				'title'    => $plan,
				'headline' => __( 'Unlock the full WP EasyCart', 'wp-easycart' ),
				'lede'     => __( 'Everything you need to sell more is already built — it just needs a license.', 'wp-easycart' ),
				'plan'     => 'pro',
				'features' => array(
					'marketing' => self::f( 'dashicons-megaphone', __( 'Marketing suite', 'wp-easycart' ), __( 'Offers, coupons, gift cards, and abandoned-cart recovery.', 'wp-easycart' ) ),
					'selling'   => self::f( 'dashicons-cart', __( 'More ways to sell', 'wp-easycart' ), __( 'Subscriptions, downloads, pickup scheduling, multi-location.', 'wp-easycart' ) ),
					'shipping'  => self::f( 'dashicons-airplane', __( 'Live shipping & gateways', 'wp-easycart' ), __( 'UPS, USPS, FedEx, DHL rates and 20+ payment providers.', 'wp-easycart' ) ),
					'support'   => self::f( 'dashicons-businessperson', __( 'Priority support', 'wp-easycart' ), __( 'From the people who build the plugin, usually within hours.', 'wp-easycart' ) ),
				),
			),
			'offers' => array(
				'title'     => __( 'Offers', 'wp-easycart' ),
				'headline'  => __( 'Run promotions that actually move product', 'wp-easycart' ),
				/* translators: %s: plan name, Pro/Premium, Pro or Premium. */
				'lede'      => sprintf( __( 'Offers are the %s promotions engine: discount rules, codes, and scheduling in one place — with revenue tracked per offer.', 'wp-easycart' ), $plan ),
				'plan'      => 'pro',
				'icon'      => 'dashicons-megaphone',
				'new_label' => __( 'New Offer', 'wp-easycart' ),
				'docs'      => 'https://docs.wpeasycart.com/docs/administrative-console-guide/offers/', // 6.0.2: the docs site page ( wp_easycart_admin_online_docs )
				'features'  => array(
					'types'     => self::f( 'dashicons-tag', __( 'Every discount type', 'wp-easycart' ), __( 'Percent, fixed amount, buy-one-get-one, free shipping, and spend-threshold offers.', 'wp-easycart' ) ),
					'targeting' => self::f( 'dashicons-filter', __( 'Precise targeting', 'wp-easycart' ), __( 'Limit an offer to specific products, categories, or customer groups.', 'wp-easycart' ) ),
					'codes'     => self::f( 'dashicons-admin-network', __( 'Codes or automatic', 'wp-easycart' ), __( 'Attach one or many codes, or apply the offer automatically with no code at all.', 'wp-easycart' ) ),
					'schedule'  => self::f( 'dashicons-calendar-alt', __( 'Scheduling & limits', 'wp-easycart' ), __( 'Set start and end dates; cap total redemptions or uses per customer.', 'wp-easycart' ) ),
					'stacking'  => self::f( 'dashicons-editor-ol', __( 'Stacking rules', 'wp-easycart' ), __( 'Decide which offers combine and which are exclusive — no accidental double discounts.', 'wp-easycart' ) ),
					'reporting' => self::f( 'dashicons-chart-bar', __( 'Revenue per offer', 'wp-easycart' ), __( 'See uses, discount given, and orders driven for each offer in the list.', 'wp-easycart' ) ),
					/* 6.0.2 */
					'bulk_codes' => array_merge( self::f( 'dashicons-database-import', __( 'Thousands of codes at once', 'wp-easycart' ), __( 'Generate up to 10,000 single-use codes, import a code file from a deal site or email tool, and export who used which code.', 'wp-easycart' ) ), array( 'min_version' => '6.0.2' ) ),
					'subscriptions' => array_merge( self::f( 'dashicons-update', __( 'Codes for subscriptions', 'wp-easycart' ), __( 'Let a code take money off a subscription for the first payment, a set number of payments, or every payment.', 'wp-easycart' ) ), array( 'min_version' => '6.0.2' ) ),
					'code_test' => array_merge( self::f( 'dashicons-search', __( 'Test a code on a product', 'wp-easycart' ), __( 'Type a coupon code on a product to see whether it discounts it and why not, then open the offer or coupon to fix it.', 'wp-easycart' ) ), array( 'min_version' => '6.0.2' ) ),
				),
			),
			'coupons' => array(
				'title'    => __( 'Coupons', 'wp-easycart' ),
				'headline' => __( 'Coupon codes your customers will actually use', 'wp-easycart' ),
				'lede'     => __( 'Create, track, and expire codes without touching a spreadsheet.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-tickets-alt',
				'features' => array(
					'types'    => self::f( 'dashicons-tag', __( 'Percent or fixed', 'wp-easycart' ), __( 'With minimum spend and expiry dates.', 'wp-easycart' ) ),
					'restrict' => self::f( 'dashicons-filter', __( 'Restrictions', 'wp-easycart' ), __( 'Limit to products, categories, or first-time buyers.', 'wp-easycart' ) ),
					'tracking' => self::f( 'dashicons-chart-bar', __( 'Redemption tracking', 'wp-easycart' ), __( 'Uses and revenue per code.', 'wp-easycart' ) ),
				),
			),
			'giftcards' => array(
				'title'    => __( 'Gift Cards', 'wp-easycart' ),
				'headline' => __( 'Sell gift cards and get paid before you ship', 'wp-easycart' ),
				'lede'     => __( 'Physical or emailed, fixed or custom amount — balances tracked for you.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-tickets',
				'features' => array(
					'sell'    => self::f( 'dashicons-cart', __( 'Sell in your store', 'wp-easycart' ), __( 'Customers buy a card; the recipient redeems it at checkout.', 'wp-easycart' ) ),
					'balance' => self::f( 'dashicons-money-alt', __( 'Running balances', 'wp-easycart' ), __( 'Partial redemption across multiple orders.', 'wp-easycart' ) ),
					'manual'  => self::f( 'dashicons-edit', __( 'Issue manually', 'wp-easycart' ), __( 'Store credit for refunds, prizes, or goodwill.', 'wp-easycart' ) ),
					'square'  => array_merge( self::f( 'dashicons-store', __( 'Square gift cards', 'wp-easycart' ), __( 'Customers pay with the Square gift cards you sell at your register, and the gift cards you sell online work there too.', 'wp-easycart' ) ), array( 'min_version' => '6.0.4' ) ),
				),
			),
			'abandoned_cart' => array(
				'title'    => __( 'Abandoned Cart', 'wp-easycart' ),
				'headline' => __( 'Win back the carts you are already losing', 'wp-easycart' ),
				'lede'     => __( 'Automatic reminder emails to shoppers who added to cart and left.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-email-alt',
				'features' => array(
					'sequence' => self::f( 'dashicons-clock', __( 'Timed sequence', 'wp-easycart' ), __( 'e.g. 1 hour, 1 day, 3 days after the cart goes cold.', 'wp-easycart' ) ),
					'restore'  => self::f( 'dashicons-undo', __( 'One-click return', 'wp-easycart' ), __( 'The email link restores the exact cart.', 'wp-easycart' ) ),
					'discount' => self::f( 'dashicons-tag', __( 'Optional discount', 'wp-easycart' ), __( 'Sweeten the final reminder with a code.', 'wp-easycart' ) ),
					'report'   => self::f( 'dashicons-chart-line', __( 'Recovery report', 'wp-easycart' ), __( 'See what came back and what it was worth.', 'wp-easycart' ) ),
				),
			),
			'subscriptions' => array(
				'title'    => __( 'Subscriptions', 'wp-easycart' ),
				'headline' => __( 'Recurring revenue, on autopilot', 'wp-easycart' ),
				'lede'     => __( 'Sell any product on a weekly, monthly, or yearly plan.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-update',
				'features' => array(
					'rebill' => self::f( 'dashicons-update', __( 'Automatic rebilling', 'wp-easycart' ), __( 'Billed through Stripe.', 'wp-easycart' ) /* 6.0.3: subscriptions bill only through Stripe today */ ),
					'self'   => self::f( 'dashicons-admin-users', __( 'Customer self-service', 'wp-easycart' ), __( 'Update their card, switch plans or cancel from their account.', 'wp-easycart' ) /* 6.0.3: there is no pause */ ),
					'trial'  => self::f( 'dashicons-clock', __( 'Trials & sign-up fees', 'wp-easycart' ), __( 'Free trials and one-time setup charges.', 'wp-easycart' ) ),
					/* 6.0.3: plan groups. */
					'plan_tables' => array_merge( self::f( 'dashicons-grid-view', __( 'Pricing tables', 'wp-easycart' ), __( 'Tiers sold monthly or yearly, side by side, with a billing switch and the yearly saving.', 'wp-easycart' ) ), array( 'min_version' => '6.0.3' ) ),
				),
			),
			'downloads' => array(
				'title'    => __( 'Downloads', 'wp-easycart' ),
				'headline' => __( 'Sell digital goods with real delivery control', 'wp-easycart' ),
				'lede'     => __( 'Files, licenses, and courses — delivered securely after payment.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-download',
				'features' => array(
					'limits' => self::f( 'dashicons-lock', __( 'Limits & expiry', 'wp-easycart' ), __( 'Download counts and link lifetime per product.', 'wp-easycart' ) ),
					'log'    => self::f( 'dashicons-list-view', __( 'Download log', 'wp-easycart' ), __( 'Per-order record of every delivery.', 'wp-easycart' ) ),
					'large'  => self::f( 'dashicons-cloud', __( 'Large files', 'wp-easycart' ), __( 'Protected storage for big downloads.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.1: Settings › Documents ( more profiles per document, PDF attachments, changes at send time ). */
			'documents' => array(
				'title'    => __( 'Order documents', 'wp-easycart' ),
				'headline' => __( 'Send the right paperwork with every order', 'wp-easycart' ),
				'lede'     => __( 'Packing slips and receipts as PDF attachments, a profile for every kind of order, and changes made when you send.', 'wp-easycart' ),
				'plan'     => 'pro',
				/* 6.0.1: the WP EasyCart PRO release these need; an older one gets the update wording, never the plans. */
				'min_version' => '6.0.1',
				'icon'     => 'dashicons-media-document',
				'features' => array(
					'profiles'    => self::f( 'dashicons-admin-page', __( 'More profiles', 'wp-easycart' ), __( 'A gift slip without prices, a drop-ship slip with SKUs, a minimal receipt: pick the one each order needs.', 'wp-easycart' ) ),
					'invoice'     => self::f( 'dashicons-media-text', __( 'Invoice PDF', 'wp-easycart' ), __( 'An invoice or receipt PDF with your business details on order emails, laid out the way you choose.', 'wp-easycart' ) ),
					'attachments' => self::f( 'dashicons-paperclip', __( 'PDF attachments', 'wp-easycart' ), __( 'Attach the packing slip or receipt as a PDF to the order receipt and shipped emails.', 'wp-easycart' ) ),
					'send'        => self::f( 'dashicons-email-alt', __( 'Change it when you send', 'wp-easycart' ), __( 'Choose documents, profiles and items for one email without touching your defaults.', 'wp-easycart' ) ),
					'split'       => self::f( 'dashicons-share-alt2', __( 'Partial shipments', 'wp-easycart' ), __( 'A slip and shipped email for just the items in this box, with the rest listed to follow.', 'wp-easycart' ) ),
					'branding'    => self::f( 'dashicons-format-image', __( 'A logo for each profile', 'wp-easycart' ), __( 'Give any profile its own logo and footer image, sized and placed for it, such as a plain logo on the gift slip.', 'wp-easycart' ) ),
					/* 6.0.2 */
					'gifts'       => self::f( 'dashicons-heart', __( 'Gift orders', 'wp-easycart' ), __( 'A gift option and message at checkout, a slip without prices and a gift receipt for the recipient.', 'wp-easycart' ) ),
					'rules'       => self::f( 'dashicons-randomize', __( 'Document rules', 'wp-easycart' ), __( 'Pick profiles, attachments and payment terms by customer role, payment, shipping, country or total.', 'wp-easycart' ) ),
					'invoicing'   => self::f( 'dashicons-editor-ol', __( 'Invoice numbers and credit notes', 'wp-easycart' ), __( 'Numbered invoices that never change once issued, and a credit note for each refund.', 'wp-easycart' ) ),
					'b2b'         => self::f( 'dashicons-building', __( 'PO numbers and payment terms', 'wp-easycart' ), __( 'A PO field at checkout for business roles, and Net 30 terms with a due date on the invoice.', 'wp-easycart' ) ),
					'downloads'   => self::f( 'dashicons-download', __( 'Downloads in My Account', 'wp-easycart' ), __( 'Receipt, invoice, packing slip and gift receipt PDFs from the account page, or as links in emails.', 'wp-easycart' ) ),
					'new_order'   => self::f( 'dashicons-cart', __( 'Create orders in the admin', 'wp-easycart' ), __( 'Build an order for a phone or quote customer and send the invoice with a link to pay.', 'wp-easycart' ) ),
					'invoice_email' => self::f( 'dashicons-email-alt', __( 'Invoice emails with a Pay button', 'wp-easycart' ), __( 'Email an invoice from any order, with or without the PDF, and a button that lets the customer pay it online.', 'wp-easycart' ) ),
					/* 6.0.8 */
					'returns'     => array_merge( self::f( 'dashicons-undo', __( 'Return instructions', 'wp-easycart' ), __( 'Email a customer how to send items back, by when and where to, built from your return policy, with a note of your own.', 'wp-easycart' ) ), array( 'min_version' => '6.0.8' ) ),
					'bookings'    => array_merge( self::f( 'dashicons-calendar-alt', __( 'Booking emails', 'wp-easycart' ), __( 'Reminders before each booking, and an email when you accept, decline, move or cancel one, with a pay link for requests you accept.', 'wp-easycart' ) ), array( 'min_version' => '6.0.8' ) ),
				),
			),
			/* 6.0.2: Settings › Checkout fields. */
			'checkout_fields' => array(
				'title'       => __( 'Checkout fields', 'wp-easycart' ),
				'headline'    => __( 'Ask shoppers what your store needs to know', 'wp-easycart' ),
				'lede'        => __( 'Your own questions in the classic and one-page checkout, asked only when they apply, with every answer kept on the order.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.2',
				'icon'        => 'dashicons-feedback',
				'features'    => array(
					'types'      => self::f( 'dashicons-forms', __( '14 kinds of question', 'wp-easycart' ), __( 'Text, dropdowns, checkboxes, dates, numbers, phone, email, consent with a record of what was agreed, headings and hidden fields.', 'wp-easycart' ) ),
					'placements' => self::f( 'dashicons-layout', __( 'Anywhere in the checkout', 'wp-easycart' ), __( 'With the contact details, billing or shipping address, delivery, pickup, order notes, or just above Place order.', 'wp-easycart' ) ),
					'conditions' => self::f( 'dashicons-randomize', __( 'Only when it applies', 'wp-easycart' ), __( 'Ask for certain products, categories, countries, delivery or payment methods, customers, dates or earlier answers.', 'wp-easycart' ) ),
					'everywhere' => self::f( 'dashicons-media-document', __( 'Answers wherever the order goes', 'wp-easycart' ), __( 'On the order screen, in the emails, on the packing slip and invoice, in My Account and in the order export.', 'wp-easycart' ) ),
					'remember'   => self::f( 'dashicons-id', __( 'Remembered for next time', 'wp-easycart' ), __( 'Keep a customer’s answer on their account, so their next order is quicker.', 'wp-easycart' ) ),
					'express'    => self::f( 'dashicons-smartphone', __( 'Safe with express checkout', 'wp-easycart' ), __( 'Apple Pay, Google Pay and PayPal buttons step aside while a required question applies, or it is asked after payment.', 'wp-easycart' ) ),
				),
			),
			'fees' => array(
				'title'     => __( 'Flex-Fees', 'wp-easycart' ),
				'headline'  => __( 'Charge the fees your business needs', 'wp-easycart' ),
				'lede'      => __( 'Handling, card-processing or regional fees, or a discount, added as its own line at checkout.', 'wp-easycart' ),
				'plan'      => 'pro',
				'icon'      => 'dashicons-money-alt',
				'new_label' => __( 'Add fee', 'wp-easycart' ),
				'docs'      => 'https://docs.wpeasycart.com/docs/administrative-console-guide/flex-fee-settings/',
				'features'  => array(
					'amount'   => self::f( 'dashicons-chart-pie', __( 'Percentage or flat amount', 'wp-easycart' ), __( 'Cap a percentage with a minimum and maximum; a negative amount becomes a discount.', 'wp-easycart' ) ),
					'location' => self::f( 'dashicons-location', __( 'Charge by location', 'wp-easycart' ), __( 'Countries, states, cities, ZIP codes or shipping zones.', 'wp-easycart' ) ),
					'customer' => self::f( 'dashicons-groups', __( 'Charge by cart or customer', 'wp-easycart' ), __( 'Product categories and customer roles, such as a wholesale surcharge.', 'wp-easycart' ) ),
					'payment'  => self::f( 'dashicons-money', __( 'Charge by payment method', 'wp-easycart' ), __( 'Pass card, PayPal or pay-later costs on only to shoppers who use them.', 'wp-easycart' ) ),
					'checkout' => self::f( 'dashicons-cart', __( 'Its own checkout line', 'wp-easycart' ), __( 'Shown by name in the cart, on the order and in sales reports.', 'wp-easycart' ) ),
				),
			),
			'schedules' => array(
				'title'    => __( 'Schedules', 'wp-easycart' ),
				'headline' => __( 'Let customers pick a date and time', 'wp-easycart' ),
				'lede'     => __( 'Pickup slots, delivery windows, appointments, or rentals.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-calendar-alt',
				'features' => array(
					'capacity' => self::f( 'dashicons-groups', __( 'Capacity per slot', 'wp-easycart' ), __( 'Plus lead-time rules.', 'wp-easycart' ) ),
					'blackout' => self::f( 'dashicons-calendar', __( 'Blackouts & hours', 'wp-easycart' ), __( 'Holidays and business hours respected.', 'wp-easycart' ) ),
					'order'    => self::f( 'dashicons-clipboard', __( 'On the order', 'wp-easycart' ), __( 'Chosen slot on the order and packing slip.', 'wp-easycart' ) ),
				),
			),
			'locations' => array(
				'title'    => __( 'Locations', 'wp-easycart' ),
				'headline' => __( 'Offer local pickup from multiple locations', 'wp-easycart' ),
				'lede'     => __( 'Shoppers choose a store; you get the order tagged to it.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-location',
				'features' => array(
					'unlimited' => self::f( 'dashicons-store', __( 'Unlimited locations', 'wp-easycart' ), __( 'Each with hours and pickup instructions.', 'wp-easycart' ) ),
					'schedule'  => self::f( 'dashicons-calendar-alt', __( 'Per-location scheduling', 'wp-easycart' ), __( 'Pickup slots specific to each store.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.8: the kitchen display ( the order board, the restaurant orders plan's Phase 2 ): Orders › Kitchen display. */
			'order_board' => array(
				'title'       => __( 'Kitchen display', 'wp-easycart' ),
				'headline'    => __( 'Never miss a pickup order', 'wp-easycart' ),
				'lede'        => __( 'A kitchen display for each location that chimes until someone accepts the order, then follows it to ready and picked up.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.8',
				'icon'        => 'dashicons-food',
				'new_label'   => __( 'Open the kitchen display', 'wp-easycart' ),
				'features'    => array(
					'board'   => self::f( 'dashicons-columns', __( 'One screen per kitchen', 'wp-easycart' ), __( 'New, preparing and ready orders for one location, several or all, on any tablet.', 'wp-easycart' ) ),
					'ring'    => self::f( 'dashicons-megaphone', __( 'Rings until accepted', 'wp-easycart' ), __( 'A chime that keeps going until someone taps Accept, and an email when nobody does.', 'wp-easycart' ) ),
					'accept'  => self::f( 'dashicons-clock', __( 'Accept with a ready time', 'wp-easycart' ), __( 'The customer hears when it will be ready, and again when it is.', 'wp-easycart' ) ),
					'later'   => self::f( 'dashicons-calendar-alt', __( 'Scheduled orders on time', 'wp-easycart' ), __( 'Orders for later wait aside and come up when it is time to start them.', 'wp-easycart' ) ),
					'auto'    => self::f( 'dashicons-controls-play', __( 'Accept automatically', 'wp-easycart' ), __( 'A location can take every order as it arrives, using its prep time.', 'wp-easycart' ) ),
					'kitchen' => self::f( 'dashicons-printer', __( 'Kitchen mode and tickets', 'wp-easycart' ), __( 'Full screen with the screen kept awake, and a kitchen ticket printed for each order.', 'wp-easycart' ) ),
					/* 6.0.8 ( 4a ): Star CloudPRNT and Epson Server Direct Print printers ask the store for tickets. */
					'printers' => self::f( 'dashicons-printer', __( 'Cloud kitchen printers', 'wp-easycart' ), __( 'A Star or Epson receipt printer at each location prints tickets by itself, with no computer beside it.', 'wp-easycart' ) ),
					/* 6.0.8 ( 3c ): from the kitchen display's Menu and the product editor. */
					'sold_out' => self::f( 'dashicons-dismiss', __( 'Sold out here', 'wp-easycart' ), __( 'Ran out at one location? Mark it sold out today: shoppers there can’t order it, and the stock count stays as it is.', 'wp-easycart' ) ),
					/* 6.0.8 ( 4b ): I'm here ( wp_easycart_pickup_arrival ). */
					'here'     => self::f( 'dashicons-location', __( 'I’m here', 'wp-easycart' ), __( 'Customers tap I’m here and say where they parked. The kitchen display shows who is waiting, so staff can bring the order out.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.8: bookings ( WP EasyCart PRO's booking engine ): the product editor's Booking settings, the Bookings menu, the builder's kinds. */
			'bookings' => array(
				'title'       => __( 'Bookings', 'wp-easycart' ),
				'headline'    => __( 'Take bookings on your own site', 'wp-easycart' ),
				'lede'        => __( 'Appointments, rentals, rooms, classes, tours and tickets, with places held while shoppers check out and never sold twice.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.8',
				'icon'        => 'dashicons-calendar-alt',
				'new_label'   => __( 'New booking', 'wp-easycart' ),
				'features'    => array(
					'models'   => self::f( 'dashicons-calendar-alt', __( 'Four ways to book', 'wp-easycart' ), __( 'Appointments, rentals by the hour or day, stays by the night and dated sessions.', 'wp-easycart' ) ),
					'places'   => self::f( 'dashicons-groups', __( 'Places, people and staff', 'wp-easycart' ), __( 'Places for each time, adult and child prices, staff and equipment shared between products.', 'wp-easycart' ) ),
					'holds'    => self::f( 'dashicons-shield', __( 'Never sold twice', 'wp-easycart' ), __( 'Places are held while shoppers check out and checked again before they pay.', 'wp-easycart' ) ),
					'prices'   => self::f( 'dashicons-tag', __( 'Prices that follow the calendar', 'wp-easycart' ), __( 'Weekend and season rates, longer-stay discounts, early booking and group prices.', 'wp-easycart' ) ),
					'changes'  => self::f( 'dashicons-update', __( 'Changes and cancellations', 'wp-easycart' ), __( 'Customers move or cancel inside your policy from their account.', 'wp-easycart' ) ),
					'calendar' => self::f( 'dashicons-schedule', __( 'A calendar for the day', 'wp-easycart' ), __( 'Day, week and month views, staff timelines, and phone and walk-in bookings.', 'wp-easycart' ) ),
					'passes'   => self::f( 'dashicons-tickets-alt', __( 'Class passes', 'wp-easycart' ), __( 'Sell 10 classes to use within 6 months; a credit comes back when a booking is cancelled in time.', 'wp-easycart' ) ), /* PR 8 */
					'members'  => self::f( 'dashicons-id-alt', __( 'Members book for less', 'wp-easycart' ), __( 'Subscribers to the plans you choose book free or at their own price, with a monthly limit if you like.', 'wp-easycart' ) ), /* PR 8 */
				),
			),
			/* 6.0.7: categories that fill themselves ( WP EasyCart PRO's smart categories ), from the New category window and the editor. */
			'smart_categories' => array(
				'title'    => __( 'Smart categories', 'wp-easycart' ),
				'headline' => __( 'Categories that fill themselves', 'wp-easycart' ),
				'lede'     => __( 'Set a rule once: products join and leave as their price, stock, sales or date change.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-category',
				'features' => array(
					'rules' => self::f( 'dashicons-filter', __( 'Rules you set once', 'wp-easycart' ), __( 'Price, brand, title words, date added and more, checked whenever a product is saved and once an hour.', 'wp-easycart' ) ),
					'ideas' => self::f( 'dashicons-lightbulb', __( 'Ideas from your store', 'wp-easycart' ), __( 'New arrivals, gifts under a price, on sale and your brands, with today’s counts.', 'wp-easycart' ) ),
					'sales' => array_merge( self::f( 'dashicons-chart-bar', __( 'Best sellers and favourites', 'wp-easycart' ), __( 'Rules on units sold and customer ratings.', 'wp-easycart' ) ), array( 'min_version' => '6.0.7' ) ),
					'stock' => array_merge( self::f( 'dashicons-clock', __( 'Almost gone', 'wp-easycart' ), __( 'Products with only a few left, in a category of their own.', 'wp-easycart' ) ), array( 'min_version' => '6.0.7' ) ),
				),
			),
			/* 6.0.8: Diagnostics › Product photos ( WP EasyCart PRO's Make the grid even and Fit new photos as they're added ). */
			'product_photos' => array(
				'title'       => __( 'Product photos', 'wp-easycart' ),
				'headline'    => __( 'An even store page, every photo at once', 'wp-easycart' ),
				'lede'        => __( 'Fit every photo to your cards’ shape in one go, and new photos as you add them. The originals stay in your media library.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.8',
				'icon'        => 'dashicons-format-image',
				'features'    => array(
					'grid_even'    => self::f( 'dashicons-grid-view', __( 'Make the grid even', 'wp-easycart' ), __( 'Fits every photo that isn’t your cards’ shape at once, with your store page before and after first.', 'wp-easycart' ) ),
					'frame_upload' => self::f( 'dashicons-upload', __( 'Fit new photos as they’re added', 'wp-easycart' ), __( 'A photo added to a product in another shape gets a fitted copy as you save it.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.8: a form from a form plugin on a product ( Gravity Forms first; wp_easycart_product_forms ). */
			'product_forms' => array(
				'title'       => __( 'Product forms', 'wp-easycart' ),
				'headline'    => __( 'Your own form on any product', 'wp-easycart' ),
				'lede'        => __( 'Pick one of your forms on a product: shoppers fill it in with the product, and its answers and price go with the order.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.8',
				'icon'        => 'dashicons-feedback',
				'features'    => array(
					'pick'    => self::f( 'dashicons-forms', __( 'Any form on any product', 'wp-easycart' ), __( 'Conditional logic, calculations and uploads work as your form plugin draws them, beside the product’s own options.', 'wp-easycart' ) ),
					'price'   => self::f( 'dashicons-money-alt', __( 'Prices from the form', 'wp-easycart' ), __( 'Priced choices add to each item or once per line, in one price on the product page.', 'wp-easycart' ) ),
					'orders'  => self::f( 'dashicons-clipboard', __( 'Answers on every order', 'wp-easycart' ), __( 'In the cart, emails, My Account, the order screen and the packing slip, each field where you choose.', 'wp-easycart' ) ),
					'entries' => self::f( 'dashicons-database', __( 'Entries linked to orders', 'wp-easycart' ), __( 'One form entry per order line, with its payment status kept in step.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.9: sections of the store's own on product pages ( Settings › Products › Product details; WP EasyCart PRO answers
			   wp_easycart_product_sections_own_limit and _targeting ). */
			'product_sections' => array(
				'title'       => __( 'Product sections', 'wp-easycart' ),
				'headline'    => __( 'The right details on every product', 'wp-easycart' ),
				'lede'        => __( 'Write as many sections as you like, such as a size guide for clothing and care instructions for wood, and show each on the products it fits.', 'wp-easycart' ),
				'plan'        => 'pro',
				'min_version' => '6.0.9',
				'icon'        => 'dashicons-index-card',
				'features'    => array(
					'more'       => self::f( 'dashicons-plus-alt', __( 'As many sections as you like', 'wp-easycart' ), __( 'Your text or a page of your site in each, with its own name and icon, in the order you choose.', 'wp-easycart' ) ),
					'categories' => self::f( 'dashicons-category', __( 'Each on the categories it fits', 'wp-easycart' ), __( 'A section shows on products in the categories you pick, and the categories under them.', 'wp-easycart' ) ),
				),
			),
			'cart_links' => array(
				'title'    => __( 'Cart Links', 'wp-easycart' ),
				'headline' => __( 'Do more with cart links', 'wp-easycart' ),
				'lede'     => __( 'Unlock the full toolkit for promotions, print, and tracking.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-admin-links',
				'features' => array(
					'multi_product' => self::f( 'dashicons-products', __( 'Multi-product links', 'wp-easycart' ), __( 'Bundle up to 20 products, each with its own quantity and options, into one link.', 'wp-easycart' ) ),
					'modifiers'     => self::f( 'dashicons-admin-settings', __( 'Modifier preselects', 'wp-easycart' ), __( 'Pre-fill modifiers such as engraving text, gift wrap and swatches — not just variations.', 'wp-easycart' ) ),
					'codes'         => self::f( 'dashicons-tag', __( 'Auto-applied coupon & offer codes', 'wp-easycart' ), __( 'Attach codes to the link so the discount is already applied when the cart opens.', 'wp-easycart' ) ),
					'limits'        => self::f( 'dashicons-clock', __( 'Expiry dates & use limits', 'wp-easycart' ), __( 'Run time-boxed promotions or cap a link at a set number of redemptions.', 'wp-easycart' ) ),
					'qr'            => self::f( 'dashicons-smartphone', __( 'Print-ready QR codes', 'wp-easycart' ), __( 'Download a high-resolution QR code for packaging, flyers, and in-store signage.', 'wp-easycart' ) ),
					'conversions'   => self::f( 'dashicons-chart-bar', __( 'Conversion tracking', 'wp-easycart' ), __( 'See how many orders each link produced, right in the list.', 'wp-easycart' ) ),
				),
			),
			'products' => array(
				'title'    => __( 'Advanced Product Tools', 'wp-easycart' ),
				'headline' => __( 'Do more with every product', 'wp-easycart' ),
				'lede'     => __( 'Variation inventory, tiered and B2B pricing, and richer galleries — all managed from this list.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-products',
				'docs'     => 'https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=products',
				'features' => array(
					'variants'     => self::f( 'dashicons-randomize', __( 'Variation inventory & pricing', 'wp-easycart' ), __( 'Track stock and set a price per size, color, or any option combination.', 'wp-easycart' ) ),
					'modifiers'    => self::f( 'dashicons-admin-settings', __( 'Product modifiers', 'wp-easycart' ), __( 'Text, number, date and file inputs, checkboxes, radios and quantity grids, each with its own price.', 'wp-easycart' ) ),
					'volume'       => self::f( 'dashicons-chart-bar', __( 'Volume pricing tiers', 'wp-easycart' ), __( 'Buy 10 save 5%, buy 50 save 15% — tiers shown on the product page.', 'wp-easycart' ) ),
					'b2b'          => self::f( 'dashicons-groups', __( 'B2B role pricing', 'wp-easycart' ), __( 'Wholesale and trade prices by customer role; require login to see them.', 'wp-easycart' ) ),
					'advanced'     => self::f( 'dashicons-tag', __( 'Advanced pricing display', 'wp-easycart' ), __( 'Price ranges, custom price labels, and login-to-view pricing.', 'wp-easycart' ) ),
					'images'       => self::f( 'dashicons-format-gallery', __( 'Image manager', 'wp-easycart' ), __( 'Media library galleries, per-option image sets, and hosted video.', 'wp-easycart' ) ),
					'stock_notify' => self::f( 'dashicons-bell', __( 'Back-in-stock alerts', 'wp-easycart' ), __( 'Let shoppers subscribe to a sold-out product and email them when it returns.', 'wp-easycart' ) ),
					/* 6.0.9: the product editor's Shipping section ( the zone limit's lock, D6 of the product shipping plan ). */
					'ship_zones'   => self::f( 'dashicons-location', __( 'Ship to some zones only', 'wp-easycart' ), __( 'Limit a product to the shipping zones it can go to, such as Lower 48 States.', 'wp-easycart' ) ),
				),
			),
			'reports' => array(
				'title'    => __( 'Reporting', 'wp-easycart' ),
				'headline' => __( 'See what is selling, to whom, and what you are leaving behind', 'wp-easycart' ),
				/* translators: %s: plan name, Pro/Premium, Pro or Premium. */
				/* 6.0.2: each feature below is a Reports tab or tool WP EasyCart PRO 6.0.2 draws ( wp_easycart_reports::tabs() ). */
				'lede'        => sprintf( __( 'The free reports show your totals and taxes. %s breaks them down by product, customer, code, source and day, shows profit and shipping times, and mails you a summary.', 'wp-easycart' ), $plan ),
				'plan'        => 'pro',
				'min_version' => '6.0.2',
				'icon'        => 'dashicons-chart-line',
				'docs'        => 'https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=reports',
				'features'    => array(
					'products'      => self::f( 'dashicons-products', __( 'Products', 'wp-easycart' ), __( 'Views, add to cart, units, sales and conversion per product, days of stock left, and what has not sold in 60 days.', 'wp-easycart' ) ),
					'customers'     => self::f( 'dashicons-groups', __( 'Customers', 'wp-easycart' ), __( 'New and returning customers, repeat rate, top customers, lifetime value and monthly cohorts.', 'wp-easycart' ) ),
					'coupons'       => self::f( 'dashicons-tickets-alt', __( 'Codes', 'wp-easycart' ), __( 'Uses, discount given and sales for every coupon and offer code.', 'wp-easycart' ) ),
					'abandoned'     => self::f( 'dashicons-cart', __( 'Carts', 'wp-easycart' ), __( 'The checkout funnel step by step, carts left behind, and what reminders brought back.', 'wp-easycart' ) ),
					'sources'       => self::f( 'dashicons-chart-pie', __( 'Sources', 'wp-easycart' ), __( 'Visits, orders, sales and conversion by where shoppers came from, AI assistants included.', 'wp-easycart' ) ),
					'profit'        => self::f( 'dashicons-money-alt', __( 'Profit', 'wp-easycart' ), __( 'Sales less product cost and discounts, with the margin of every product.', 'wp-easycart' ) ),
					'fulfillment'   => self::f( 'dashicons-car', __( 'Fulfillment', 'wp-easycart' ), __( 'How long orders take from payment to shipping, week by week, and what is waiting now.', 'wp-easycart' ) ),
					'searches'      => self::f( 'dashicons-search', __( 'Searches', 'wp-easycart' ), __( 'What shoppers search your store for, and the searches that find nothing.', 'wp-easycart' ) ),
					'subscriptions' => self::f( 'dashicons-update', __( 'Subscriptions', 'wp-easycart' ), __( 'Monthly recurring revenue, new subscriptions, cancellations and churn.', 'wp-easycart' ) ),
					'bookings'      => array_merge( self::f( 'dashicons-calendar-alt', __( 'Bookings', 'wp-easycart' ), __( 'How much of your time and places was booked, no-shows, cancellations and how far ahead customers book, by product and resource.', 'wp-easycart' ) ), array( 'min_version' => '6.0.8' ) ),
					'digest'        => self::f( 'dashicons-email-alt', __( 'Daily, weekly or monthly summaries', 'wp-easycart' ), __( 'Your numbers by email, with top products, codes, recovered carts and low stock.', 'wp-easycart' ) ),
					'views'         => self::f( 'dashicons-star-filled', __( 'Saved views', 'wp-easycart' ), __( 'Keep the reports you open every week, with their dates and filters, one click away.', 'wp-easycart' ) ),
					'export'        => self::f( 'dashicons-download', __( 'CSV for every report and a research export', 'wp-easycart' ), __( 'Download any table, or every order, line, payment, refund, customer and daily count at once.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.2: every store records where each order came from; the orders list shows it, the rest needs WP EasyCart PRO 6.0.2. */
			'order_sources' => array(
				'title'       => __( 'Order sources', 'wp-easycart' ),
				'headline'    => __( 'See which channels bring your sales, ChatGPT included', 'wp-easycart' ),
				/* translators: %s: plan name, Pro/Premium, Pro or Premium. */
				'lede'        => sprintf( __( 'Every order already records where it came from. %s shows each visit on the order and adds up sales by source on Reports, with AI assistants named.', 'wp-easycart' ), $plan ),
				'plan'        => 'pro',
				'min_version' => '6.0.2',
				'icon'        => 'dashicons-chart-pie',
				'features'    => array(
					'reports'   => self::f( 'dashicons-chart-bar', __( 'Sales by source', 'wp-easycart' ), __( 'Sales, orders and average order value by source on Reports, with ChatGPT, Perplexity, Gemini, Copilot and Claude named.', 'wp-easycart' ) ),
					'details'   => self::f( 'dashicons-location', __( 'Every visit on the order', 'wp-easycart' ), __( 'The first and latest visit, days to order, number of visits, landing page and campaign tags.', 'wp-easycart' ) ),
					'filter'    => self::f( 'dashicons-filter', __( 'Filter orders by source', 'wp-easycart' ), __( 'Show only the orders from AI assistants, ads or email, or search by campaign.', 'wp-easycart' ) ),
					'export'    => self::f( 'dashicons-download', __( 'Sources in the order export', 'wp-easycart' ), __( 'Source, campaign, medium and landing page columns in the orders CSV.', 'wp-easycart' ) ),
					'customers' => self::f( 'dashicons-admin-users', __( 'How each customer found you', 'wp-easycart' ), __( 'The source of a customer\'s first order on their customer screen.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.2: the Pro parts of the Elementor integration ( admin/elementor, wp_easycart_elementor_pro_feature() ). */
			'elementor'       => array(
				'title'       => __( 'Store design in Elementor', 'wp-easycart' ),
				'headline'    => __( 'Design every step of the sale in Elementor', 'wp-easycart' ),
				/* translators: %s: plan name, Pro/Premium, Pro or Premium. */
				'lede'        => sprintf( __( '%s adds checkout layout choices ( where the order summary sits, which parts show, your own text between sections ), a side cart that opens when a shopper adds a product, and layouts for single products and categories.', 'wp-easycart' ), $plan ),
				'plan'        => 'pro',
				'min_version' => '6.0.2',
				'icon'        => 'dashicons-layout',
				'features'    => array(
					'checkout_sections'  => self::f( 'dashicons-feedback', __( 'Checkout layout choices', 'wp-easycart' ), __( 'Put the order summary beside, above or below the checkout, hide the parts you don\'t use, and add your own text between the checkout sections.', 'wp-easycart' ) ),
					'side_cart'          => self::f( 'dashicons-cart', __( 'Side cart', 'wp-easycart' ), __( 'A cart that slides in when a shopper adds a product, with a free-shipping progress bar.', 'wp-easycart' ) ),
					'template_overrides' => self::f( 'dashicons-admin-page', __( 'Layouts for one product or category', 'wp-easycart' ), __( 'Give a single product or category its own Elementor layout, on top of the store-wide templates.', 'wp-easycart' ) ),
					/* 6.0.3: the Pricing Table widget ( a plan group's table ). */
					'plan_tables'        => array_merge( self::f( 'dashicons-grid-view', __( 'Pricing tables', 'wp-easycart' ), __( 'Your subscription tiers side by side, monthly or yearly, as cards or a compare table, styled in Elementor.', 'wp-easycart' ) ), array( 'min_version' => '6.0.3' ) ),
				),
			),
			/* 6.0.2: Settings › Search & AI › Google product feed ( the product markup itself is free ). */
			'google_feed'     => array(
				'title'       => __( 'Google product feed', 'wp-easycart' ),
				'headline'    => __( 'List your products on Google without uploading a thing', 'wp-easycart' ),
				/* translators: %s: plan name, Pro/Premium, Pro or Premium. */
				'lede'        => sprintf( __( '%s keeps a private feed address up to date by itself. Google Merchant Center, Bing and Pinterest fetch it every day, with the same prices and stock as your product pages.', 'wp-easycart' ), $plan ),
				'plan'        => 'pro',
				'min_version' => '6.0.2',
				'icon'        => 'dashicons-rss',
				'features'    => array(
					/* 6.0.4: the product editor's Google Shopping tab. */
					'attributes' => self::f( 'dashicons-tag', __( 'Google attributes per product', 'wp-easycart' ), __( 'Google category, color, size, gender, age group and more for each product, so it shows up for the right searches.', 'wp-easycart' ) ),
					'auto'     => self::f( 'dashicons-update', __( 'Updates by itself', 'wp-easycart' ), __( 'Rebuilt every night and within the hour after product or stock changes, so products never expire in Merchant Center.', 'wp-easycart' ) ),
					'match'    => self::f( 'dashicons-yes-alt', __( 'Matches your product pages', 'wp-easycart' ), __( 'Built from the same data as the page, so Google never finds a different price and disapproves the product.', 'wp-easycart' ) ),
					'variants' => self::f( 'dashicons-randomize', __( 'Every variation listed', 'wp-easycart' ), __( 'Each size and color with its own price, stock, image and a link that opens it already chosen.', 'wp-easycart' ) ),
					'connect'  => self::f( 'dashicons-admin-links', __( 'Connect Merchant Center', 'wp-easycart' ), __( 'Add the feed in one step and see active, pending and disapproved products with the top problems.', 'wp-easycart' ) ),
					'channels' => self::f( 'dashicons-share', __( 'Bing and Pinterest too', 'wp-easycart' ), __( 'The same address works in Microsoft Merchant Center, and a tab-separated copy for Pinterest catalogs.', 'wp-easycart' ) ),
					'health'   => self::f( 'dashicons-heart', __( 'What to fix', 'wp-easycart' ), __( 'Products left out and why, missing or wrong barcodes, and images too small for Google.', 'wp-easycart' ) ),
				),
			),
			'orders' => array(
				'title'    => __( 'Order tools', 'wp-easycart' ),
				'headline' => __( 'Fix, refund and follow up without leaving the order', 'wp-easycart' ),
				'lede'     => __( 'Edit any part of an order, refund through your gateway, print labels, and see exactly what happened and when.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-clipboard',
				'docs'     => 'https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=orders',
				'features' => array(
					'edit_details' => self::f( 'dashicons-edit', __( 'Edit customer, addresses & date', 'wp-easycart' ), __( 'Fix a typo in the shipping address, change the email, or correct the order date — in a drawer, not a new order.', 'wp-easycart' ) ),
					'lines'        => self::f( 'dashicons-list-view', __( 'Add, edit & remove line items', 'wp-easycart' ), __( 'Swap a size, change a quantity or add a forgotten item; totals recalculate.', 'wp-easycart' ) ),
					'refunds'      => self::f( 'dashicons-undo', __( 'Refunds through your gateway', 'wp-easycart' ), __( 'Full or partial, per line or by amount, sent straight to Stripe, Square, PayPal or Authorize.net.', 'wp-easycart' ) ),
					'totals'       => self::f( 'dashicons-money-alt', __( 'Adjust totals', 'wp-easycart' ), __( 'Change shipping, tax or discounts on an existing order.', 'wp-easycart' ) ),
					'payments'     => array_merge( self::f( 'dashicons-money-alt', __( 'Deposits and payments', 'wp-easycart' ), __( 'Record a deposit or a payment you took outside the store; the order shows what is still due.', 'wp-easycart' ) ), array( 'min_version' => '6.0.7' ) ),
					'labels'       => self::f( 'dashicons-printer', __( 'Shipping labels', 'wp-easycart' ), __( 'Buy and print a label from the order; tracking fills in and the shopper is emailed.', 'wp-easycart' ) ),
					'history'      => self::f( 'dashicons-backup', __( 'Full order log', 'wp-easycart' ), __( 'Status changes, payments, refunds, emails sent and staff notes on one timeline.', 'wp-easycart' ) ),
					'emails'       => self::f( 'dashicons-email-alt', __( 'Custom emails & tags', 'wp-easycart' ), __( 'Write the shopper a one-off email from the order, and tag orders for your own workflow.', 'wp-easycart' ) ),
				),
			),
			'inventory' => array(
				'title'    => __( 'Inventory tools', 'wp-easycart' ),
				'headline' => __( 'Know where every unit went', 'wp-easycart' ),
				'lede'     => __( 'Adjust stock with a reason, see the full history, get warned before you sell out, and update hundreds of items at once.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-archive',
				'docs'     => 'https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=inventory',
				'features' => array(
					'adjust'   => self::f( 'dashicons-plus-alt', __( 'Adjust stock with a reason', 'wp-easycart' ), __( 'Received, damaged, counted, returned — add or remove units and say why, instead of overwriting the number.', 'wp-easycart' ) ),
					'history'  => self::f( 'dashicons-backup', __( 'Movement history', 'wp-easycart' ), __( 'Every sale, refund and adjustment on a timeline per product, with who did it and when.', 'wp-easycart' ) ),
					'reorder'  => self::f( 'dashicons-flag', __( 'Reorder points & low-stock digest', 'wp-easycart' ), __( 'Set a threshold per item and get a daily email listing what needs reordering.', 'wp-easycart' ) ),
					'bulk'     => self::f( 'dashicons-edit', __( 'Bulk update', 'wp-easycart' ), __( 'Select any number of rows and set, add or subtract quantity for all of them in one go.', 'wp-easycart' ) ),
					'import'   => self::f( 'dashicons-upload', __( 'CSV import', 'wp-easycart' ), __( 'Export, count in a spreadsheet, import — the fastest way to do a full stock take.', 'wp-easycart' ) ),
					'variants' => self::f( 'dashicons-randomize', __( 'Stock per variation', 'wp-easycart' ), __( 'Track Red / Small separately from Red / Large, on the product and in this list.', 'wp-easycart' ) ),
				),
			),
			'paypal_express' => array(
				'title'    => __( 'PayPal Express', 'wp-easycart' ),
				'headline' => __( 'Add PayPal Express to checkout', 'wp-easycart' ),
				'lede'     => __( 'One more way to pay means fewer shoppers bouncing at the last step.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-money',
				'docs'     => 'https://docs.wpeasycart.com/docs/administrative-console-guide/paypal-payment-settings/', // 6.0.2: the docs site page ( wp_easycart_admin_online_docs )
				'features' => array(
					'express'  => self::f( 'dashicons-money', __( 'PayPal Express buttons', 'wp-easycart' ), __( 'Fast checkout for PayPal account holders.', 'wp-easycart' ) ),
					/* 6.0.2: the locked buttons on the PayPal panel ( admin/template/settings/payments/paypal.php ) open these. */
					'venmo'    => self::f( 'dashicons-smartphone', __( 'Venmo button', 'wp-easycart' ), __( 'Shoppers in the US pay with Venmo.', 'wp-easycart' ) ),
					'card'     => self::f( 'dashicons-id', __( 'Debit or credit card button', 'wp-easycart' ), __( 'Shoppers pay by card without a PayPal account.', 'wp-easycart' ) ),
					'paylater' => self::f( 'dashicons-calendar-alt', __( 'Pay Later', 'wp-easycart' ), __( 'PayPal’s pay-in-installments offers, where PayPal has them.', 'wp-easycart' ) ),
					'cart'     => self::f( 'dashicons-cart', __( 'PayPal on the cart page', 'wp-easycart' ), __( 'Shoppers check out with PayPal straight from the cart.', 'wp-easycart' ) ),
					'gateways' => self::f( 'dashicons-admin-plugins', __( '20+ gateways', 'wp-easycart' ), __( 'Stripe, Square, Authorize.net, and more.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.7: Store setup › Payments ( the Another gateway card, wallets, local ways to pay, Amazon Pay, Square's stock and gift cards ). */
			'payments' => array(
				'title'    => __( 'More ways to pay', 'wp-easycart' ),
				'headline' => __( 'Take payments the way your shoppers like to pay', 'wp-easycart' ),
				'lede'     => __( 'Every gateway, the wallets on their phones and the ways to pay in their country, with no WP EasyCart fee on each sale.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-money-alt',
				'docs'     => 'https://docs.wpeasycart.com/docs/administrative-console-guide/payments-setup/',
				'features' => array(
					'gateways'  => self::f( 'dashicons-admin-plugins', __( '30+ more gateways', 'wp-easycart' ), __( 'The gateways stores in your country use, such as Authorize.net, Moneris, eWAY and NMI.', 'wp-easycart' ) ),
					'wallets'   => self::f( 'dashicons-smartphone', __( 'Apple Pay, Google Pay and Link', 'wp-easycart' ), __( 'With Stripe or Square: shoppers pay with the wallet on their phone or in their browser.', 'wp-easycart' ) ),
					'methods'   => self::f( 'dashicons-bank', __( 'Local ways to pay', 'wp-easycart' ), __( 'Klarna, Afterpay, iDEAL, SEPA and more through Stripe, where the shopper qualifies.', 'wp-easycart' ) ),
					'amazonpay' => self::f( 'dashicons-cart', __( 'Amazon Pay', 'wp-easycart' ), __( 'Shoppers pay with the address and card in their Amazon account.', 'wp-easycart' ) ),
					'square'    => self::f( 'dashicons-update', __( 'Square stock and gift cards', 'wp-easycart' ), __( 'Stock that follows Square, and the gift cards you sell at your register.', 'wp-easycart' ) ),
					'nofee'     => self::f( 'dashicons-yes-alt', __( 'No WP EasyCart fee', 'wp-easycart' ), __( 'Stripe, Square and PayPal take no 2% WP EasyCart fee on Pro and Premium.', 'wp-easycart' ) ),
				),
			),
			/* 6.0.7: Store setup › Checkout and accounts. */
			'checkout' => array(
				'title'    => __( 'A faster checkout', 'wp-easycart' ),
				'headline' => __( 'Checkout on one page', 'wp-easycart' ),
				'lede'     => __( 'Contact, shipping and payment together, with no page loads between them, and the questions your store needs.', 'wp-easycart' ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-cart',
				'docs'     => 'https://docs.wpeasycart.com/docs/administrative-console-guide/checkout-settings/',
				'features' => array(
					'onepage' => self::f( 'dashicons-align-wide', __( 'One-page checkout', 'wp-easycart' ), __( 'Shoppers enter their details, pick shipping and pay on one page, with items changeable in the order summary.', 'wp-easycart' ) ),
					'fields'  => self::f( 'dashicons-forms', __( 'Checkout fields', 'wp-easycart' ), __( 'Questions of your own, such as a delivery date, a gift message or a PO number, kept with the order.', 'wp-easycart' ) ),
					'nofee'   => self::f( 'dashicons-yes-alt', __( 'No WP EasyCart fee', 'wp-easycart' ), __( 'Stripe, Square and PayPal take no 2% WP EasyCart fee on Pro and Premium.', 'wp-easycart' ) ),
				),
			),
		);

		foreach ( array( 'ups' => 'UPS', 'usps' => 'USPS', 'fedex' => 'FedEx', 'dhl' => 'DHL', 'canada_post' => 'Canada Post', 'australia_post' => 'Australia Post' ) as $key => $name ) {
			$catalog[ 'shipping_' . $key ] = array(
				'title'    => $name,
				'headline' => sprintf( __( 'Charge exact %s rates at checkout', 'wp-easycart' ), $name ),
				'lede'     => sprintf( __( 'Live %s quotes replace flat-rate guesswork — stop under- or over-charging for shipping.', 'wp-easycart' ), $name ),
				'plan'     => 'pro',
				'icon'     => 'dashicons-airplane',
				'docs'     => 'https://docs.wpeasycart.com/wp-easycart-administrative-console-guide/?section=shipping-settings',
				'features' => array(
					'live'     => self::f( 'dashicons-airplane', sprintf( __( 'Live %s rates', 'wp-easycart' ), $name ), __( 'Based on weight, dimensions, and destination.', 'wp-easycart' ) ),
					'services' => self::f( 'dashicons-editor-ul', __( 'Several service levels', 'wp-easycart' ), __( 'Ground, 2-day, overnight — shopper picks.', 'wp-easycart' ) ),
					'carriers' => self::f( 'dashicons-admin-site-alt3', __( 'All carriers', 'wp-easycart' ), __( 'UPS, USPS, FedEx, DHL, Canada Post, Australia Post.', 'wp-easycart' ) ),
					'labels'   => self::f( 'dashicons-printer', __( 'Labels ( Premium )', 'wp-easycart' ), __( 'ShipStation integration and label printing.', 'wp-easycart' ) ),
				),
			);
		}

		/* 6.0.2: these Order documents features need WP EasyCart PRO 6.0.2; a 6.0.1 store is asked to update, not sold a plan. */
		foreach ( array( 'gifts', 'rules', 'invoicing', 'b2b', 'downloads', 'new_order', 'invoice_email' ) as $wpec_602_feature ) {
			if ( isset( $catalog['documents']['features'][ $wpec_602_feature ] ) ) {
				$catalog['documents']['features'][ $wpec_602_feature ]['min_version'] = '6.0.2';
			}
		}

		$catalog = apply_filters( 'wp_easycart_upsell_catalog', $catalog );
		return $catalog;
	}

	public static function resolve_context( $context = '' ) {
		$catalog = self::catalog();
		$context = is_string( $context ) ? str_replace( '-', '_', $context ) : '';
		if ( ! isset( $catalog[ $context ] ) ) {
			$hook = current_action();
			$context = ( $hook && isset( self::$hook_map[ $hook ] ) ) ? self::$hook_map[ $hook ] : '';
		}
		if ( '' === $context && isset( $_GET['subpage'] ) ) {
			$sub = str_replace( '-', '_', sanitize_key( $_GET['subpage'] ) );
			if ( in_array( $sub, array( 'shipping_settings', 'shipping_rates' ), true ) ) {
				$context = 'shipping_ups';
			} else if ( isset( $catalog[ $sub ] ) ) {
				$context = $sub;
			}
		}
		$context = apply_filters( 'wp_easycart_upsell_context', $context );
		return isset( $catalog[ $context ] ) ? $context : 'default';
	}

	public static function entry( $context ) {
		$context = self::resolve_context( $context );
		$catalog = self::catalog();
		$e = $catalog[ $context ];
		$e['key']       = $context;
		$e['badge']     = self::plan_badge( isset( $e['plan'] ) ? $e['plan'] : 'pro' );
		$e['headline']  = isset( $e['headline'] ) ? $e['headline'] : $e['title'];
		$e['stat_line'] = self::stat_line( $context );
		$e['pro_url']   = self::plan_url( 'pro', $context );
		$e['prem_url']  = self::plan_url( 'premium', $context );
		/* 6.0.2: a Premium context ( the extensions ) offers only Premium, worded for this store: get it, upgrade a Pro
		   license or a trial, or renew. upgrade-screen.php and upsell.js hide the Pro card and the trial link for it. */
		if ( isset( $e['plan'] ) && 'premium' === $e['plan'] && class_exists( 'wp_easycart_admin_edition' ) ) {
			$offer           = wp_easycart_admin_edition::premium_offer();
			$e['offer_mode'] = $offer['mode'];
			$e['prem_title'] = '' !== $offer['title'] ? $offer['title'] : __( 'Premium', 'wp-easycart' );
			$e['prem_desc']  = $offer['desc'];
			$e['prem_cta']   = '' !== $offer['cta'] ? $offer['cta'] : __( 'Get Premium', 'wp-easycart' );
			$e['pro_url']    = $e['prem_url']; /* upsell.js opens pro_url when no popup is on the page */
		}
		/* 6.0.6: on the Free plan a Pro feature leads with the free trial, the plans a line under it ( upgrade-screen.php and upsell.js
		   under .is-trial ). A Premium feature, a trial, a lapsed license and a site that had a key keep the plans. */
		$e['trial'] = ( ! isset( $e['plan'] ) || 'premium' !== $e['plan'] ) && class_exists( 'wp_easycart_admin_edition' ) && wp_easycart_admin_edition::offers_trial();
		/* 6.0.1: only a newer WP EasyCart PRO is missing, so the popup asks for the update instead of offering the plans. */
		$e['update_version'] = self::update_version( $context );
		$e['update']         = ( '' !== $e['update_version'] );
		$e['update_url']     = self_admin_url( 'plugins.php' );
		$e['update_badge']   = __( 'Update', 'wp-easycart' );
		$e['update_text']    = self::update_text( $e['update_version'] );
		/* A feature can need a newer PRO than the rest of its context ( its own min_version ). */
		foreach ( ( isset( $e['features'] ) && is_array( $e['features'] ) ) ? $e['features'] : array() as $feature_key => $feature ) {
			if ( ! empty( $feature['min_version'] ) ) {
				$e['features'][ $feature_key ]['update_version'] = self::update_version( $context, $feature_key );
				$e['features'][ $feature_key ]['update_text']    = self::update_text( $e['features'][ $feature_key ]['update_version'] );
			}
		}
		return $e;
	}

	/**
	 * The popup sentence asking for a WP EasyCart PRO update.
	 *
	 * @since 6.0.1
	 * @param string $version The version needed.
	 * @return string
	 */
	private static function update_text( $version ) {
		/* translators: %s: WP EasyCart PRO version number. */
		return sprintf( __( 'This comes with the WP EasyCart PRO plugin already on this site. Update the plugin to version %s or newer to use it.', 'wp-easycart' ), $version );
	}

	/**
	 * The WP EasyCart PRO version a context's features need when the PRO on this site is older ( the feature's own
	 * min_version, else the catalog entry's, or the oldest PRO this release loads ), else ''. The store then lacks
	 * nothing but an update, so its locked controls ask for the update instead of naming a plan and offering it for sale.
	 *
	 * @since 6.0.1
	 * @param string $context Catalog key.
	 * @param string $feature Optional feature key in that entry.
	 * @return string
	 */
	public static function update_version( $context, $feature = '' ) {
		if ( ! class_exists( 'wp_easycart_admin_pro_gate' ) ) {
			return '';
		}
		if ( wp_easycart_admin_pro_gate::is_outdated() ) {
			return wp_easycart_admin_pro_gate::MIN_PRO_VERSION;
		}
		$catalog = self::catalog();
		$context = self::resolve_context( $context );
		$min     = isset( $catalog[ $context ]['min_version'] ) ? (string) $catalog[ $context ]['min_version'] : '';
		if ( '' !== $feature && ! empty( $catalog[ $context ]['features'][ $feature ]['min_version'] ) ) {
			$min = (string) $catalog[ $context ]['features'][ $feature ]['min_version'];
		}
		if ( '' === $min ) {
			return '';
		}
		$gate = wp_easycart_admin_pro_gate::evaluate( array( 'min_version' => $min ) );
		return ( isset( $gate['state'] ) && 'update' === $gate['state'] ) ? $min : '';
	}

	/**
	 * Chip text for a locked control: Update when only a newer WP EasyCart PRO is missing, otherwise the store's plan.
	 *
	 * @since 6.0.1
	 * @param string $context Catalog key.
	 * @param string $plan    pro|premium.
	 * @param string $feature Optional feature key in that entry.
	 * @return string
	 */
	public static function badge_for( $context, $plan = 'pro', $feature = '' ) {
		if ( '' !== self::update_version( $context, $feature ) ) {
			return __( 'Update', 'wp-easycart' );
		}
		return self::plan_badge( $plan );
	}

	/**
	 * The class a plan chip adds when its words are not a plan ( badge_for(), the settings engine's locked_badge() ): every plan
	 * chip has one look ( --ecv2-plan-bg / --ecv2-plan-fg, admin-v2.css ), and Update and Renew keep the look they had.
	 *
	 * @since 6.0.7
	 * @param string $text The chip's words.
	 * @return string 'is-update', 'is-renew' or ''.
	 */
	public static function chip_state( $text ) {
		if ( __( 'Update', 'wp-easycart' ) === $text ) {
			return 'is-update';
		}
		if ( __( 'Renew', 'wp-easycart' ) === $text ) {
			return 'is-renew';
		}
		return '';
	}

	public static function entries_for_js() {
		$out = array();
		foreach ( array_keys( self::catalog() ) as $key ) {
			$out[ $key ] = self::entry( $key );
		}
		return $out;
	}

	public static function plan_url( $plan, $context = 'default' ) {
		/* A registered license changes the destination: a lapsed paid license renews in the WP EasyCart account ( where a Pro
		 * license can also change its plan to Premium ), an ended trial chooses a plan on the pricing page. 6.0.5: the one-time
		 * renewal and trial upgrade products are retired with the AutoPay plans. */
		if ( function_exists( 'wp_easycart_admin_license' ) ) {
			$ld = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::license_data() : wp_easycart_admin_license()->license_data; /* 6.0.5: this site's license only */
			if ( $ld && ! empty( $ld->support_end_date ) && self::days_until( strtotime( $ld->support_end_date ) ) <= 0 ) {
				if ( ! empty( $ld->is_trial ) ) {
					return class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::trial_url( $plan ) : self::PRICING_URL;
				}
				return class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::renew_url() : 'https://www.wpeasycart.com/my-account/';
			}
		}
		/* 6.0.2: Premium goes to the store's own Premium offer ( wp_easycart_admin_edition::premium_offer(): the account's Change plan
		   for a licensed Pro store, the pricing page for a trial and everyone else ). */
		if ( 'premium' === $plan && class_exists( 'wp_easycart_admin_edition' ) ) {
			return apply_filters( 'wp_easycart_upgrade_premium_url', wp_easycart_admin_edition::premium_url() );
		}
		$page = isset( $_GET['subpage'] ) ? sanitize_key( $_GET['subpage'] ) : ( isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '' );
		$url  = add_query_arg( array( 'upsell' => ( 'premium' === $plan ? 6 : 5 ), 'upsellpage' => $page, 'upsellctx' => $context ), self::PRICING_URL );
		return apply_filters( 'premium' === $plan ? 'wp_easycart_upgrade_premium_url' : 'wp_easycart_upgrade_pro_url', $url );
	}

	public static function pro_installed_inactive() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return ( file_exists( WP_PLUGIN_DIR . '/wp-easycart-pro/wp-easycart-admin-pro.php' ) || file_exists( EC_PLUGIN_DIRECTORY . '-pro/wp-easycart-admin-pro.php' ) ) && ! is_plugin_active( 'wp-easycart-pro/wp-easycart-admin-pro.php' ); // 6.0.2: by the plugins folder too
	}

	/** onclick handler string for any locked control. */
	public static function onclick( $context, $feature = '' ) {
		return 'ecdv2_upsell( { context: \'' . esc_js( $context ) . '\', feature: \'' . esc_js( $feature ) . '\' } ); return false;';
	}

	/**
	 * onclick for a link that keeps its own address ( the pricing page ): the popup where the page has it, so the Free plan is
	 * offered the trial first ( 6.0.6 ), else the link is followed.
	 *
	 * @since 6.0.6
	 * @param string $context Catalog key.
	 * @param string $feature Optional feature key in that entry.
	 * @return string
	 */
	public static function onclick_soft( $context, $feature = '' ) {
		return 'if ( window.ecdv2_upsell ) { ecdv2_upsell( { context: \'' . esc_js( $context ) . '\', feature: \'' . esc_js( $feature ) . '\' } ); return false; }';
	}

	/* ------------------------------------------------------------------ */
	/* Renderers                                                           */
	/* ------------------------------------------------------------------ */

	/** Clickable feature grid ( the Cart Links strip ), reusable anywhere. */
	public static function print_feature_strip( $context, $with_header = true, $override = array() ) {
		$e = self::entry( $context );
		$headline = isset( $override['headline'] ) ? $override['headline'] : $e['headline'];
		$lede     = isset( $override['lede'] ) ? $override['lede'] : $e['lede'];
		$badge    = isset( $override['badge'] ) ? $override['badge'] : $e['badge'];
		echo '<div class="ecv2-cl-upsell' . ( ! empty( $override['tone'] ) ? ' is-' . esc_attr( $override['tone'] ) : '' ) . '" data-upsell-context="' . esc_attr( $e['key'] ) . '">';
		if ( $with_header ) {
			echo '<div class="ecv2-cl-upsell-head">';
			echo '<span class="ecv2-cl-pro-badge">' . esc_html( $badge ) . '</span>';
			echo '<div class="ecv2-cl-upsell-copy"><strong>' . esc_html( $headline ) . '</strong> <span>' . esc_html( $lede ) . '</span></div>';
			if ( ! empty( $override['cta_url'] ) ) {
				echo '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="' . esc_url( $override['cta_url'] ) . '" target="_blank">' . esc_html( ! empty( $override['cta_label'] ) ? $override['cta_label'] : __( 'Renew now', 'wp-easycart' ) ) . '</a>';
			} else {
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" onclick="' . self::onclick( $e['key'] ) . '">' . esc_html__( 'See what\'s included', 'wp-easycart' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self::onclick() builds the handler from esc_js() values.
			}
			echo '</div>';
		}
		echo '<div class="ecv2-cl-upsell-grid">';
		foreach ( $e['features'] as $key => $f ) {
			echo '<button type="button" class="ecv2-cl-upsell-feature" data-feature="' . esc_attr( $key ) . '" onclick="' . self::onclick( $e['key'], $key ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self::onclick() builds the handler from esc_js() values; $key is a catalog() array key.
			echo '<span class="dashicons ' . esc_attr( $f['icon'] ) . '"></span>';
			echo '<span class="ecv2-cl-upsell-feature-text"><strong>' . esc_html( $f['title'] ) . '</strong><span>' . esc_html( $f['desc'] ) . '</span></span>';
			echo '<span class="dashicons dashicons-lock ecv2-cl-upsell-lock"></span>';
			echo '</button>';
		}
		echo '</div></div>';
	}

	/**
	 * Locked-page recreation: a real-looking page header, the feature strip,
	 * then a soft-locked mock of the live UI so the user SEES the feature
	 * instead of reading about it. Any click opens the popup.
	 */
	public static function print_locked_page( $context ) {
		$e = self::entry( $context );
		$ctx = $e['key'];
		echo '<div class="ecv2-wrap ecv2-locked-page" data-upsell-context="' . esc_attr( $ctx ) . '">';

		/* Inside the admin shell, wp_easycart_pro_check() has already printed the "installed but not activated" banner above the content. */
		if ( self::pro_installed_inactive() && ! did_action( 'wp_easycart_admin_messages' ) ) {
			echo '<div class="ecv2-upsell-notice"><span class="dashicons dashicons-info-outline"></span><span>' . esc_html__( 'WP EasyCart PRO, the plugin that runs Pro and Premium licenses, is already installed on this site. It just needs to be switched on.', 'wp-easycart' ) . '</span><a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( wp_easycart_admin()->get_pro_activation_link() ) . '">' . esc_html__( 'Activate WP EasyCart PRO', 'wp-easycart' ) . '</a></div>';
		}

		echo '<div class="ecv2-page-header">';
		echo '<div class="ecv2-page-header-left"><span class="dashicons ' . esc_attr( isset( $e['icon'] ) ? $e['icon'] : 'dashicons-lock' ) . ' ecv2-page-header-icon"></span><h2 class="ecv2-page-title">' . esc_html( $e['title'] ) . '</h2><span class="ecv2-cl-pro-badge">' . esc_html( $e['badge'] ) . '</span></div>';
		echo '<div class="ecv2-page-header-right"><button type="button" class="ecv2-btn ecv2-btn-primary" onclick="' . self::onclick( $ctx ) . '"><span class="dashicons dashicons-lock"></span> + ' . esc_html( isset( $e['new_label'] ) ? $e['new_label'] : __( 'New', 'wp-easycart' ) ) . '</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self::onclick() builds the handler from esc_js() values.
		echo '</div>';

		if ( '' !== $e['stat_line'] ) {
			echo '<p class="ecv2-page-intro ecv2-upsell-stat-inline"><span class="dashicons dashicons-chart-line"></span> ' . esc_html( $e['stat_line'] ) . '</p>';
		}

		self::print_feature_strip( $ctx );

		$method = 'preview_' . $ctx;
		if ( method_exists( __CLASS__, $method ) ) {
			echo '<div class="ecv2-locked-preview" onclick="' . self::onclick( $ctx ) . '" role="button" tabindex="0">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self::onclick() builds the handler from esc_js() values.
			echo '<div class="ecv2-locked-preview-tag"><span class="dashicons dashicons-visibility"></span> ' . esc_html__( 'Preview with sample data', 'wp-easycart' ) . '</div>';
			call_user_func( array( __CLASS__, $method ), $e );
			/* translators: %s: the locked feature, e.g. Offers. */
			$veil = ( ! empty( $e['trial'] ) && empty( $e['update'] ) ) ? sprintf( __( 'Try %s free', 'wp-easycart' ), $e['title'] ) : sprintf( __( 'Unlock %s', 'wp-easycart' ), $e['title'] );
			echo '<div class="ecv2-locked-preview-veil"><span class="ecv2-btn ecv2-btn-primary"><span class="dashicons dashicons-lock"></span> ' . esc_html( $veil ) . '</span></div>';
			echo '</div>';
		}

		do_action( 'wp_easycart_upsell_locked_page_end', $e );
		echo '</div>';
	}

	/**
	 * Mock of the kitchen display ( the order board ) with sample orders ( 6.0.8 ): the same markup and styles as WP EasyCart PRO's board
	 * ( admin/css/order-board-v2.css ), nothing live.
	 *
	 * @param array $e Catalog entry.
	 */
	private static function preview_order_board( $e ) {
		$lanes = array(
			'later'     => array(
				'title'   => __( 'Later today', 'wp-easycart' ),
				'tickets' => array(
					array( '1047', __( 'Pickup 7:30 pm', 'wp-easycart' ), __( 'Starts 7:05 pm', 'wp-easycart' ), 'Maria L.', array( array( 2, __( 'Garden salad', 'wp-easycart' ), '' ), array( 1, __( 'Lemonade', 'wp-easycart' ), '' ) ), '' ),
				),
			),
			'new'       => array(
				'title'   => __( 'New', 'wp-easycart' ),
				'tickets' => array(
					array( '1046', __( 'As soon as possible', 'wp-easycart' ), __( '1 min ago', 'wp-easycart' ), 'Jordan P.', array( array( 2, __( 'Smash burger', 'wp-easycart' ), __( 'No onion · add bacon', 'wp-easycart' ) ), array( 1, __( 'Fries', 'wp-easycart' ), __( 'Large', 'wp-easycart' ) ), array( 1, __( 'Oat latte', 'wp-easycart' ), '' ) ), 'accept' ),
				),
			),
			'preparing' => array(
				'title'   => __( 'Preparing', 'wp-easycart' ),
				'tickets' => array(
					array( '1043', __( 'Ready 6:38 pm', 'wp-easycart' ), __( 'Late 2 min', 'wp-easycart' ), 'Priya N.', array( array( 3, __( 'Tacos', 'wp-easycart' ), '' ) ), 'ready' ),
					array( '1044', __( 'Ready 6:44 pm', 'wp-easycart' ), __( '9 min in', 'wp-easycart' ), 'Sam K.', array( array( 1, __( 'Veggie bowl', 'wp-easycart' ), '' ) ), 'ready' ),
				),
			),
			'ready'     => array(
				'title'   => __( 'Ready', 'wp-easycart' ),
				'tickets' => array(
					array( '1041', __( 'Ready since 6:22 pm', 'wp-easycart' ), __( 'Waiting 9 min', 'wp-easycart' ), 'Alex R.', array( array( 1, __( 'Family meal', 'wp-easycart' ), '' ) ), 'picked' ),
				),
			),
		);
		$buttons = array(
			'accept' => __( 'Accept · ready 6:56 pm', 'wp-easycart' ),
			'ready'  => __( 'Ready', 'wp-easycart' ),
			'picked' => __( 'Picked up', 'wp-easycart' ),
		);
		echo '<div class="ecob ecob-sample" aria-hidden="true">';
		echo '<div class="ecob-top"><span class="ecob-loc">' . esc_html__( 'Easton', 'wp-easycart' ) . '</span><span class="ecob-pill"><span class="ecob-dot"></span>' . esc_html__( 'Taking orders · display online', 'wp-easycart' ) . '</span><span class="ecob-pill">' . esc_html__( 'ASAP orders ready in 25 min', 'wp-easycart' ) . '</span><span class="ecob-spacer"></span><span class="ecob-clock">6:31 pm</span></div>';
		echo '<div class="ecob-lanes">';
		foreach ( $lanes as $key => $lane ) {
			echo '<section class="ecob-lane ecob-lane-' . esc_attr( $key ) . '"><h3 class="ecob-lane-h"><span>' . esc_html( $lane['title'] ) . '</span><span class="ecob-n">' . count( $lane['tickets'] ) . '</span></h3>';
			foreach ( $lane['tickets'] as $t ) {
				echo '<article class="ecob-tk is-' . esc_attr( $key ) . ( '1043' === $t[0] ? ' is-late' : '' ) . '"><div class="ecob-tk-head"><span class="ecob-tk-no">#' . esc_html( $t[0] ) . '</span><span class="ecob-tk-when"><b>' . esc_html( $t[1] ) . '</b><br />' . esc_html( $t[2] ) . '</span></div>';
				echo '<div class="ecob-tk-name">' . esc_html( $t[3] ) . '</div><ul class="ecob-items">';
				foreach ( $t[4] as $item ) {
					echo '<li><span class="ecob-q">' . (int) $item[0] . '</span> ' . esc_html( $item[1] ) . ( '' !== $item[2] ? '<span class="ecob-opt">' . esc_html( $item[2] ) . '</span>' : '' ) . '</li>';
				}
				echo '</ul>';
				if ( '' !== $t[5] ) {
					echo '<div class="ecob-acts"><span class="ecob-go is-' . esc_attr( $t[5] ) . '">' . esc_html( $buttons[ $t[5] ] ) . '</span></div>';
				}
				echo '</article>';
			}
			echo '</section>';
		}
		echo '</div></div>';
	}

	/** Mock of the Offers hub with sample offers. Add preview_<ctx> for others. */
	private static function preview_offers( $e ) {
		$rows = array(
			array( 'name' => sprintf( __( 'Free shipping over %s', 'wp-easycart' ), self::money( 75 ) ), 'type' => __( 'Free shipping', 'wp-easycart' ), 'rule' => __( 'Auto-applies · all products', 'wp-easycart' ), 'code' => '', 'uses' => 212, 'rev' => 14380, 'status' => 'active', 'chip' => 'offer' ),
			array( 'name' => __( 'Buy 2 tees, get 1 free', 'wp-easycart' ), 'type' => __( 'BOGO', 'wp-easycart' ), 'rule' => __( 'Category: T-Shirts', 'wp-easycart' ), 'code' => '', 'uses' => 87, 'rev' => 4265, 'status' => 'active', 'chip' => 'offer' ),
			array( 'name' => __( 'Welcome 10% off', 'wp-easycart' ), 'type' => __( '10% off', 'wp-easycart' ), 'rule' => __( 'First order only · 1 per customer', 'wp-easycart' ), 'code' => 'WELCOME10', 'uses' => 341, 'rev' => 19752, 'status' => 'active', 'chip' => 'coupon' ),
			array( 'name' => __( 'Labor Day sale', 'wp-easycart' ), 'type' => sprintf( __( '%s off', 'wp-easycart' ), self::money( 15 ) ), 'rule' => sprintf( __( 'Sep 1 – Sep 7 · min. spend %s', 'wp-easycart' ), self::money( 50 ) ), 'code' => 'LABORDAY', 'uses' => 56, 'rev' => 6120, 'status' => 'scheduled', 'chip' => 'coupon' ),
			array( 'name' => __( 'Spring clearance', 'wp-easycart' ), 'type' => __( '25% off', 'wp-easycart' ), 'rule' => __( 'Category: Clearance', 'wp-easycart' ), 'code' => 'SPRING25', 'uses' => 498, 'rev' => 22410, 'status' => 'expired', 'chip' => 'coupon' ),
		);
		$labels = array( 'scheduled' => __( 'Scheduled', 'wp-easycart' ), 'expired' => __( 'Ended', 'wp-easycart' ) );

		echo '<div class="ecv2-locked-kpis">';
		foreach ( array(
			array( __( 'Active offers', 'wp-easycart' ), '3' ),
			array( __( 'Redemptions · 30d', 'wp-easycart' ), '640' ),
			array( __( 'Revenue with offers · 30d', 'wp-easycart' ), self::money( 44397 ) ),
			array( __( 'Avg. order lift', 'wp-easycart' ), '+18%' ),
		) as $kpi ) {
			echo '<div class="ecv2-locked-kpi"><span>' . esc_html( $kpi[0] ) . '</span><strong>' . esc_html( $kpi[1] ) . '</strong></div>';
		}
		echo '</div>';

		echo '<div class="ecv2-table-card"><table class="ecv2-cart-link-table ecv2-locked-table"><thead><tr>';
		foreach ( array( __( 'Offer', 'wp-easycart' ), __( 'Discount', 'wp-easycart' ), __( 'Applies to', 'wp-easycart' ), __( 'Uses', 'wp-easycart' ), __( 'Revenue', 'wp-easycart' ), __( 'Status', 'wp-easycart' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr>';
			echo '<td><div class="ecv2-cl-label">' . esc_html( $r['name'] ) . '</div><div class="ecv2-cl-url">';
			echo '' !== $r['code'] ? '<code>' . esc_html( $r['code'] ) . '</code>' : '<span class="ecv2-qe-muted">' . esc_html__( 'No code needed', 'wp-easycart' ) . '</span>';
			echo '</div></td>';
			echo '<td><span class="ecv2-clp-chip ecv2-clp-chip-' . esc_attr( $r['chip'] ) . '">' . esc_html( $r['type'] ) . '</span></td>';
			echo '<td>' . esc_html( $r['rule'] ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $r['uses'] ) ) . '</td>';
			echo '<td><strong>' . esc_html( self::money( $r['rev'] ) ) . '</strong></td>';
			echo '<td><label class="ecv2-switch"><input type="checkbox"' . ( 'active' === $r['status'] ? ' checked' : '' ) . ' disabled /><span class="ecv2-switch-slider"></span></label>';
			if ( isset( $labels[ $r['status'] ] ) ) {
				echo ' <span class="ecv2-cl-flag">' . esc_html( $labels[ $r['status'] ] ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Mock of WP EasyCart PRO's Bookings calendar ( a week ) with sample bookings. Never reads ec_booking: the preview is made up.
	 *
	 * @since 6.0.8
	 *
	 * @param array $e Catalog entry ( unused; every preview_*() shares print_locked_page()'s signature ).
	 */
	private static function preview_bookings( $e ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- called through call_user_func() with the catalog entry.
		$start = strtotime( 'monday this week', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- a made-up week, in the store's days.
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = $start + $i * DAY_IN_SECONDS;
		}
		/* day index, start hour, length in hours, title, who, colour */
		$events = array(
			array( 0, 9, 1, __( 'Cut and style', 'wp-easycart' ), __( 'Ana · Sam Ortiz', 'wp-easycart' ), 'is-a' ),
			array( 0, 11, 1.5, __( 'Kayak rental', 'wp-easycart' ), __( '2 kayaks', 'wp-easycart' ), 'is-b' ),
			array( 1, 10, 2, __( 'Pottery class', 'wp-easycart' ), __( '8 of 10 places', 'wp-easycart' ), 'is-c' ),
			array( 2, 9, 1, __( 'Cut and style', 'wp-easycart' ), __( 'Leah · Priya N.', 'wp-easycart' ), 'is-a' ),
			array( 2, 14, 1.5, __( 'Harbour tour', 'wp-easycart' ), __( '10 of 12 places', 'wp-easycart' ), 'is-d' ),
			array( 3, 12, 1, __( 'Consultation', 'wp-easycart' ), __( 'Requested', 'wp-easycart' ), 'is-e' ),
			array( 4, 10, 2, __( 'Pottery class', 'wp-easycart' ), __( 'Full', 'wp-easycart' ), 'is-c' ),
			array( 4, 15, 1.5, __( 'Harbour tour', 'wp-easycart' ), __( '6 of 12 places', 'wp-easycart' ), 'is-d' ),
			array( 5, 9, 3, __( 'Kayak rental', 'wp-easycart' ), __( '4 kayaks', 'wp-easycart' ), 'is-b' ),
			array( 5, 13, 1, __( 'Cut and style', 'wp-easycart' ), __( 'Ana · Jo B.', 'wp-easycart' ), 'is-a' ),
		);
		echo '<div class="ecv2-locked-kpis">';
		foreach ( array(
			array( __( 'Bookings today', 'wp-easycart' ), '12' ),
			array( __( 'People today', 'wp-easycart' ), '34' ),
			array( __( 'Requests waiting', 'wp-easycart' ), '2' ),
			array( __( 'Places booked this week', 'wp-easycart' ), '78%' ),
		) as $kpi ) {
			echo '<div class="ecv2-locked-kpi"><span>' . esc_html( $kpi[0] ) . '</span><strong>' . esc_html( $kpi[1] ) . '</strong></div>';
		}
		echo '</div>';
		echo '<div class="ecv2-table-card ecv2-locked-cal" aria-hidden="true">';
		echo '<div class="ecv2-locked-cal-bar"><span class="ecv2-locked-cal-views"><b>' . esc_html__( 'Week', 'wp-easycart' ) . '</b> <span>' . esc_html__( 'Day', 'wp-easycart' ) . '</span> <span>' . esc_html__( 'Month', 'wp-easycart' ) . '</span> <span>' . esc_html__( 'List', 'wp-easycart' ) . '</span> <span>' . esc_html__( 'Timeline', 'wp-easycart' ) . '</span></span><span class="ecv2-locked-chip">' . esc_html__( 'Block time', 'wp-easycart' ) . '</span></div>';
		echo '<div class="ecv2-locked-cal-grid">';
		$clock = preg_match( '/[GH]/', (string) get_option( 'time_format', 'g:i a' ) ) ? 'H:i' : 'g a';
		echo '<div class="ecv2-locked-cal-times">';
		for ( $h = 9; $h <= 16; $h++ ) {
			echo '<span>' . esc_html( wp_date( $clock, gmmktime( $h, 0, 0, 1, 5, 2026 ), new DateTimeZone( 'UTC' ) ) ) . '</span>';
		}
		echo '</div>';
		foreach ( $days as $i => $day ) {
			echo '<div class="ecv2-locked-cal-day"><div class="ecv2-locked-cal-head">' . esc_html( wp_date( 'D j', $day, new DateTimeZone( 'UTC' ) ) ) . '</div><div class="ecv2-locked-cal-body">';
			foreach ( $events as $ev ) {
				if ( $ev[0] !== $i ) {
					continue;
				}
				$top    = ( $ev[1] - 9 ) * 44;
				$height = $ev[2] * 44 - 4;
				echo '<div class="ecv2-locked-cal-ev ' . esc_attr( $ev[5] ) . '" style="top:' . (int) $top . 'px;height:' . (int) $height . 'px;"><strong>' . esc_html( $ev[3] ) . '</strong><span>' . esc_html( $ev[4] ) . '</span></div>';
			}
			echo '</div></div>';
		}
		echo '</div></div>';
	}

	/**
	 * Mock of the PRO Flex-Fees list with sample fees. Never reads ec_fee: an unlicensed
	 * store must not see ( or be able to act on ) its real fee rows here.
	 *
	 * @since 6.0.0
	 *
	 * @param array $e Catalog entry ( unused; every preview_*() shares print_locked_page()'s signature ).
	 */
	private static function preview_fees( $e ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- called through call_user_func() with the catalog entry.
		$pct = function ( $v ) {
			return number_format_i18n( $v, 2 ) . '%';
		};
		$row = function ( $name, $amount, $sub, $applies, $discount, $kind ) {
			return array(
				'name'     => $name,
				'amount'   => $amount,
				'sub'      => $sub,
				'applies'  => $applies,
				'discount' => $discount,
				'kind'     => $kind,
			);
		};
		/* translators: %s: smallest amount a percentage fee can charge, e.g. $0.30. */
		$min = sprintf( __( 'min. %s', 'wp-easycart' ), self::money( 0.30 ) );
		/* translators: %s: largest amount a percentage fee or discount can reach, e.g. $20.00. */
		$max  = sprintf( __( 'max. %s', 'wp-easycart' ), self::money( 20 ) );
		$pc   = __( 'percentage', 'wp-easycart' );
		$flat = __( 'flat', 'wp-easycart' );
		$rows = array(
			$row( __( 'Card processing fee', 'wp-easycart' ), $pct( 2.9 ), $min, __( 'Card payments', 'wp-easycart' ), false, $pc ),
			$row( __( 'PayPal fee', 'wp-easycart' ), $pct( 3.49 ), '', __( 'PayPal / third party', 'wp-easycart' ), false, $pc ),
			$row( __( 'Remote area delivery', 'wp-easycart' ), self::money( 15 ), '', __( 'Alaska, Hawaii', 'wp-easycart' ), false, $flat ),
			$row( __( 'Wholesale handling', 'wp-easycart' ), self::money( 5 ), '', __( 'Role: wholesale', 'wp-easycart' ), false, $flat ),
			$row( __( 'Local pickup discount', 'wp-easycart' ), '-' . $pct( 5 ), $max, __( 'Shipping zone: Local', 'wp-easycart' ), true, $pc ),
			$row( __( 'Environmental levy', 'wp-easycart' ), $pct( 1 ), '', '', false, $pc ),
		);

		echo '<div class="ecv2-locked-kpis">';
		foreach ( array(
			array( __( 'All fees', 'wp-easycart' ), '6' ),
			array( __( 'Discounts', 'wp-easycart' ), '1' ),
			array( __( 'On every order', 'wp-easycart' ), '1' ),
			array( __( 'Fees collected · 30d', 'wp-easycart' ), self::money( 1284.60 ) ),
		) as $kpi ) {
			echo '<div class="ecv2-locked-kpi"><span>' . esc_html( $kpi[0] ) . '</span><strong>' . esc_html( $kpi[1] ) . '</strong></div>';
		}
		echo '</div>';

		echo '<div class="ecv2-table-card"><table class="ecv2-locked-table"><thead><tr>';
		foreach ( array( __( 'Fee', 'wp-easycart' ), __( 'Amount', 'wp-easycart' ), __( 'Applies to', 'wp-easycart' ), __( 'Type', 'wp-easycart' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr>';
			echo '<td><strong>' . esc_html( $r['name'] ) . '</strong></td>';
			echo '<td><strong' . ( $r['discount'] ? ' class="ecv2-locked-discount"' : '' ) . '>' . esc_html( $r['amount'] ) . '</strong>';
			if ( '' !== $r['sub'] ) {
				echo ' <span class="ecv2-locked-sub">' . esc_html( $r['sub'] ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . ( '' === $r['applies'] ? '<span class="ecv2-locked-chip is-amber">' . esc_html__( 'All orders', 'wp-easycart' ) . '</span>' : esc_html( $r['applies'] ) ) . '</td>';
			echo '<td><span class="ecv2-locked-chip' . ( $r['discount'] ? ' is-green' : '' ) . '">' . esc_html( $r['discount'] ? __( 'Discount', 'wp-easycart' ) : __( 'Fee', 'wp-easycart' ) ) . '</span> <span class="ecv2-locked-sub">' . esc_html( $r['kind'] ) . '</span></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Assets                                                              */
	/* ------------------------------------------------------------------ */

	public static function enqueue() {
		if ( ! isset( $_GET['page'] ) || 0 !== strpos( sanitize_key( $_GET['page'] ), 'wp-easycart' ) ) {
			return;
		}
		wp_enqueue_style( 'wp_easycart_admin_v2_css', plugins_url( 'wp-easycart/admin/css/admin-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
		wp_enqueue_style( 'wp_easycart_admin_upsell_css', plugins_url( 'wp-easycart/admin/css/admin-upsell.css', EC_PLUGIN_DIRECTORY ), array( 'wp_easycart_admin_v2_css' ), EC_CURRENT_VERSION );
		wp_enqueue_script( 'wp_easycart_admin_upsell_js', plugins_url( 'wp-easycart/admin/js/upsell.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		wp_localize_script( 'wp_easycart_admin_upsell_js', 'wp_easycart_upsell_vars', array(
			'entries' => self::entries_for_js(),
			'lang'    => array(
				'learn'      => __( 'How it works', 'wp-easycart' ),
				'full'       => __( 'Full feature list', 'wp-easycart' ),
				/* 6.0.2: the standard Premium card, restored after a Premium context used the same popup. */
				'prem_title' => __( 'Premium', 'wp-easycart' ),
				'prem_desc'  => __( 'Everything in Pro, plus every extension: ShipStation, Stamps.com, AvaTax, QuickBooks Online, QuickBooks Desktop, Xero and more.', 'wp-easycart' ),
				'prem_cta'   => __( 'Get Premium', 'wp-easycart' ),
			),
			/* 6.0.3: only on a store that shares usage data: which locked features are opened ( wp_easycart_admin_tracking::ajax_upsell() ). */
			'track'   => ( '1' === (string) get_option( 'ec_option_allow_tracking' ) ) ? array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wp-easycart-ecv2-tracking' ) ) : false,
		) );
		if ( class_exists( 'wp_easycart_admin_edition' ) ) {
			wp_localize_script( 'wp_easycart_admin_upsell_js', 'wp_easycart_edition', wp_easycart_admin_edition::for_js() );
		}
	}
}
add_action( 'admin_enqueue_scripts', array( 'wp_easycart_admin_upsell', 'enqueue' ), 19 );