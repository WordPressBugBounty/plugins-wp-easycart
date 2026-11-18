<?php
/**
 * WP EasyCart Admin — Settings › Checkout as a Store setup page ( 6.0.7; Part 2 of the guided setup, then Matt: "repeat this process for
 * the checkout settings", mockup and D1–D10 as recommended https://claude.ai/artifact/7Xoh2t7MqR4P32mPStj7Zd ).
 *
 * One Checkout page ( D1 ): Store setup › Checkout and the Checkout settings list were two pages with some settings on both; the area is
 * now drawn in place of Settings › Checkout, and its old address ( subpage=setup-checkout ) opens it. Each card sits beside what shoppers
 * see: how checkout flows ( one page or steps; accounts are one line, Settings › Accounts has them ), the cart ( its boxes as chips
 * over a cart that follows them ), what checkout asks for, terms, privacy and returns ( D22: drafted from the store's answers ), the
 * payment step, subscriptions at checkout ( D23: a separate yes to renewals ), and after the order ( the next order number, order statuses
 * as chips with the list in a drawer, D4 ). The withdrawal button, pickup times and text messages are boxes "For some stores" above
 * Fine-tune, open while they apply ( D5 ); Checkout protection is one line ( D6 ); stock alerts are drawn on Products › Stock ( D2 ) and
 * the cart reminder delay on Emails ( D3 ), still declared here. Every answer is a setting WP EasyCart already has, written through its
 * declaration and listed in Recent changes with Undo.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_checkout' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_checkout extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'checkout';

		/** Every setting of the declared page a card draws ( the rest: Fine-tune, the groups, or another page ). */
		const DRAWN = array(
			'ec_option_onepage_checkout',
			'ec_option_onepage_checkout_tabbed',
			'ec_option_onepage_checkout_cart_first',
			'ec_option_onepage_checkout_quantity_adjust_on',
			'ec_option_allow_guest',
			'ec_option_skip_shipping_page',
			'ec_option_use_estimate_shipping',
			'ec_option_estimate_shipping_zip',
			'ec_option_estimate_shipping_country',
			'ec_option_show_coupons',
			'ec_option_show_giftcards',
			'ec_option_gift_card_shipping_allowed',
			'ec_option_enable_tips',
			'ec_option_default_tips',
			'ec_option_minimum_order_total',
			'ec_option_cart_item_order',
			'ec_option_collect_user_phone',
			'ec_option_user_phone_required',
			'ec_option_enable_company_name',
			'ec_option_enable_company_name_required',
			'ec_option_collect_vat_registration_number',
			'ec_option_use_address2',
			'ec_option_user_order_notes',
			'ec_option_enable_extra_email',
			'ec_option_use_country_dropdown',
			'ec_option_default_country',
			'ec_option_display_country_top',
			'ec_option_use_state_dropdown',
			'ec_option_require_terms_agreement',
			'ec_option_terms_link',
			'ec_option_privacy_link',
			'ec_option_checkout_policy_links',
			'ec_option_show_card_holder_name',
			'ec_option_default_payment_type',
			'ec_option_subscription_short_checkout',
			'ec_option_subscription_renewal_consent',
			'ec_option_subscription_password_after_purchase',
			'ec_option_current_order_id',
			'ec_option_cancel_return_giftcard',
			'ec_option_show_discount_codes',
		);

		/** Declared here, drawn on another page ( D2: Products › Stock; D3: Emails' cart reminders ). */
		const ELSEWHERE = array(
			'ec_option_low_stock_trigger_total',
			'ec_option_send_low_stock_emails',
			'ec_option_send_out_of_stock_emails',
			'ec_option_abandoned_cart_days',
		);

		/** The boxes "For some stores" ( D5 ): group => the declared section whose rows it holds. */
		const GROUPS = array(
			'withdrawal' => 'withdrawal',
			'pickup'     => 'pickup-schedule',
			'texts'      => 'text-notifications',
		);

		public function slug() {
			return 'checkout';
		}

		public function title() {
			return __( 'Checkout', 'wp-easycart' );
		}

		public function stage() {
			return 'how_buy';
		}

		public function order() {
			return 10;
		}

		public function icon() {
			return 'cart';
		}

		/** No sidebar entry of its own: the settings list already has Checkout ( D1 ). */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function description() {
			return __( 'How shoppers get from the cart to a paid order: the steps, what checkout asks for, your policies and what happens after.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		/** Its settings another setup page draws: stock alerts on Products, the cart reminder delay on Email, guest checkout and the
		    password timing on Accounts ( the admin search opens them there ). */
		public function lent_keys() {
			return array_merge( self::ELSEWHERE, array( 'ec_option_allow_guest', 'ec_option_subscription_password_after_purchase' ) );
		}

		public function crumb() {
			$group = ( class_exists( 'wp_easycart_admin_settings_home' ) && method_exists( 'wp_easycart_admin_settings_home', 'group_of' ) ) ? wp_easycart_admin_settings_home::group_of( self::PAGE ) : array();
			if ( empty( $group['label'] ) ) {
				return null;
			}
			return array(
				'label' => $group['label'],
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecst-group-' . $group['slug'],
			);
		}

		public function print_header_actions() {
			$fields_lock = class_exists( 'wp_easycart_admin_pro_gate' ) && ! wp_easycart_admin_pro_gate::is_enabled( array( 'min_version' => '6.0.2' ) );
			echo '<a class="ecv2-btn" href="' . esc_url( $this->settings_url( 'checkout-fields' ) ) . '">' . esc_html__( 'Checkout fields', 'wp-easycart' ) . ( $fields_lock ? ' <span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>' : '' ) . '</a>';
			$cart = function_exists( 'wpeasycart_links' ) ? (string) wpeasycart_links()->get_cart_page() : '';
			if ( '' !== $cart ) {
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $cart ) . '" target="_blank" rel="noopener">' . esc_html__( 'View your checkout', 'wp-easycart' ) . '</a>';
			}
		}

		/**
		 * Whether a policy link points somewhere ( not empty, not the placeholder the setting starts with ).
		 *
		 * @param string $url Link.
		 * @return bool
		 */
		public static function link_set( $url ) {
			if ( class_exists( 'wp_easycart_checkout_policies' ) ) {
				return wp_easycart_checkout_policies::link_set( $url );
			}
			$url = trim( (string) $url );
			return '' !== $url && false === stripos( $url, 'yoursite.com' );
		}

		/* ---- What the store has ---- */

		/** The declaration ( loads its helper functions ). */
		private static function declaration() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
		}

		/**
		 * The store's country ( '' when not known ).
		 *
		 * @return string
		 */
		private function country() {
			return class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
		}

		/**
		 * Whether the store is in the EU / EEA, or the UK.
		 *
		 * @return string eu | uk | ''.
		 */
		private function region() {
			$country = $this->country();
			if ( in_array( $country, array( 'GB', 'UK', 'IM', 'JE', 'GG' ), true ) ) {
				return 'uk';
			}
			if ( class_exists( 'wp_easycart_withdrawals' ) && method_exists( 'wp_easycart_withdrawals', 'eu_countries' ) && in_array( $country, (array) wp_easycart_withdrawals::eu_countries(), true ) ) {
				return 'eu';
			}
			return '';
		}

		/**
		 * Whether the store has a subscription product.
		 *
		 * @return bool
		 */
		private function sells_subscriptions() {
			return class_exists( 'wp_easycart_admin_setup_payments' ) ? wp_easycart_admin_setup_payments::has_subscription_products() : false;
		}

		/**
		 * One-page checkout: on | off | locked ( a plan ) | update ( a newer WP EasyCart PRO ).
		 *
		 * @return string
		 */
		private function onepage_state() {
			$field = $this->field( 'ec_option_onepage_checkout' );
			if ( $field && wp_easycart_admin_settings_registry::is_locked( $field ) ) {
				return 'update' === $this->pro_lock() ? 'update' : 'locked';
			}
			return ( function_exists( 'wp_easycart_onepage_active' ) && wp_easycart_onepage_active() ) ? 'on' : 'off';
		}

		/**
		 * Off | optional | required for the phone or company field.
		 *
		 * @param string $which phone | company.
		 * @return string
		 */
		private function ask_state( $which ) {
			$keys = self::ask_keys( $which );
			if ( ! get_option( $keys[0] ) ) {
				return 'off';
			}
			return get_option( $keys[1] ) ? 'required' : 'optional';
		}

		/**
		 * The two switches behind a field's Don't ask / Optional / Required.
		 *
		 * @param string $which phone | company.
		 * @return array ask, required.
		 */
		private static function ask_keys( $which ) {
			return 'company' === $which ? array( 'ec_option_enable_company_name', 'ec_option_enable_company_name_required' ) : array( 'ec_option_collect_user_phone', 'ec_option_user_phone_required' );
		}

		/**
		 * The newest draft WP EasyCart wrote for a policy ( meta _wp_easycart_policy ), or null.
		 *
		 * @param string $type terms | privacy | returns.
		 * @return WP_Post|null
		 */
		private function policy_draft( $type ) {
			$found = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => array( 'draft', 'pending' ),
					'meta_key'       => '_wp_easycart_policy', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a few pages.
					'meta_value'     => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a few pages.
					'posts_per_page' => 1,
					'orderby'        => 'ID',
					'order'          => 'DESC',
				)
			);
			return $found ? $found[0] : null;
		}

		/**
		 * The policy pages ( wp_easycart_checkout_policies::pages() ).
		 *
		 * @return array
		 */
		private function policies() {
			return class_exists( 'wp_easycart_checkout_policies' ) ? wp_easycart_checkout_policies::pages( true ) : array();
		}

		/** A setting's value as checkout reads it ( the declaration's default while never saved ). */
		private function val( $key ) {
			$field = $this->field( $key );
			return $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( $key );
		}

		/** Whether a switch is on. */
		private function on( $key ) {
			return (bool) (int) $this->val( $key );
		}

		/**
		 * The ways to pay checkout offers now, in the order the payment step lists them.
		 *
		 * @return array value ( ec_option_default_payment_type ) => array( label, note, on )
		 */
		private function pay_ways() {
			$live  = class_exists( 'wp_easycart_admin_payment_v2' ) ? (string) wp_easycart_admin_payment_v2::active( 'live' ) : '';
			$third = class_exists( 'wp_easycart_admin_payment_v2' ) ? (string) wp_easycart_admin_payment_v2::active( 'third_party' ) : '';
			$name  = function ( $key ) {
				$gw = ( '' !== $key && class_exists( 'wp_easycart_admin_payment_v2' ) ) ? wp_easycart_admin_payment_v2::gateway( $key ) : null;
				return ( $gw && ! empty( $gw['label'] ) ) ? wp_strip_all_tags( (string) $gw['label'] ) : '';
			};
			return array(
				'credit_card' => array(
					'label' => __( 'Card', 'wp-easycart' ),
					'note'  => '' !== $live ? $name( $live ) : __( 'No card processor yet', 'wp-easycart' ),
					'on'    => '' !== $live,
				),
				'third_party' => array(
					'label' => '' !== $third ? $name( $third ) : __( 'A payment site', 'wp-easycart' ),
					'note'  => '' !== $third ? __( 'The shopper pays on its site', 'wp-easycart' ) : __( 'Not offered', 'wp-easycart' ),
					'on'    => '' !== $third,
				),
				'manual_bill' => array(
					'label' => __( 'Bank transfer', 'wp-easycart' ),
					'note'  => get_option( 'ec_option_use_direct_deposit' ) ? __( 'Bill later', 'wp-easycart' ) : __( 'Not offered', 'wp-easycart' ),
					'on'    => (bool) get_option( 'ec_option_use_direct_deposit' ),
				),
			);
		}

		/**
		 * Carts, checkouts, payments and orders in the last 30 days ( store activity ), or null without it.
		 *
		 * @return array|null cart, checkout, payment, order
		 */
		private function funnel() {
			global $wpdb;
			static $out = false;
			if ( false !== $out ) {
				return $out;
			}
			$out = null;
			if ( ! class_exists( 'wp_easycart_order_ledger' ) || ! wp_easycart_order_ledger::ready() ) {
				return $out;
			}
			$rows = $wpdb->get_results( 'SELECT step, SUM( sessions ) AS n FROM ec_report_step_day WHERE stat_date >= DATE_SUB( CURDATE(), INTERVAL 30 DAY ) GROUP BY step' );
			$sums = array(
				'cart'     => 0,
				'checkout' => 0,
				'payment'  => 0,
				'order'    => 0,
			);
			foreach ( (array) $rows as $row ) {
				if ( isset( $sums[ $row->step ] ) ) {
					$sums[ $row->step ] = (int) $row->n;
				}
			}
			$out = $sums['cart'] > 0 ? $sums : null;
			return $out;
		}

		/** Whether a group applies to this store ( its box opens ). */
		private function group_applies( $group ) {
			global $wpdb;
			if ( 'withdrawal' === $group ) {
				return $this->on( 'ec_option_withdrawal_enabled' ) || ( class_exists( 'wp_easycart_withdrawals' ) && method_exists( 'wp_easycart_withdrawals', 'store_in_eu' ) && wp_easycart_withdrawals::store_in_eu() );
			}
			if ( 'pickup' === $group ) {
				if ( $this->on( 'ec_option_restaurant_allow_scheduling' ) || $this->on( 'ec_option_pickup_enable_locations' ) ) {
					return true;
				}
				static $sells = null;
				if ( null === $sells ) {
					$sells = (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE activate_in_store = 1 AND ( is_restaurant_type = 1 OR is_preorder_type = 1 ) LIMIT 1' );
				}
				return $sells;
			}
			return $this->on( 'ec_option_enable_cloud_messages' );
		}

		/**
		 * The page's cards as steps, for AI assistants ( get-setup-steps ): key, state done | todo, title, text.
		 *
		 * @return array
		 */
		public function steps() {
			$ask         = array(
				'off'      => __( 'not asked', 'wp-easycart' ),
				'optional' => __( 'optional', 'wp-easycart' ),
				'required' => __( 'required', 'wp-easycart' ),
			);
			$pages       = array();
			$todo        = array();
			$policy_todo = false;
			foreach ( $this->policies() as $type => $page ) {
				$pages[] = $page['label'] . ': ' . ( '' === $page['url'] ? __( 'no page', 'wp-easycart' ) : ( 'publish' === $page['status'] ? __( 'linked', 'wp-easycart' ) : __( 'a draft', 'wp-easycart' ) ) );
			}
			foreach ( $this->worth() as $item ) {
				$todo[]      = $item['id'];
				$policy_todo = $policy_todo || (bool) preg_match( '/^checkout_(terms|privacy|returns|policy)/', $item['id'] );
			}
			$ways = array();
			foreach ( $this->pay_ways() as $way ) {
				if ( $way['on'] ) {
					$ways[] = $way['label'] . ( '' !== $way['note'] ? ' ( ' . $way['note'] . ' )' : '' );
				}
			}
			$minimum = (float) get_option( 'ec_option_minimum_order_amount', 0 );
			$out     = array(
				array(
					'key'   => 'flow',
					'state' => 'done',
					'title' => __( 'Checkout flow', 'wp-easycart' ),
					/* translators: 1: one page or steps, 2: guests or accounts */
					'text'  => sprintf( __( '%1$s; %2$s.', 'wp-easycart' ), 'on' === $this->onepage_state() ? __( 'One page', 'wp-easycart' ) : __( 'Steps', 'wp-easycart' ), get_option( 'ec_option_allow_guest' ) ? __( 'guests can check out', 'wp-easycart' ) : __( 'an account is needed', 'wp-easycart' ) ),
				),
				array(
					'key'   => 'cart',
					'state' => 'done',
					'title' => __( 'Cart', 'wp-easycart' ),
					/* translators: %s: an amount */
					'text'  => $minimum > 0 ? sprintf( __( 'Smallest order %s.', 'wp-easycart' ), $this->money( $minimum ) ) : __( 'No smallest order.', 'wp-easycart' ),
				),
				array(
					'key'   => 'asks',
					'state' => 'done',
					'title' => __( 'What checkout asks for', 'wp-easycart' ),
					/* translators: 1: phone state, 2: company state */
					'text'  => sprintf( __( 'Phone %1$s, company %2$s.', 'wp-easycart' ), $ask[ $this->ask_state( 'phone' ) ], $ask[ $this->ask_state( 'company' ) ] ),
				),
				array(
					'key'   => 'policies',
					'state' => $policy_todo ? 'todo' : 'done',
					'title' => __( 'Terms, privacy and returns', 'wp-easycart' ),
					'text'  => implode( '; ', $pages ),
				),
				array(
					'key'   => 'payment',
					'state' => $ways ? 'done' : 'todo',
					'title' => __( 'Payment step', 'wp-easycart' ),
					'text'  => $ways ? implode( ', ', $ways ) : __( 'No way to pay yet.', 'wp-easycart' ),
				),
			);
			if ( $this->sells_subscriptions() ) {
				$out[] = array(
					'key'   => 'subscriptions',
					'state' => in_array( 'checkout_renewal', $todo, true ) ? 'todo' : 'done',
					'title' => __( 'Subscriptions', 'wp-easycart' ),
					'text'  => __( 'Renewal agreement and what customers can change.', 'wp-easycart' ),
				);
			}
			return $out;
		}

		/* ---- Overview ---- */

		public function summary() {
			$guest   = (bool) get_option( 'ec_option_allow_guest' );
			$onepage = function_exists( 'wp_easycart_onepage_active' ) && wp_easycart_onepage_active();
			if ( $guest ) {
				$sentence = $onepage ? __( 'Guests can check out, on one page.', 'wp-easycart' ) : __( 'Guests can check out, in steps.', 'wp-easycart' );
			} else {
				$sentence = $onepage ? __( 'Shoppers make an account to check out, on one page.', 'wp-easycart' ) : __( 'Shoppers make an account to check out, in steps.', 'wp-easycart' );
			}
			$lines = array();
			if ( get_option( 'ec_option_require_terms_agreement' ) ) {
				$lines[] = __( 'Customers agree to your terms before paying.', 'wp-easycart' );
			}
			$linked = array();
			foreach ( $this->policies() as $page ) {
				if ( '' !== $page['url'] && 'publish' === $page['status'] ) {
					$linked[] = $page['label'];
				}
			}
			if ( $linked ) {
				/* translators: %s: pages, e.g. "Terms, Privacy and Returns" */
				$lines[] = sprintf( __( 'Policy pages: %s.', 'wp-easycart' ), $this->join( $linked ) );
			}
			$funnel = $this->funnel();
			if ( $funnel ) {
				/* translators: %s: a percentage */
				$lines[] = sprintf( __( '%s of carts reached payment in the last 30 days.', 'wp-easycart' ), number_format_i18n( round( 100 * $funnel['payment'] / max( 1, $funnel['cart'] ) ) ) . '%' );
			}
			$warn = false;
			foreach ( $this->worth() as $item ) {
				if ( 'info' !== $item['tone'] ) {
					$warn = true;
				}
			}
			return array(
				'status'   => $warn ? 'attention' : 'ready',
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			$items    = array();
			$pages    = $this->policies();
			$here     = $this->url();
			$terms_on = (bool) get_option( 'ec_option_require_terms_agreement' );
			if ( $terms_on && isset( $pages['terms'] ) && '' === $pages['terms']['url'] ) {
				$items[] = array(
					'id'        => 'checkout_terms_link',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'Your terms link goes nowhere', 'wp-easycart' ),
					'text'      => __( 'Customers must agree to your terms before paying, but no terms page is linked.', 'wp-easycart' ),
					'fix_label' => __( 'Draft a terms page', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_policies',
				);
			}
			if ( isset( $pages['privacy'] ) && ( '' === $pages['privacy']['url'] || ( 'wp_privacy' === $pages['privacy']['source'] && 'publish' !== $pages['privacy']['status'] ) ) ) {
				$wp_draft = 'wp_privacy' === $pages['privacy']['source'];
				$items[]  = array(
					'id'        => $wp_draft ? 'checkout_privacy_draft' : 'checkout_privacy',
					'signature' => '1',
					'tone'      => $wp_draft ? 'info' : 'warn',
					'title'     => $wp_draft ? __( 'WordPress has a privacy policy draft you haven’t published', 'wp-easycart' ) : __( 'No privacy policy page', 'wp-easycart' ),
					'text'      => $wp_draft ? __( 'Settings › Privacy made one. Read it, publish it, and checkout links to it.', 'wp-easycart' ) : __( 'Checkout and your account pages link to it, and the law expects one wherever you collect customers’ details.', 'wp-easycart' ),
					'fix_label' => $wp_draft ? __( 'Review it', 'wp-easycart' ) : __( 'Draft a privacy page', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_policies',
				);
			}
			$processor = class_exists( 'wp_easycart_admin_payment_v2' ) ? (string) wp_easycart_admin_payment_v2::active( 'live' ) : '';
			if ( isset( $pages['returns'] ) && '' === $pages['returns']['url'] && '' !== $processor ) {
				$gw      = wp_easycart_admin_payment_v2::gateway( $processor );
				$name    = ( $gw && ! empty( $gw['label'] ) ) ? wp_strip_all_tags( (string) $gw['label'] ) : __( 'Your payment provider', 'wp-easycart' );
				$items[] = array(
					'id'        => 'checkout_returns',
					'signature' => '1',
					'tone'      => 'info',
					'title'     => __( 'No returns or refund page', 'wp-easycart' ),
					/* translators: %s: payment provider, e.g. Stripe */
					'text'      => sprintf( __( '%s looks for a refund policy and contact details on your site when it reviews your account, and shoppers look before they buy.', 'wp-easycart' ), $name ),
					'fix_label' => __( 'Draft it from your returns answers', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_policies',
				);
			}
			/* 6.0.7 ( case study L23 ): a page WP EasyCart drafted for one of them ( an AI assistant's create-policy-page, the wizard )
			   is linked only once published, so "no page" with a draft waiting reads "not published yet" and opens the draft. */
			foreach ( $items as $at => $item ) {
				$type = array(
					'checkout_terms_link' => 'terms',
					'checkout_privacy'    => 'privacy',
					'checkout_returns'    => 'returns',
				);
				if ( ! isset( $type[ $item['id'] ] ) ) {
					continue;
				}
				$draft = $this->policy_draft( $type[ $item['id'] ] );
				if ( ! $draft ) {
					continue;
				}
				$items[ $at ]['id']        = $item['id'] . '_draft';
				$items[ $at ]['signature'] = (string) $draft->ID;
				/* translators: %s: the draft page's title */
				$items[ $at ]['title']     = sprintf( __( 'Not published yet: %s', 'wp-easycart' ), wp_strip_all_tags( get_the_title( $draft ) ) );
				$items[ $at ]['text']      = __( 'WP EasyCart drafted this page for you. Read it, change what you need and publish it: checkout links to it from then on.', 'wp-easycart' );
				$items[ $at ]['fix_label'] = __( 'Review the draft', 'wp-easycart' );
				$items[ $at ]['fix_url']   = (string) get_edit_post_link( $draft->ID, 'raw' );
			}
			$drafts = array();
			foreach ( $pages as $page ) {
				if ( '' !== $page['url'] && 'setting' === $page['source'] && $page['post_id'] > 0 && 'publish' !== $page['status'] ) {
					$drafts[] = $page['label'];
				}
			}
			if ( $drafts ) {
				$items[] = array(
					'id'        => 'checkout_policy_drafts',
					'signature' => md5( implode( '|', $drafts ) ),
					'tone'      => 'warn',
					/* translators: %s: pages, e.g. "Terms and Returns" */
					'title'     => sprintf( __( 'Not published yet: %s', 'wp-easycart' ), $this->join( $drafts ) ),
					'text'      => __( 'Checkout links to these pages, but shoppers can’t open a draft. Read them, change what you need, and publish them.', 'wp-easycart' ),
					'fix_label' => __( 'Review them', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_policies',
				);
			}
			$ways  = $this->pay_ways();
			$first = (string) $this->val( 'ec_option_default_payment_type' );
			if ( isset( $ways[ $first ] ) && ! $ways[ $first ]['on'] ) {
				$offered = array_keys( array_filter( wp_list_pluck( $ways, 'on' ) ) );
				if ( $offered ) {
					$items[] = array(
						'id'        => 'checkout_first_way',
						'signature' => $first,
						'tone'      => 'warn',
						/* translators: %s: a way to pay, e.g. Bank transfer */
						'title'     => sprintf( __( 'Checkout opens on %s, which isn’t offered', 'wp-easycart' ), $ways[ $first ]['label'] ),
						/* translators: %s: a way to pay, e.g. Card */
						'text'      => sprintf( __( 'Shoppers start on %s instead, the first way the step offers. Pick the way you want them to start on.', 'wp-easycart' ), $ways[ $offered[0] ]['label'] ),
						/* translators: %s: a way to pay, e.g. Card */
						'fix_label' => sprintf( __( 'Open on %s', 'wp-easycart' ), $ways[ $offered[0] ]['label'] ),
						'fix_url'   => self::fix_url( 'first_way' ),
					);
				}
			}
			$region = $this->region();
			if ( '' !== $region && ! $terms_on ) {
				$items[] = array(
					'id'        => 'checkout_terms_' . $region,
					'signature' => '1',
					'tone'      => 'info',
					'title'     => 'uk' === $region ? __( 'UK shoppers should see your terms before they pay', 'wp-easycart' ) : __( 'EU shoppers must see your terms and withdrawal information before they pay', 'wp-easycart' ),
					'text'      => __( 'Turn on the terms box and link your terms.', 'wp-easycart' ),
					'fix_label' => __( 'Turn it on', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_policies',
				);
			}
			if ( 'eu' === $region && ! $this->on( 'ec_option_withdrawal_enabled' ) ) {
				$items[] = array(
					'id'        => 'checkout_withdrawal',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'EU orders need a withdrawal button', 'wp-easycart' ),
					'text'      => __( 'The law asks for a “withdraw from contract here” button on orders to the EU from June 2026.', 'wp-easycart' ),
					'fix_label' => __( 'Set it up', 'wp-easycart' ),
					'fix_url'   => $here . '#ecst_group_withdrawal',
				);
			}
			if ( 'US' === $this->country() && $this->sells_subscriptions() && class_exists( 'wp_easycart_renewal_consent' ) && ! wp_easycart_renewal_consent::enabled() ) {
				$items[] = array(
					'id'        => 'checkout_renewal',
					'signature' => '1',
					'tone'      => 'info',
					'title'     => __( 'Ask for a separate yes to subscription renewals', 'wp-easycart' ),
					'text'      => __( 'California’s auto-renewal law asks for the customer’s consent to the renewal terms on their own, kept on record.', 'wp-easycart' ),
					'fix_label' => __( 'See the box', 'wp-easycart' ),
					'fix_url'   => $here . '#co_subs',
				);
			}
			return $items;
		}

		/** A link that fixes one thing at once ( admin-post with a nonce ), then back on this page. */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_checkout_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-checkout-fix-' . $fix );
		}

		/* ---- Building blocks ---- */

		/** A card's heading: icon, title, one line, and an action beside it. */
		private function card_head( $id, $icon, $title, $line, $action = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head' . ( '' !== $action ? ' ecsd2-head-flat' : '' ) . '"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the action is escaped by its caller.
		}

		/**
		 * A labelled switch that saves one setting ( setup-v2.js data-ecsu-set ).
		 *
		 * @param string $key      Option.
		 * @param string $label    Words.
		 * @param string $tip      One line under it.
		 * @param string $disabled Why it can't change now ( '' it can ).
		 */
		private function switch_row( $key, $label, $tip = '', $disabled = '' ) {
			$on = $this->on( $key );
			$id = 'co_sw_' . $key;
			echo '<div class="ecpr-sw' . ( '' !== $disabled ? ' is-locked' : '' ) . '" data-co-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . ( '' !== $disabled ? ' is-disabled' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '"' . ( '' !== $tip || '' !== $disabled ? ' aria-describedby="' . esc_attr( $id . '_tip' ) . '"' : '' ) . checked( $on, true, false ) . disabled( '' !== $disabled, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			if ( '' !== $tip || '' !== $disabled ) {
				echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( '' !== $disabled ? $disabled : $tip ) . '</span>';
			}
			echo '</span></div>';
		}

		/** A chip that adds or removes one part ( aria-pressed, data-ecsu-set ). */
		private function chip( $key, $label ) {
			$on = $this->on( $key );
			echo '<button type="button" class="ecpr-chip' . ( $on ? ' is-on' : '' ) . '" id="co_chip_' . esc_attr( $key ) . '" data-ecsu-set="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"><span class="ecpr-chip-mark" aria-hidden="true"></span>' . esc_html( $label ) . '</button>';
		}

		/** A chip the store's plan doesn't include yet: the plan and the trial or plans. */
		private function locked_chip( $label, $feature ) {
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'checkout', $feature ) : '';
			$state   = $this->pro_lock();
			if ( 'update' === $state ) {
				echo '<a class="ecpr-chip is-locked" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html( $label ) . ' <span class="ecpr-plan">' . esc_html__( 'Update', 'wp-easycart' ) . '</span></a>';
				return;
			}
			echo '<button type="button" class="ecpr-chip is-locked" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $label ) . ' <span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span></button>';
		}

		/**
		 * Choice buttons for one setting ( Store details' look, data-ecsu-set + data-ecsu-value ).
		 *
		 * @param string $key     Option.
		 * @param array  $options value => words.
		 * @param string $current The value now.
		 * @param string $label   Id of the words naming the group.
		 * @param array  $locked  value => true for choices the plan does not include.
		 */
		private function seg( $key, $options, $current, $label, $locked = array() ) {
			echo '<div class="ecsd2-seg" role="group" aria-labelledby="' . esc_attr( $label ) . '">';
			$i = 0;
			foreach ( $options as $value => $text ) {
				$on = (string) $value === (string) $current;
				++$i;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-ecsu-set="' . esc_attr( $key ) . '" data-ecsu-value="' . esc_attr( (string) $value ) . '" id="co_' . esc_attr( $key . '_' . $i ) . '"' . disabled( ! empty( $locked[ $value ] ), true, false ) . '>' . esc_html( $text ) . '</button>';
			}
			echo '</div>';
		}

		/**
		 * Pills that write one answer through this page's own handler ( setup-checkout-v2.js data-ecsu-chk ).
		 *
		 * @param string $do      What they write ( ask ).
		 * @param string $key     The field.
		 * @param array  $options value => words.
		 * @param string $current Value now.
		 * @param string $label   Id of the words naming the group.
		 * @return string
		 */
		private function pills( $do, $key, $options, $current, $label ) {
			$out = '<div class="ecsd2-seg" role="group" aria-labelledby="' . esc_attr( $label ) . '">';
			foreach ( $options as $value => $words ) {
				$on   = ( (string) $value === (string) $current );
				$out .= '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" data-ecsu-chk="' . esc_attr( $do ) . '" data-key="' . esc_attr( $key ) . '" data-value="' . esc_attr( (string) $value ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $words ) . '</button>';
			}
			return $out . '</div>';
		}

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/**
		 * The Pro button ( the trial first on Free stores ).
		 *
		 * @param string $feature Upsell feature.
		 * @return string
		 */
		private function pro_button( $feature ) {
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'checkout', $feature ) : '';
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
		}

		/* ---- The page ---- */

		public function render_page() {
			self::declaration();
			echo '<div class="ecsd2 ecpr ecac ecco">';
			$this->print_flow();
			$this->print_cart();
			$this->print_asks();
			$this->print_terms();
			echo '<div class="ecsd2-grid">';
			$this->print_payment();
			$this->print_subscriptions();
			echo '</div>';
			$this->print_after();
			$this->print_protection();
			echo '</div>';
			$this->print_status_drawer();
		}

		/** 1 How checkout flows: one page or steps, the steps a shopper goes through, accounts as one line. */
		private function print_flow() {
			$state   = $this->onepage_state();
			$onepage = 'on' === $state;
			$locked  = in_array( $state, array( 'locked', 'update' ), true );
			$names   = function_exists( 'wp_easycart_onepage_incompatible' ) ? wp_easycart_onepage_incompatible() : array();
			$guest   = (bool) get_option( 'ec_option_allow_guest' );
			$after   = (bool) get_option( 'ec_option_subscription_password_after_purchase' );
			$steps   = array();
			if ( $onepage ) {
				if ( $this->on( 'ec_option_onepage_checkout_cart_first' ) ) {
					$steps[] = array( __( 'Cart', 'wp-easycart' ), '' );
				}
				$steps[] = array( $this->on( 'ec_option_onepage_checkout_tabbed' ) ? __( 'Contact, shipping and payment as tabs on one page', 'wp-easycart' ) : __( 'Contact, shipping and payment on one page', 'wp-easycart' ), 'key' );
			} else {
				$steps[] = array( __( 'Cart', 'wp-easycart' ), '' );
				$steps[] = array( __( 'Your details', 'wp-easycart' ), 'key' );
				if ( ! $this->on( 'ec_option_skip_shipping_page' ) ) {
					$steps[] = array( __( 'Shipping method', 'wp-easycart' ), '' );
				}
				$steps[] = array( __( 'Payment', 'wp-easycart' ), '' );
			}
			$steps[] = array( __( 'Thank you', 'wp-easycart' ), 'done' );
			$funnel  = $this->funnel();
			$parts   = array(
				$guest ? __( 'Guests can buy', 'wp-easycart' ) : __( 'Every order makes an account', 'wp-easycart' ),
				$after ? __( 'new customers choose a password after paying', 'wp-easycart' ) : __( 'new customers choose a password before paying', 'wp-easycart' ),
			);
			?>
			<section class="ecsd2-card" id="co_flow" aria-labelledby="co_flow_title">
				<?php $this->card_head( 'co_flow', 'zap', __( 'How checkout flows', 'wp-easycart' ), __( 'From Checkout on the cart to the thank-you page.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group" data-co-key="ec_option_onepage_checkout" data-ecsu-key="ec_option_onepage_checkout_tabbed ec_option_onepage_checkout_cart_first ec_option_onepage_checkout_quantity_adjust_on">
							<span class="ecsd2-label" id="co_layout_q"><?php esc_html_e( 'One page or steps?', 'wp-easycart' ); ?></span>
							<?php
							$this->seg(
								'ec_option_onepage_checkout',
								array(
									'1' => __( 'One page', 'wp-easycart' ),
									'0' => __( 'Steps', 'wp-easycart' ),
								),
								$onepage ? '1' : '0',
								'co_layout_q',
								$locked ? array( '1' => true ) : array()
							);
							?>
							<?php if ( 'locked' === $state ) : ?>
								<p class="ecpr-note"><?php esc_html_e( 'One page is in your plan with Pro.', 'wp-easycart' ); ?> <?php echo $this->pro_button( 'onepage' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pro_button(). ?></p>
							<?php elseif ( 'update' === $state ) : ?>
								<p class="ecpr-note"><?php esc_html_e( 'One page needs a newer WP EasyCart PRO.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update WP EasyCart PRO', 'wp-easycart' ); ?></a></p>
							<?php endif; ?>
							<?php if ( $names && get_option( 'ec_option_onepage_checkout' ) ) : ?>
								<?php /* translators: %s: payment methods, e.g. "Realex HPP" */ ?>
								<p class="ecpr-note is-warn"><?php echo esc_html( sprintf( __( 'Checkout stays in steps while you take payments with %s.', 'wp-easycart' ), $this->join( $names ) ) ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( $onepage ) : ?>
							<div class="ecpr-group">
								<?php
								$this->switch_row( 'ec_option_onepage_checkout_cart_first', __( 'Show the cart first', 'wp-easycart' ), __( 'Shoppers see the cart, then the one-page checkout.', 'wp-easycart' ) );
								$this->switch_row( 'ec_option_onepage_checkout_quantity_adjust_on', __( 'Shoppers can change items on the checkout', 'wp-easycart' ), __( 'A − / + and a bin on each line of the order summary.', 'wp-easycart' ) );
								$this->switch_row( 'ec_option_onepage_checkout_tabbed', __( 'Show the one page as tabs', 'wp-easycart' ), __( 'Contact, shipping and payment one after another, on the same page.', 'wp-easycart' ) );
								?>
							</div>
						<?php else : ?>
							<div class="ecpr-group">
								<?php $this->switch_row( 'ec_option_skip_shipping_page', __( 'Skip the shipping step', 'wp-easycart' ), __( 'Shoppers go from their details straight to payment, on the first shipping method.', 'wp-easycart' ) ); ?>
							</div>
						<?php endif; ?>
						<div class="ecac-need ecco-line">
							<span><strong><?php esc_html_e( 'Accounts', 'wp-easycart' ); ?></strong> · <?php echo esc_html( implode( ' · ', $parts ) ); ?></span>
							<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=account' ) ); ?>"><?php esc_html_e( 'Change on Accounts', 'wp-easycart' ); ?></a>
						</div>
					</div>
					<div class="ecac-col ecac-show" aria-label="<?php esc_attr_e( 'What a shopper goes through', 'wp-easycart' ); ?>">
						<span class="ecac-show-title"><?php esc_html_e( 'What a shopper goes through', 'wp-easycart' ); ?></span>
						<ol class="ecac-flow">
							<?php foreach ( $steps as $step ) : ?>
								<li class="<?php echo esc_attr( '' !== $step[1] ? 'is-' . $step[1] : '' ); ?>"><?php echo esc_html( $step[0] ); ?></li>
							<?php endforeach; ?>
						</ol>
						<p class="ecpr-note"><?php echo esc_html( $onepage ? __( 'One page saves as the shopper types, so nothing is lost if they leave.', 'wp-easycart' ) : __( 'Each step is its own page; shoppers see the step they are on and can go back.', 'wp-easycart' ) ); ?></p>
						<?php if ( $funnel ) : ?>
							<div class="ecco-funnel">
								<?php
								$tiles = array(
									array( $funnel['checkout'], __( 'of carts start checkout', 'wp-easycart' ) ),
									array( $funnel['payment'], __( 'reach payment', 'wp-easycart' ) ),
									array( $funnel['order'], __( 'place the order', 'wp-easycart' ) ),
								);
								foreach ( $tiles as $tile ) :
									?>
									<span class="ecco-funnel-tile"><b><?php echo esc_html( number_format_i18n( round( 100 * $tile[0] / max( 1, $funnel['cart'] ) ) ) . '%' ); ?></b><span><?php echo esc_html( $tile[1] ); ?></span></span>
								<?php endforeach; ?>
							</div>
							<p class="ecpr-note"><?php esc_html_e( 'Last 30 days, from store activity.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-dashboard' ) . '#tab=carts' ); ?>"><?php esc_html_e( 'Reports › Carts', 'wp-easycart' ); ?></a></p>
						<?php endif; ?>
					</div>
				</div>
			</section>
			<?php
		}

		/** 2 The cart: its boxes as chips over a cart that follows them; the smallest order. */
		private function print_cart() {
			$minimum = (float) get_option( 'ec_option_minimum_order_total', 0 );
			$min_on  = $minimum > 0;
			$tips    = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'ec_option_default_tips', '15,18,20,25' ) ) ), 'strlen' );
			$est_zip = $this->on( 'ec_option_estimate_shipping_zip' );
			$est_cc  = $this->on( 'ec_option_estimate_shipping_country' );
			$amount  = $this->money_field( 'ecsu_chk_minimum', $minimum, __( 'Smallest order amount', 'wp-easycart' ), number_format( 25, max( 0, (int) self::money_format()['decimals'] ), (string) self::money_format()['dec'], '' ) );
			?>
			<section class="ecsd2-card" id="co_cart" aria-labelledby="co_cart_title">
				<?php $this->card_head( 'co_cart', 'cart', __( 'The cart', 'wp-easycart' ), __( 'Click a part to add or remove it. The cart beside changes as you go; the checkout’s summary follows it.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="co_cart_parts"><?php esc_html_e( 'What the cart offers', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="co_cart_parts">
								<?php
								$this->chip( 'ec_option_show_coupons', __( 'Discount code box', 'wp-easycart' ) );
								$this->chip( 'ec_option_show_giftcards', __( 'Gift card box', 'wp-easycart' ) );
								$this->chip( 'ec_option_use_estimate_shipping', __( 'Shipping estimate', 'wp-easycart' ) );
								$this->chip( 'ec_option_enable_tips', __( 'Ask for a tip', 'wp-easycart' ) );
								?>
							</div>
						</div>
						<div class="ecpr-group ecco-sub" data-ecsu-part="ec_option_use_estimate_shipping"<?php echo $this->on( 'ec_option_use_estimate_shipping' ) ? '' : ' hidden'; ?>>
							<span class="ecsd2-label" id="co_est_parts"><?php esc_html_e( 'The shipping estimate asks for', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="co_est_parts">
								<?php
								$this->chip( 'ec_option_estimate_shipping_zip', __( 'ZIP or postal code', 'wp-easycart' ) );
								$this->chip( 'ec_option_estimate_shipping_country', __( 'Country', 'wp-easycart' ) );
								?>
							</div>
						</div>
						<div class="ecpr-group ecco-sub" data-ecsu-part="ec_option_enable_tips"<?php echo $this->on( 'ec_option_enable_tips' ) ? '' : ' hidden'; ?>>
							<label class="ecsd2-field" data-co-key="ec_option_default_tips"><span class="ecsd2-label"><?php esc_html_e( 'Tip choices ( percent )', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input ecco-short" id="co_tips" data-ecsu-set="ec_option_default_tips" value="<?php echo esc_attr( implode( ', ', $tips ) ); ?>" placeholder="15, 18, 20, 25" /><span class="ecsd2-help"><?php esc_html_e( 'Shoppers can type their own amount too. Saves when you leave the box.', 'wp-easycart' ); ?></span></label>
						</div>
						<div class="ecpr-group ecco-sub" data-ecsu-part="ec_option_show_giftcards"<?php echo $this->on( 'ec_option_show_giftcards' ) ? '' : ' hidden'; ?>>
							<?php $this->switch_row( 'ec_option_gift_card_shipping_allowed', __( 'Gift cards pay for shipping and tax too', 'wp-easycart' ), __( 'Off: a gift card pays for products only.', 'wp-easycart' ) ); ?>
						</div>
						<div class="ecpr-group" data-co-key="ec_option_cart_item_order">
							<span class="ecsd2-label" id="co_cart_order"><?php esc_html_e( 'Items are listed', 'wp-easycart' ); ?></span>
							<?php
							/* 6.0.8 ( #906 ): the order of the cart's lines ( ec_db::cart_order_sql() ). */
							$this->seg(
								'ec_option_cart_item_order',
								array(
									'added'  => __( 'In the order added', 'wp-easycart' ),
									'newest' => __( 'Newest first', 'wp-easycart' ),
									'title'  => __( 'A to Z', 'wp-easycart' ),
								),
								(string) get_option( 'ec_option_cart_item_order', 'added' ),
								'co_cart_order'
							);
							?>
						</div>
						<div class="ecpr-group" data-co-key="ec_option_minimum_order_total">
							<div class="ecpr-sw">
								<label class="ecst-toggle<?php echo $min_on ? ' is-on' : ''; ?>"><input type="checkbox" role="switch" id="ecsu_chk_min_on" data-ecsu-chk="minimum_on" data-saved="<?php echo $min_on ? '1' : '0'; ?>" aria-controls="ecsu_chk_min_box" aria-describedby="ecsu_chk_min_tip"<?php checked( $min_on ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
								<span class="ecpr-sw-text"><label for="ecsu_chk_min_on"><?php esc_html_e( 'Require a smallest order amount', 'wp-easycart' ); ?></label><span class="ecpr-tip" id="ecsu_chk_min_tip"><?php esc_html_e( 'What the items add up to, before shipping and tax.', 'wp-easycart' ); ?></span></span>
							</div>
							<div class="ecsu-min-box ecco-sub" id="ecsu_chk_min_box"<?php echo $min_on ? '' : ' hidden'; ?>>
								<span class="ecco-inline"><?php echo $amount; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- money_field() escapes. ?><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-chk="minimum"><?php echo esc_html( $min_on ? __( 'Save amount', 'wp-easycart' ) : __( 'Turn on', 'wp-easycart' ) ); ?></button></span>
							</div>
						</div>
					</div>
					<div class="ecac-col ecac-show ecco-cartpv" aria-hidden="true">
						<span class="ecac-show-title"><?php esc_html_e( 'Your cart', 'wp-easycart' ); ?></span>
						<span class="ecco-line-item"><span class="ecco-thumb"></span><span><b><?php esc_html_e( 'A product', 'wp-easycart' ); ?></b><i><?php esc_html_e( 'Qty 2', 'wp-easycart' ); ?></i></span><span><?php echo esc_html( $this->money( 16 ) ); ?></span></span>
						<span class="ecco-line-item"><span class="ecco-thumb is-b"></span><span><b><?php esc_html_e( 'Another product', 'wp-easycart' ); ?></b><i><?php esc_html_e( 'Qty 1', 'wp-easycart' ); ?></i></span><span><?php echo esc_html( $this->money( 34 ) ); ?></span></span>
						<span class="ecco-box" data-ecsu-part="ec_option_show_coupons"<?php echo $this->on( 'ec_option_show_coupons' ) ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Discount code', 'wp-easycart' ); ?></span><b><?php esc_html_e( 'Apply', 'wp-easycart' ); ?></b></span>
						<span class="ecco-box" data-ecsu-part="ec_option_show_giftcards"<?php echo $this->on( 'ec_option_show_giftcards' ) ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Gift card number', 'wp-easycart' ); ?></span><b><?php esc_html_e( 'Apply', 'wp-easycart' ); ?></b></span>
						<span class="ecco-box" data-ecsu-part="ec_option_use_estimate_shipping"<?php echo $this->on( 'ec_option_use_estimate_shipping' ) ? '' : ' hidden'; ?>><span><?php echo esc_html( ( $est_cc && $est_zip ) ? __( 'Country and ZIP code', 'wp-easycart' ) : ( $est_cc ? __( 'Country', 'wp-easycart' ) : __( 'ZIP code', 'wp-easycart' ) ) ); ?></span><b><?php esc_html_e( 'Estimate', 'wp-easycart' ); ?></b></span>
						<span class="ecco-tips" data-ecsu-part="ec_option_enable_tips"<?php echo $this->on( 'ec_option_enable_tips' ) ? '' : ' hidden'; ?>><b><?php esc_html_e( 'Add a tip', 'wp-easycart' ); ?></b>
							<?php foreach ( array_slice( $tips, 0, 4 ) as $i => $tip ) : ?>
								<span class="<?php echo 1 === $i ? 'is-on' : ''; ?>"><?php echo esc_html( $tip . '%' ); ?></span>
							<?php endforeach; ?>
						</span>
						<span class="ecco-total"><span><?php esc_html_e( 'Subtotal', 'wp-easycart' ); ?></span><b><?php echo esc_html( $this->money( 50 ) ); ?></b></span>
						<?php if ( $min_on ) : ?>
							<?php /* translators: %s: an amount of money */ ?>
							<span class="ecpr-note"><?php echo esc_html( sprintf( __( 'Orders under %s can’t check out.', 'wp-easycart' ), $this->money( $minimum ) ) ); ?></span>
						<?php endif; ?>
						<span class="ecac-demo-btn ecco-wide"><?php esc_html_e( 'Checkout', 'wp-easycart' ); ?></span>
					</div>
				</div>
			</section>
			<?php
		}

		/** 3 What checkout asks for: phone and company, more parts as chips, country and state; a form that follows them. */
		private function print_asks() {
			$ask      = array(
				'off'      => __( 'Don’t ask', 'wp-easycart' ),
				'optional' => __( 'Optional', 'wp-easycart' ),
				'required' => __( 'Required', 'wp-easycart' ),
			);
			$phone    = $this->ask_state( 'phone' );
			$company  = $this->ask_state( 'company' );
			$vat      = '' !== $this->region() || ( class_exists( 'wp_easycart_tax_setup' ) && method_exists( 'wp_easycart_tax_setup', 'system' ) && 'vat' === wp_easycart_tax_setup::system( $this->country() ) ) || $this->on( 'ec_option_collect_vat_registration_number' );
			$extra    = $this->field( 'ec_option_enable_extra_email' );
			$extra_lk = $extra && wp_easycart_admin_settings_registry::is_locked( $extra );
			$live     = class_exists( 'wp_easycart_admin_payment_v2' ) ? (string) wp_easycart_admin_payment_v2::active( 'live' ) : '';
			$country  = $this->field( 'ec_option_default_country' );
			$options  = $country ? (array) wp_easycart_admin_settings_registry::options( $country ) : array();
			$chosen   = (string) $this->val( 'ec_option_default_country' );
			$first    = $this->on( 'ec_option_display_country_top' );
			$lists    = $this->on( 'ec_option_use_country_dropdown' ) && $this->on( 'ec_option_use_state_dropdown' );
			$fields   = $this->settings_url( 'checkout-fields' );
			?>
			<section class="ecsd2-card" id="co_asks" aria-labelledby="co_asks_title">
				<?php $this->card_head( 'co_asks', 'file-text', __( 'What checkout asks for', 'wp-easycart' ), __( 'Every field you don’t need is one less to fill in. The form beside follows your choices.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group ecco-asks">
							<div class="ecco-ask" data-co-key="ec_option_collect_user_phone" data-ecsu-key="ec_option_user_phone_required"><span class="ecsd2-label" id="co_phone_q"><?php esc_html_e( 'Phone number', 'wp-easycart' ); ?></span><?php echo $this->pills( 'ask', 'phone', $ask, $phone, 'co_phone_q' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pills(). ?></div>
							<div class="ecco-ask" data-co-key="ec_option_enable_company_name" data-ecsu-key="ec_option_enable_company_name_required"><span class="ecsd2-label" id="co_company_q"><?php esc_html_e( 'Company name', 'wp-easycart' ); ?></span><?php echo $this->pills( 'ask', 'company', $ask, $company, 'co_company_q' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pills(). ?></div>
						</div>
						<div class="ecpr-group">
							<span class="ecsd2-label" id="co_more_parts"><?php esc_html_e( 'Also ask for', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="co_more_parts">
								<?php
								$this->chip( 'ec_option_use_address2', __( 'Address line 2', 'wp-easycart' ) );
								$this->chip( 'ec_option_user_order_notes', __( 'Order notes', 'wp-easycart' ) );
								if ( $vat ) {
									$this->chip( 'ec_option_collect_vat_registration_number', __( 'VAT number', 'wp-easycart' ) );
								}
								if ( $extra_lk ) {
									$this->locked_chip( __( 'Second email', 'wp-easycart' ), 'extra_email' );
								} else {
									$this->chip( 'ec_option_enable_extra_email', __( 'Second email', 'wp-easycart' ) );
								}
								?>
							</div>
							<?php if ( 'stripe_connect' === $live && 'on' === $this->onepage_state() ) : ?>
								<div class="ecpr-sw" data-co-key="ec_option_stripe_address_autocomplete">
									<?php $on = (bool) get_option( 'ec_option_stripe_address_autocomplete' ); ?>
									<label class="ecst-toggle<?php echo $on ? ' is-on' : ''; ?>"><input type="checkbox" role="switch" id="co_sw_autocomplete" data-ecsu-chk="switch" data-key="ec_option_stripe_address_autocomplete"<?php checked( $on ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
									<span class="ecpr-sw-text"><label for="co_sw_autocomplete"><?php esc_html_e( 'Suggest addresses as shoppers type', 'wp-easycart' ); ?></label><span class="ecpr-tip"><?php esc_html_e( 'Through Stripe, on the one-page checkout.', 'wp-easycart' ); ?></span></span>
								</div>
							<?php endif; ?>
						</div>
						<div class="ecpr-group">
							<label class="ecsd2-field" data-co-key="ec_option_default_country"><span class="ecsd2-label" id="co_country_label"><?php esc_html_e( 'Preselected country', 'wp-easycart' ); ?></span>
								<select class="ecsd2-select" id="co_country" data-ecsu-set="ec_option_default_country" data-ecsu-combo="<?php esc_attr_e( 'Search countries', 'wp-easycart' ); ?>" aria-labelledby="co_country_label" aria-describedby="co_country_help">
									<?php foreach ( $options as $value => $words ) : ?>
										<option value="<?php echo esc_attr( (string) $value ); ?>"<?php selected( (string) $value, $chosen ); ?>><?php echo esc_html( is_array( $words ) ? ( isset( $words['label'] ) ? $words['label'] : '' ) : $words ); ?></option>
									<?php endforeach; ?>
								</select>
								<span class="ecsd2-help" id="co_country_help"><?php esc_html_e( 'Shoppers can pick another. The example form uses it.', 'wp-easycart' ); ?></span>
							</label>
							<?php
							/* 6.0.7: checkout starts on another country than the store's ( Store details says so too ). */
							$mis = ( class_exists( 'wp_easycart_admin_setup_store' ) && method_exists( 'wp_easycart_admin_setup_store', 'preselect_mismatch' ) ) ? wp_easycart_admin_setup_store::preselect_mismatch() : null;
							if ( $mis ) :
								$store_name = wp_easycart_admin_setup_store::country_name( $mis['store'] );
								?>
								<div class="ecsd2-warn ecco-preselect" id="co_preselect">
									<?php /* translators: %s: the store's country */ ?>
									<span><?php echo esc_html( sprintf( __( 'Your store’s country is %s.', 'wp-easycart' ), $store_name ) ); ?></span>
									<?php /* translators: %s: the store's country */ ?>
									<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-set="ec_option_default_country" data-ecsu-value="<?php echo esc_attr( $mis['store'] ); ?>"><?php echo esc_html( sprintf( __( 'Preselect %s', 'wp-easycart' ), $store_name ) ); ?></button>
								</div>
							<?php endif; ?>
							<?php
							$this->switch_row( 'ec_option_display_country_top', __( 'Ask for the country before the address', 'wp-easycart' ), __( 'The address fields then follow that country’s layout.', 'wp-easycart' ) );
							?>
							<div class="ecpr-sw" data-co-key="ec_option_use_country_dropdown" data-ecsu-key="ec_option_use_state_dropdown">
								<label class="ecst-toggle<?php echo $lists ? ' is-on' : ''; ?>"><input type="checkbox" role="switch" id="co_sw_lists" data-ecsu-set="lists"<?php checked( $lists ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
								<span class="ecpr-sw-text"><label for="co_sw_lists"><?php esc_html_e( 'Countries and states as lists', 'wp-easycart' ); ?></label><span class="ecpr-tip"><?php esc_html_e( 'Off: shoppers type them.', 'wp-easycart' ); ?></span></span>
							</div>
						</div>
						<p class="ecpr-note"><?php esc_html_e( 'Questions of your own, such as a delivery date or a gift message:', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( $fields ); ?>"><?php esc_html_e( 'Checkout fields', 'wp-easycart' ); ?></a></p>
					</div>
					<?php $this->print_asks_form( $phone, $company, $first, $lists, $chosen ); ?>
				</div>
			</section>
			<?php
		}

		/**
		 * An example shopper for the checkout form preview: an address as people in that country write it ( made up; phone numbers
		 * from ranges kept for examples where a country has one ). Countries not listed get a plain example without a town.
		 *
		 * @param string $cc Country.
		 * @return array first, last, street, street2, city, region, postal, phone.
		 */
		private static function sample_shopper( $cc ) {
			$people = array(
				'US' => array( 'Jane', 'Cooper', '1200 Market Street', 'Apt 4B', 'San Francisco', 'California', '94102', '(415) 555-0134' ),
				'CA' => array( 'Olivia', 'Tremblay', '220 Queen Street West', 'Suite 310', 'Toronto', 'Ontario', 'M5V 2Z4', '(416) 555-0178' ),
				'GB' => array( 'Amelia', 'Clarke', '14 Abbey Road', 'Flat 2', 'London', 'Greater London', 'NW8 9AY', '020 7946 0321' ),
				'IE' => array( 'Siobhán', 'Murphy', '12 Merrion Square', 'Apartment 3', 'Dublin', 'Dublin', 'D02 XY45', '087 555 0142' ),
				'AU' => array( 'Charlotte', 'Nguyen', '48 George Street', 'Unit 5', 'Sydney', 'New South Wales', '2000', '(02) 5550 1234' ),
				'NZ' => array( 'Mia', 'Thompson', '30 Queen Street', 'Level 2', 'Auckland', 'Auckland', '1010', '09 555 0145' ),
				'DE' => array( 'Lena', 'Schmidt', 'Hauptstraße 12', '2. OG', 'Berlin', 'Berlin', '10115', '030 5550123' ),
				'AT' => array( 'Anna', 'Gruber', 'Mariahilfer Straße 45', 'Top 6', 'Wien', 'Wien', '1060', '01 5550123' ),
				'CH' => array( 'Laura', 'Meier', 'Bahnhofstrasse 21', '3. Stock', 'Zürich', 'Zürich', '8001', '044 555 01 23' ),
				'FR' => array( 'Camille', 'Martin', '25 rue de la Paix', 'Bâtiment B', 'Paris', 'Île-de-France', '75002', '01 55 50 12 34' ),
				'BE' => array( 'Emma', 'Peeters', 'Rue Neuve 18', 'Boîte 3', 'Bruxelles', 'Bruxelles', '1000', '02 555 01 23' ),
				'NL' => array( 'Sophie', 'de Vries', 'Prinsengracht 263', '2e verdieping', 'Amsterdam', 'Noord-Holland', '1016 GV', '020 555 0123' ),
				'ES' => array( 'Lucía', 'García', 'Calle de Alcalá 42', '3º B', 'Madrid', 'Madrid', '28014', '915 550 123' ),
				'IT' => array( 'Giulia', 'Rossi', 'Via del Corso 120', 'Interno 4', 'Roma', 'Roma', '00186', '06 5550 1234' ),
				'PT' => array( 'Beatriz', 'Silva', 'Rua Augusta 85', '2º Esq.', 'Lisboa', 'Lisboa', '1100-048', '21 555 0123' ),
				'SE' => array( 'Elsa', 'Andersson', 'Drottninggatan 50', 'Lgh 1101', 'Stockholm', 'Stockholm', '111 21', '08 555 012 34' ),
				'DK' => array( 'Freja', 'Nielsen', 'Strøget 10', '2. tv.', 'København', 'Hovedstaden', '1160', '33 55 50 12' ),
				'NO' => array( 'Nora', 'Hansen', 'Karl Johans gate 22', 'H0301', 'Oslo', 'Oslo', '0159', '22 55 50 12' ),
				'FI' => array( 'Aino', 'Virtanen', 'Mannerheimintie 14', 'A 5', 'Helsinki', 'Uusimaa', '00100', '09 555 0123' ),
				'PL' => array( 'Zuzanna', 'Nowak', 'ul. Marszałkowska 84', 'm. 12', 'Warszawa', 'Mazowieckie', '00-514', '22 555 01 23' ),
				'JP' => array( 'Yui', 'Sato', '1-2-3 Ginza', 'Room 501', 'Chuo-ku', 'Tokyo', '104-0061', '03-5550-0123' ),
				'MX' => array( 'Sofía', 'Hernández', 'Av. Paseo de la Reforma 222', 'Depto. 5', 'Ciudad de México', 'Ciudad de México', '06600', '55 5550 1234' ),
				'BR' => array( 'Ana', 'Souza', 'Av. Paulista 1000', 'Apto 52', 'São Paulo', 'São Paulo', '01310-100', '(11) 5555-0123' ),
				'IN' => array( 'Ananya', 'Sharma', '21 MG Road', 'Flat 4B', 'Bengaluru', 'Karnataka', '560001', '080 5550 1234' ),
				'ZA' => array( 'Thandi', 'Nkosi', '15 Long Street', 'Unit 3', 'Cape Town', 'Western Cape', '8001', '021 555 0123' ),
				'SG' => array( 'Wei Ling', 'Tan', '10 Orchard Road', '#05-12', 'Singapore', '', '238880', '6555 0123' ),
			);
			$row    = isset( $people[ $cc ] ) ? $people[ $cc ] : array( 'Alex', 'Morgan', '12 Market Street', 'Suite 4', '', '', '', '' );
			return array_combine( array( 'first', 'last', 'street', 'street2', 'city', 'region', 'postal', 'phone' ), $row );
		}

		/**
		 * The checkout form as a shopper in the preselected country sees it, filled in by an example shopper: the store's own words,
		 * that country's order of town, region and postcode ( wp_easycart_address::form_layout() ), the parts the switches ask for.
		 *
		 * @param string $phone   off | optional | required.
		 * @param string $company off | optional | required.
		 * @param bool   $first   The country comes first.
		 * @param bool   $lists   Countries and regions are lists.
		 * @param string $chosen  The preselected country ( '0' none ).
		 */
		private function print_asks_form( $phone, $company, $first, $lists, $chosen ) {
			$cc = strtoupper( (string) $chosen );
			if ( '' === $cc || '0' === $cc ) {
				$cc = '' !== $this->country() ? $this->country() : 'US';
			}
			$who      = self::sample_shopper( $cc );
			$lang     = function_exists( 'wp_easycart_language' ) ? wp_easycart_language() : null;
			$phrase   = function ( $key, $fallback ) use ( $lang ) {
				$words = $lang ? trim( wp_strip_all_tags( html_entity_decode( (string) $lang->get_text( 'cart_billing_information', $key ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
				return '' !== $words ? $words : $fallback;
			};
			$optional = $lang ? trim( wp_strip_all_tags( (string) $lang->get_text( 'cart_form_notices', 'cart_field_optional' ) ) ) : '';
			$optional = '' !== $optional ? $optional : __( '( optional )', 'wp-easycart' );
			$labels   = class_exists( 'wp_easycart_regions' ) ? wp_easycart_regions::labels() : array();
			$region_w = isset( $labels[ $cc ]['region'] ) && '' !== $labels[ $cc ]['region'] ? $labels[ $cc ]['region'] : $phrase( 'cart_billing_information_state', __( 'State', 'wp-easycart' ) );
			$postal_w = isset( $labels[ $cc ]['postal'] ) && '' !== $labels[ $cc ]['postal'] ? $labels[ $cc ]['postal'] : $phrase( 'cart_billing_information_zip', __( 'Zip Code', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_regions' ) && ! wp_easycart_regions::required( $cc ) ) {
				$region_w .= ' ' . $optional;
			}
			$layout  = class_exists( 'wp_easycart_address' ) ? wp_easycart_address::form_layout( $cc ) : 'csz';
			$no_zip  = class_exists( 'wp_easycart_address' ) && in_array( $cc, wp_easycart_address::no_postcode(), true );
			$country = class_exists( 'wp_easycart_address' ) ? wp_easycart_address::country_name( $cc ) : $cc;
			$email   = sanitize_title( remove_accents( $who['first'] ) ) . '.' . sanitize_title( remove_accents( $who['last'] ) ) . '@example.com';
			$field   = function ( $label, $value, $extra = '', $attrs = '' ) {
				echo '<span class="ecac-field' . ( '' !== $extra ? ' ' . esc_attr( $extra ) : '' ) . '"' . $attrs . '><i>' . esc_html( $label ) . '</i><span class="ecco-v">' . esc_html( $value ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is built below from escaped parts.
			};
			$part    = function ( $key ) {
				return ' data-ecsu-part="' . esc_attr( $key ) . '"' . ( $this->on( $key ) ? '' : ' hidden' );
			};
			$select  = $lists ? ' ecco-select' : '';
			$place   = array(
				'city'   => array( $phrase( 'cart_billing_information_city', __( 'City', 'wp-easycart' ) ), $who['city'], 'ecco-p-city' ),
				'region' => array( $region_w, $who['region'], 'ecco-p-region' . $select ),
				'postal' => array( $postal_w, $who['postal'], 'ecco-p-postal' ),
			);
			$order   = array(
				'csz'   => array( 'city', 'region', 'postal' ),
				'zc'    => array( 'postal', 'city', 'region' ),
				'cz'    => array( 'city', 'postal', 'region' ),
				'stack' => array( 'city', 'region', 'postal' ),
				'cs'    => array( 'city', 'region', 'postal' ),
			);
			$order   = isset( $order[ $layout ] ) ? $order[ $layout ] : $order['csz'];
			if ( $no_zip ) {
				$order = array_values( array_diff( $order, array( 'postal' ) ) );
			}
			$country_field = function () use ( $field, $phrase, $country, $select ) {
				$field( $phrase( 'cart_billing_information_country', __( 'Country', 'wp-easycart' ) ), $country, 'ecco-country' . $select );
			};
			?>
			<div class="ecac-col ecac-show ecac-form ecco-form" aria-hidden="true">
				<span class="ecco-form-head"><span class="ecac-form-title"><?php esc_html_e( 'Checkout details', 'wp-easycart' ); ?></span><?php /* translators: %s: a country */ ?><span class="ecco-form-note"><?php echo esc_html( sprintf( __( 'Example: a shopper in %s', 'wp-easycart' ), $country ) ); ?></span></span>
				<?php
				$field( __( 'Email', 'wp-easycart' ), $email );
				$field( __( 'Second email', 'wp-easycart' ) . ' ' . $optional, 'accounts@example.com', '', $part( 'ec_option_enable_extra_email' ) );
				if ( $first ) {
					$country_field();
				}
				echo '<span class="ecac-two">';
				$field( $phrase( 'cart_billing_information_first_name', __( 'First name', 'wp-easycart' ) ), $who['first'] );
				$field( $phrase( 'cart_billing_information_last_name', __( 'Last name', 'wp-easycart' ) ), $who['last'] );
				echo '</span>';
				if ( 'off' !== $company ) {
					$field( $phrase( 'cart_billing_information_company_name', __( 'Company name', 'wp-easycart' ) ) . ( 'optional' === $company ? ' ' . $optional : '' ), '' );
				}
				$field( $phrase( 'cart_billing_information_address', __( 'Address', 'wp-easycart' ) ), $who['street'] );
				$field( $phrase( 'cart_billing_information_address2', __( 'Apartment, suite, etc.', 'wp-easycart' ) ) . ' ' . $optional, $who['street2'], '', $part( 'ec_option_use_address2' ) );
				echo '<span class="ecco-place is-' . esc_attr( $no_zip ? 'cs-nozip' : $layout ) . '">';
				foreach ( $order as $key ) {
					$field( $place[ $key ][0], $place[ $key ][1], $place[ $key ][2] );
				}
				echo '</span>';
				if ( ! $first ) {
					$country_field();
				}
				if ( 'off' !== $phone ) {
					$field( $phrase( 'cart_billing_information_phone', __( 'Phone', 'wp-easycart' ) ) . ( 'optional' === $phone ? ' ' . $optional : '' ), $who['phone'] );
				}
				$field( $phrase( 'cart_billing_information_vat_registration_number', __( 'VAT number', 'wp-easycart' ) ) . ' ' . $optional, '', '', $part( 'ec_option_collect_vat_registration_number' ) );
				?>
				<span class="ecac-field"<?php echo $part( 'ec_option_user_order_notes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $part. ?>><i><?php echo esc_html( __( 'Order notes', 'wp-easycart' ) . ' ' . $optional ); ?></i><span class="ecco-v is-tall"><?php esc_html_e( 'Please leave it with a neighbour if nobody is home.', 'wp-easycart' ); ?></span></span>
				<span class="ecac-demo-btn"><?php esc_html_e( 'Continue', 'wp-easycart' ); ?></span>
			</div>
			<?php
		}

		/** 4 Terms, privacy and returns ( D22 ): a tile per page with its state and fix, the terms box, the foot-of-checkout links. */
		private function print_terms() {
			$pages  = $this->policies();
			$region = $this->region();
			if ( 'eu' === $region ) {
				$line = __( 'EU shoppers see your terms and withdrawal information before they pay.', 'wp-easycart' );
			} elseif ( 'uk' === $region ) {
				$line = __( 'UK shoppers should see your terms and cancellation rights before they pay.', 'wp-easycart' );
			} else {
				$line = __( 'A terms box isn’t required everywhere, but every store needs these pages, and payment providers look for them.', 'wp-easycart' );
			}
			?>
			<section class="ecsd2-card" id="ecsu_step_policies" aria-labelledby="co_terms_title">
				<?php $this->card_head( 'co_terms', 'scale', __( 'Terms, privacy and returns', 'wp-easycart' ), $line ); ?>
				<div class="ecco-tiles">
					<?php
					foreach ( array( 'terms', 'privacy', 'returns' ) as $type ) {
						if ( isset( $pages[ $type ] ) ) {
							echo $this->policy_tile( $type, $pages[ $type ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in policy_tile().
						}
					}
					?>
				</div>
				<p class="ecpr-note"><?php esc_html_e( 'A drafted page is built from your store’s answers: your business details, where you ship, how you take payment and your returns answers. Read it and change what you need; nothing is published until you publish it.', 'wp-easycart' ); ?></p>
				<div class="ecsd2-two">
					<?php
					$this->switch_row( 'ec_option_require_terms_agreement', __( 'Shoppers agree to your terms before paying', 'wp-easycart' ), __( 'A tick box beside Place order, linking your terms and privacy policy. Express buttons show it too.', 'wp-easycart' ) );
					$this->switch_row( 'ec_option_checkout_policy_links', __( 'Link the three pages at the foot of checkout', 'wp-easycart' ), __( 'Only pages that are published show.', 'wp-easycart' ) );
					?>
				</div>
			</section>
			<?php
		}

		/**
		 * One policy page's tile: linked ( published or a draft ), WordPress's own draft, or missing.
		 *
		 * @param string $type terms | privacy | returns.
		 * @param array  $page wp_easycart_checkout_policies::pages() entry.
		 * @return string
		 */
		private function policy_tile( $type, $page ) {
			$names   = array(
				'terms'   => __( 'Terms and conditions', 'wp-easycart' ),
				'privacy' => __( 'Privacy policy', 'wp-easycart' ),
				'returns' => __( 'Returns and refunds', 'wp-easycart' ),
			);
			$actions = array();
			if ( '' === $page['url'] ) {
				$tone      = 'bad';
				$state     = __( 'No page', 'wp-easycart' );
				$text      = 'terms' === $type && get_option( 'ec_option_require_terms_agreement' ) ? __( 'The terms box links to nothing yet.', 'wp-easycart' ) : __( 'No page linked yet.', 'wp-easycart' );
				$actions[] = '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-chk="draft" data-key="' . esc_attr( $type ) . '">' . esc_html( 'returns' === $type ? __( 'Draft it from your returns answers', 'wp-easycart' ) : __( 'Draft it from your answers', 'wp-easycart' ) ) . '</button>';
				$actions[] = $this->page_picker( $type );
			} else {
				$post  = $page['post_id'] > 0 ? get_post( $page['post_id'] ) : null;
				$title = $post ? get_the_title( $post ) : $page['url'];
				if ( 'publish' === $page['status'] ) {
					$tone  = 'on';
					$state = __( 'Published', 'wp-easycart' );
					$text  = $title;
				} else {
					$tone  = 'warn';
					$state = __( 'Draft', 'wp-easycart' );
					/* translators: %s: page title */
					$text = 'wp_privacy' === $page['source'] ? sprintf( __( 'WordPress made one: %s. Read it, then publish it.', 'wp-easycart' ), $title ) : sprintf( __( '%s, not published yet. Read it, then publish it.', 'wp-easycart' ), $title );
				}
				if ( $post ) {
					if ( 'publish' !== $page['status'] && current_user_can( 'publish_pages' ) && current_user_can( 'edit_post', $post->ID ) ) {
						$actions[] = '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-chk="publish" data-key="' . esc_attr( $type ) . '">' . esc_html( 'wp_privacy' === $page['source'] ? __( 'Publish and use it', 'wp-easycart' ) : __( 'Publish', 'wp-easycart' ) ) . '</button>';
					}
					$actions[] = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( get_edit_post_link( $post->ID, '' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>';
				}
				if ( 'publish' === $page['status'] ) {
					$actions[] = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'wp-easycart' ) . '</a>';
				}
				$actions[] = $this->page_picker( $type, $page['post_id'] );
			}
			if ( 'returns' !== $type ) {
				$actions[] = $this->address_box( $type, $page['post_id'] > 0 ? '' : $page['url'] );
			}
			$marks = array(
				'terms'   => 'ec_option_terms_link',
				'privacy' => 'ec_option_privacy_link',
				'returns' => 'ec_option_returns_page',
			);
			return '<div class="ecco-tile is-' . esc_attr( $tone ) . '" data-policy="' . esc_attr( $type ) . '" data-ecsu-key="' . esc_attr( $marks[ $type ] ) . '"><span class="ecco-tile-head"><b>' . esc_html( $names[ $type ] ) . '</b>' . self::pill( $tone, $state ) . '</span><span class="ecco-tile-text">' . esc_html( $text ) . '</span><span class="ecsu-actions">' . implode( '', $actions ) . '</span></div>';
		}

		/**
		 * A list of the site's pages to link instead.
		 *
		 * @param string $type     terms | privacy | returns.
		 * @param int    $selected The page linked now.
		 * @return string
		 */
		private function page_picker( $type, $selected = 0 ) {
			static $pages = null;
			if ( null === $pages ) {
				$pages = get_pages(
					array(
						'post_status' => array( 'publish', 'draft', 'private' ),
						'sort_column' => 'post_title',
						'number'      => 200,
					)
				);
			}
			$label = $selected ? __( 'Link another page', 'wp-easycart' ) : __( 'Or link a page you have', 'wp-easycart' );
			$out   = '<select class="ecsu-in ecsu-policy-pick" data-ecsu-chk="link" data-key="' . esc_attr( $type ) . '" aria-label="' . esc_attr( $label ) . '"><option value="">' . esc_html( $label ) . '</option>';
			if ( 'returns' !== $type ) {
				$out .= '<option value="url">' . esc_html__( 'Use an address instead…', 'wp-easycart' ) . '</option>';
			}
			foreach ( (array) $pages as $page ) {
				$title = '' !== trim( $page->post_title ) ? $page->post_title : __( '( no title )', 'wp-easycart' );
				if ( 'publish' !== $page->post_status ) {
					/* translators: %s: page title */
					$title = sprintf( __( '%s (draft)', 'wp-easycart' ), $title );
				}
				$out .= '<option value="' . esc_attr( (string) $page->ID ) . '"' . selected( (int) $selected, (int) $page->ID, false ) . '>' . esc_html( $title ) . '</option>';
			}
			return $out . '</select>';
		}

		/**
		 * An address to link instead of a page ( a page on another site, a post ), shown when the picker's "Use an address instead…" is
		 * chosen, or while an address is linked.
		 *
		 * @since 6.0.7
		 * @param string $type terms | privacy.
		 * @param string $url  The address linked now, when it is no page of this site.
		 * @return string
		 */
		private function address_box( $type, $url ) {
			$label = 'privacy' === $type ? __( 'Address of your privacy policy', 'wp-easycart' ) : __( 'Address of your terms and conditions', 'wp-easycart' );
			return '<span class="ecco-url" data-policy-url="' . esc_attr( $type ) . '"' . ( '' === $url ? ' hidden' : '' ) . '><input type="url" class="ecsu-in" id="co_url_' . esc_attr( $type ) . '" value="' . esc_attr( $url ) . '" placeholder="https://" aria-label="' . esc_attr( $label ) . '" /><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-chk="link_url" data-key="' . esc_attr( $type ) . '">' . esc_html__( 'Use this address', 'wp-easycart' ) . '</button></span>';
		}

		/**
		 * Link an address as the terms or privacy page.
		 *
		 * @since 6.0.7
		 * @param string $type terms | privacy.
		 * @param string $url  Address.
		 * @return true|WP_Error
		 */
		public static function link_address( $type, $url ) {
			$url = trim( (string) $url );
			/* A whole address of its own ( esc_url_raw() alone would make one of any words ). */
			if ( ! preg_match( '#^https?://#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
				return new WP_Error( 'wp_easycart_setup_url', __( 'Enter the page’s full address, starting with https://', 'wp-easycart' ) );
			}
			return self::set( 'privacy' === $type ? 'ec_option_privacy_link' : 'ec_option_terms_link', esc_url_raw( $url, array( 'http', 'https' ) ) );
		}

		/**
		 * 5 The payment step. The question ( which way starts picked ) is a radio group of its own; "What shoppers see" below it is the
		 * step as the store draws it: only the ways it offers, the one picked first open with its form. A picked way that isn't offered
		 * says so, and the preview opens on the way the store falls back to ( get_selected_payment_method(): card, then a payment site,
		 * then bank transfer ). The preview follows a new pick at once: each way holds a marker per value that opens it ( data-ecsu-when ).
		 */
		private function print_payment() {
			$ways    = $this->pay_ways();
			$first   = (string) $this->val( 'ec_option_default_payment_type' );
			$live    = class_exists( 'wp_easycart_admin_payment_v2' ) ? (string) wp_easycart_admin_payment_v2::active( 'live' ) : '';
			$own     = ! in_array( $live, array( 'stripe', 'stripe_connect', 'square' ), true );
			$offered = array_keys( array_filter( wp_list_pluck( $ways, 'on' ) ) );
			$back    = $offered ? $offered[0] : '';
			$picked  = isset( $ways[ $first ] ) ? $first : '';
			$tab     = '' !== $picked ? $picked : (string) key( $ways );
			$opens   = in_array( $first, $offered, true ) ? $first : $back;
			$key     = 'ec_option_default_payment_type';
			?>
			<section class="ecsd2-card" id="co_pay" aria-labelledby="co_pay_title" data-co-key="ec_option_default_payment_type">
				<?php $this->card_head( 'co_pay', 'credit-card', __( 'The payment step', 'wp-easycart' ), __( 'Who takes payments is set in Payments; this is how the step looks.', 'wp-easycart' ) ); ?>
				<div class="ecpr-group">
					<span class="ecsd2-label" id="co_pay_q"><?php esc_html_e( 'Which way to pay is picked when shoppers reach the payment step?', 'wp-easycart' ); ?></span>
					<div class="ecpr-tiles ecco-picks" role="radiogroup" aria-labelledby="co_pay_q" aria-describedby="co_pay_hint">
						<?php foreach ( $ways as $value => $way ) : ?>
							<?php $on = $value === $picked; ?>
							<button type="button" role="radio" class="ecpr-tile ecco-pick<?php echo $on ? ' is-on' : ''; ?><?php echo $way['on'] ? '' : ' is-off'; ?>" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" tabindex="<?php echo $value === $tab ? '0' : '-1'; ?>" data-ecsu-set="<?php echo esc_attr( $key ); ?>" data-ecsu-value="<?php echo esc_attr( $value ); ?>" id="co_way_<?php echo esc_attr( $value ); ?>"><span class="ecsd2-radio" aria-hidden="true"></span><span class="ecpr-tile-body"><b><?php echo esc_html( $way['label'] ); ?></b><span><?php echo esc_html( $way['note'] ); ?></span></span></button>
						<?php endforeach; ?>
					</div>
					<span class="ecsd2-help" id="co_pay_hint"><?php esc_html_e( 'Shoppers can still choose another way to pay. This one starts picked, with its form open, so most shoppers just fill it in.', 'wp-easycart' ); ?></span>
					<?php foreach ( $ways as $value => $way ) : ?>
						<?php
						if ( $way['on'] ) {
							continue;
						}
						?>
						<p class="ecsd2-warn ecco-pay-warn" data-ecsu-when="<?php echo esc_attr( $key . '=' . $value ); ?>"<?php echo $value === $first ? '' : ' hidden'; ?>>
							<?php
							if ( '' !== $back ) {
								/* translators: 1: a way to pay that is switched off, e.g. Bank transfer; 2: the way the step opens on instead, e.g. Card */
								echo esc_html( sprintf( __( '%1$s isn’t offered, so shoppers start on %2$s. Turn it on in Payments, or pick a way shoppers can use.', 'wp-easycart' ), $way['label'], $ways[ $back ]['label'] ) );
							} else {
								esc_html_e( 'No way to pay is set up yet. Set one up in Payments.', 'wp-easycart' );
							}
							?>
						</p>
					<?php endforeach; ?>
				</div>
				<div class="ecpr-group">
					<span class="ecsd2-label" id="co_pay_pv_title"><?php esc_html_e( 'What shoppers see', 'wp-easycart' ); ?></span>
					<?php if ( ! $offered ) : ?>
						<p class="ecco-way-text"><?php esc_html_e( 'Shoppers can’t pay yet: no way to pay is set up in Payments.', 'wp-easycart' ); ?></p>
					<?php else : ?>
						<div class="ecco-ways ecco-pv" aria-hidden="true">
							<?php foreach ( $offered as $value ) : ?>
								<?php
								$way = $ways[ $value ];
								/* The values that open this way: its own, and for the way the store falls back to, every way not offered and any other value. */
								$opened_by = array( $value );
								if ( $value === $back ) {
									$opened_by = array_merge( $opened_by, array_diff( array_keys( $ways ), $offered ) );
									if ( ! isset( $ways[ $first ] ) ) {
										$opened_by[] = $first;
									}
								}
								?>
								<div class="ecco-pv-way<?php echo $value === $opens ? ' is-open' : ''; ?>" data-co-way="<?php echo esc_attr( $value ); ?>">
									<?php foreach ( $opened_by as $by ) : ?>
										<i class="ecco-pv-open" data-ecsu-when="<?php echo esc_attr( $key . '=' . $by ); ?>"<?php echo $by === $first ? '' : ' hidden'; ?>></i>
									<?php endforeach; ?>
									<div class="ecco-way"><span class="ecco-radio"></span><span class="ecco-way-name"><?php echo esc_html( $way['label'] ); ?></span><span class="ecco-pv-first"><?php esc_html_e( 'Picked first', 'wp-easycart' ); ?></span><span class="ecco-way-note"><?php echo esc_html( $way['note'] ); ?></span></div>
									<div class="ecco-way-panel">
										<?php if ( 'credit_card' === $value ) : ?>
											<span class="ecac-field"><i><?php esc_html_e( 'Card number', 'wp-easycart' ); ?></i><span class="ecco-v is-hint">1234 1234 1234 1234</span></span>
											<span class="ecac-two"><span class="ecac-field"><i><?php esc_html_e( 'Expiry', 'wp-easycart' ); ?></i><span class="ecco-v is-hint">MM / YY</span></span><span class="ecac-field"><i><?php esc_html_e( 'Security code', 'wp-easycart' ); ?></i><span class="ecco-v is-hint">CVC</span></span></span>
											<?php if ( $own ) : ?>
												<span class="ecac-field" data-ecsu-part="ec_option_show_card_holder_name"<?php echo $this->on( 'ec_option_show_card_holder_name' ) ? '' : ' hidden'; ?>><i><?php esc_html_e( 'Name on card', 'wp-easycart' ); ?></i><span class="ecco-v"></span></span>
											<?php else : ?>
												<?php /* translators: %s: a payment processor, e.g. Stripe */ ?>
												<span class="ecco-way-text"><?php echo esc_html( sprintf( __( '%s draws this form on the store.', 'wp-easycart' ), $way['note'] ) ); ?></span>
											<?php endif; ?>
										<?php elseif ( 'third_party' === $value ) : ?>
											<?php /* translators: %s: a payment site, e.g. PayPal */ ?>
											<span class="ecco-way-text"><?php echo esc_html( sprintf( __( 'Place order takes the shopper to %s to finish paying.', 'wp-easycart' ), $way['label'] ) ); ?></span>
										<?php else : ?>
											<span class="ecco-way-text"><?php esc_html_e( 'Shoppers place the order now and pay by bank transfer with the details you give.', 'wp-easycart' ); ?></span>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
				<?php $this->switch_row( 'ec_option_show_card_holder_name', __( 'Ask for the name on the card', 'wp-easycart' ), $own ? __( 'For card forms WP EasyCart draws.', 'wp-easycart' ) : __( 'For card forms WP EasyCart draws. Stripe and Square ask for what they need.', 'wp-easycart' ) ); ?>
				<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' ) ); ?>"><?php esc_html_e( 'Who takes your payments: Payments', 'wp-easycart' ); ?></a>
			</section>
			<?php
		}

		/** 6 Subscriptions at checkout ( shown while the store sells one, or while a setting is on ): short checkout, renewal consent ( D23 ). */
		private function print_subscriptions() {
			$sells = $this->sells_subscriptions();
			if ( ! $sells && ! $this->on( 'ec_option_subscription_short_checkout' ) && ( ! class_exists( 'wp_easycart_renewal_consent' ) || '0' === (string) wp_easycart_renewal_consent::setting() ) ) {
				return;
			}
			$status = '';
			if ( function_exists( 'wp_easycart_settings_subscription_short_warning' ) && $this->on( 'ec_option_subscription_short_checkout' ) ) {
				$status = (string) wp_easycart_settings_subscription_short_warning( true );
			}
			$renew = class_exists( 'wp_easycart_renewal_consent' ) ? (string) wp_easycart_renewal_consent::setting() : '0';
			$text  = class_exists( 'wp_easycart_renewal_consent' ) ? str_replace( '[price]', $this->money( 29 ) . '/mo', wp_easycart_renewal_consent::phrase( 'subscription_renewal_consent', 'I agree that my plan renews automatically at [price] until I cancel. I can cancel any time in my account.' ) ) : '';
			?>
			<section class="ecsd2-card" id="co_subs" aria-labelledby="co_subs_title">
				<?php $this->card_head( 'co_subs', 'refresh', __( 'Subscriptions at checkout', 'wp-easycart' ), $sells ? __( 'Shown because you sell a subscription.', 'wp-easycart' ) : __( 'For when you sell a subscription.', 'wp-easycart' ) ); ?>
				<?php $this->switch_row( 'ec_option_subscription_short_checkout', __( 'Short subscription checkout', 'wp-easycart' ), '' !== $status ? $status : __( 'A subscription that ships nothing asks only for the name, country and postcode, with the payment on the same screen.', 'wp-easycart' ) ); ?>
				<?php if ( class_exists( 'wp_easycart_renewal_consent' ) ) : ?>
					<div class="ecpr-group" data-co-key="ec_option_subscription_renewal_consent">
						<span class="ecsd2-label" id="co_renew_q"><?php esc_html_e( 'A separate yes to renewals', 'wp-easycart' ); ?></span>
						<?php
						$this->seg(
							'ec_option_subscription_renewal_consent',
							array(
								'0'    => __( 'Off', 'wp-easycart' ),
								'auto' => __( 'For a US store', 'wp-easycart' ),
								'1'    => __( 'On', 'wp-easycart' ),
							),
							$renew,
							'co_renew_q'
						);
						?>
						<?php
						/* 6.0.8 ( #805 ): one example, shown while the box is asked for ( On, or For a US store on a US store ); it printed twice for For a US store. */
						$renew_us = ( 'US' === $this->country() );
						$renew_on = ( '1' === $renew || ( 'auto' === $renew && $renew_us ) );
						?>
						<span class="ecac-tick ecco-consent"<?php echo $renew_on ? '' : ' hidden'; ?> <?php echo $renew_us ? 'data-ecsu-when-not="ec_option_subscription_renewal_consent=0"' : 'data-ecsu-when="ec_option_subscription_renewal_consent=1"'; ?> aria-hidden="true"><span class="ecac-box"></span><?php echo esc_html( $text ); ?></span>
						<p class="ecpr-note"><?php echo esc_html( 'US' === $this->country() ? __( 'Under the terms box, kept with the order. California’s auto-renewal law asks for it.', 'wp-easycart' ) : __( 'Under the terms box, kept with the order.', 'wp-easycart' ) ); ?></p>
					</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/** 7 After the order: the next order number, order statuses as chips ( D4 ), gift card balances and discount codes. */
		private function print_after() {
			global $wpdb;
			$statuses = (array) $wpdb->get_results( 'SELECT status_id, order_status, color_code, is_approved FROM ec_orderstatus WHERE is_archieved = 0 ORDER BY status_id ASC' );
			$max      = defined( 'wp_easycart_admin_order_statuses::BUILTIN_STATUS_MAX' ) ? wp_easycart_admin_order_statuses::BUILTIN_STATUS_MAX : 19;
			$builtin  = array();
			$custom   = array();
			foreach ( $statuses as $status ) {
				if ( (int) $status->status_id <= $max ) {
					$builtin[] = $status;
				} else {
					$custom[] = $status;
				}
			}
			$shown = array();
			foreach ( array( 5, 6, 3, 10, 16 ) as $id ) {
				foreach ( $builtin as $status ) {
					if ( (int) $status->status_id === $id ) {
						$shown[] = $status;
					}
				}
			}
			$next = function_exists( 'wp_easycart_settings_checkout_next_order_id' ) ? (int) wp_easycart_settings_checkout_next_order_id() : 0;
			$chip = function ( $status, $paid_word = false ) {
				$color = sanitize_hex_color( (string) $status->color_code );
				$name  = function_exists( 'wp_easycart_order_status_label' ) ? wp_easycart_order_status_label( $status ) : (string) $status->order_status;
				return '<li><span class="ecco-dot" style="background:' . esc_attr( $color ? $color : '#98a2b3' ) . '" aria-hidden="true"></span>' . esc_html( $name ) . ( $paid_word && $status->is_approved ? ' · ' . esc_html__( 'paid', 'wp-easycart' ) : '' ) . '</li>';
			};
			?>
			<section class="ecsd2-card" id="co_after" aria-labelledby="co_after_title">
				<?php $this->card_head( 'co_after', 'hash', __( 'After the order', 'wp-easycart' ), __( 'Order numbers, the statuses an order moves through, and what a cancelled order gives back.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group" data-co-key="ec_option_current_order_id">
							<label class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Next order number', 'wp-easycart' ); ?></span><input type="number" class="ecsd2-input ecco-short" id="co_next_order" min="<?php echo esc_attr( (string) max( 1, $next ) ); ?>" step="1" data-ecsu-set="ec_option_current_order_id" value="<?php echo esc_attr( (string) $next ); ?>" />
								<span class="ecsd2-help"><?php echo esc_html( $next > 1 ? sprintf( /* translators: %d: an order number */ __( 'Your last order was #%d. It can only be raised, never lowered.', 'wp-easycart' ), $next - 1 ) : __( 'It can only be raised, never lowered.', 'wp-easycart' ) ); ?></span></label>
						</div>
						<div class="ecpr-group">
							<?php
							$this->switch_row( 'ec_option_cancel_return_giftcard', __( 'A cancelled order gives its gift card balance back', 'wp-easycart' ), __( 'The amount paid by gift card goes back on the card.', 'wp-easycart' ) );
							$this->switch_row( 'ec_option_show_discount_codes', __( 'Show discount codes on receipts and documents', 'wp-easycart' ), __( 'Off keeps a private code off the customer’s receipt.', 'wp-easycart' ) );
							?>
						</div>
					</div>
					<div class="ecac-col ecac-show">
						<span class="ecco-row"><span class="ecac-show-title"><?php esc_html_e( 'Order statuses', 'wp-easycart' ); ?></span><button type="button" class="ecv2-btn ecv2-btn-sm" id="co_status_open" data-ecsu-open="co_status_drawer"><?php esc_html_e( 'Edit statuses', 'wp-easycart' ); ?></button></span>
						<ul class="ecac-tags ecco-statuses">
							<?php
							foreach ( $shown as $status ) {
								echo $chip( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $chip.
							}
							?>
							<?php if ( count( $builtin ) > count( $shown ) ) : ?>
								<?php /* translators: %s: number of statuses */ ?>
								<li class="is-more"><?php echo esc_html( sprintf( __( 'and %s more built in', 'wp-easycart' ), number_format_i18n( count( $builtin ) - count( $shown ) ) ) ); ?></li>
							<?php endif; ?>
						</ul>
						<span class="ecsd2-label"><?php esc_html_e( 'Your statuses', 'wp-easycart' ); ?></span>
						<?php if ( $custom ) : ?>
							<ul class="ecac-tags ecco-statuses">
								<?php
								foreach ( $custom as $status ) {
									echo $chip( $status, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $chip.
								}
								?>
							</ul>
						<?php else : ?>
							<p class="ecpr-note"><?php esc_html_e( 'None of your own yet, such as “Out for delivery”.', 'wp-easycart' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			</section>
			<?php
		}

		/** The order statuses list, in a drawer ( D4: the settings page's own editor and script ). */
		private function print_status_drawer() {
			$page = self::declaration();
			if ( ! $page || empty( $page['sections']['orders']['render'] ) || ! is_callable( $page['sections']['orders']['render'] ) ) {
				return;
			}
			?>
			<dialog class="ecsu-dialog ecco-drawer" id="co_status_drawer" aria-labelledby="co_status_drawer_title">
				<div class="ecsu-dialog-head"><h2 id="co_status_drawer_title"><?php esc_html_e( 'Order statuses', 'wp-easycart' ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<div class="ecsu-dialog-body"><?php call_user_func( $page['sections']['orders']['render'], $page, $page['sections']['orders'] ); ?></div>
			</dialog>
			<?php
		}

		/** Checkout protection: one line with its state and a link ( D6 ). */
		private function print_protection() {
			$area = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'protection' ) : null;
			if ( ! $area ) {
				return;
			}
			$summary = wp_easycart_admin_setup::summary_of( $area );
			$tones   = array(
				'ready'     => 'on',
				'attention' => 'warn',
				'todo'      => 'warn',
				'off'       => 'bad',
			);
			$svg     = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( 'shield' ) : '';
			?>
			<section class="ecsd2-card ecco-protect" id="co_protect" aria-labelledby="co_protect_title">
				<span class="ecsd2-ic" aria-hidden="true"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
				<span class="ecac-list-text"><b id="co_protect_title"><?php esc_html_e( 'Checkout protection', 'wp-easycart' ); ?></b><span><?php echo esc_html( $summary['sentence'] ); ?></span></span>
				<?php echo self::pill( isset( $tones[ $summary['status'] ] ) ? $tones[ $summary['status'] ] : 'off', wp_easycart_admin_setup::status_label( $summary['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?>
				<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( $area->url() ); ?>"><?php esc_html_e( 'Open', 'wp-easycart' ); ?></a>
			</section>
			<?php
		}

		/* ---- Fine-tune, All settings, assets ---- */

		public function fine_tune() {
			$page  = self::declaration();
			$skip  = array_merge( self::DRAWN, self::ELSEWHERE );
			$keys  = array();
			$group = array();
			foreach ( self::GROUPS as $id => $section ) {
				$group[ $id ] = array();
			}
			if ( $page ) {
				foreach ( (array) $page['sections'] as $sec_slug => $section ) {
					$in = array_search( $sec_slug, self::GROUPS, true );
					foreach ( (array) $section['fields'] as $key => $field ) {
						if ( false !== $in ) {
							$group[ $in ][] = $key;
						} elseif ( ! in_array( $key, $skip, true ) && 'html' !== $field['type'] ) {
							$keys[] = $key;
						}
					}
				}
			}
			$words  = array(
				'withdrawal' => array( __( 'Withdrawal button ( EU )', 'wp-easycart' ), __( 'A “withdraw from contract here” button on EU orders, a form and a receipt, as the law asks from June 2026.', 'wp-easycart' ), 'withdrawal' ),
				'pickup'     => array( __( 'Pickup and restaurant orders', 'wp-easycart' ), __( 'Pickup times for restaurant and pre-order products, preparation time, pickup locations and a kitchen display.', 'wp-easycart' ), '' ),
				'texts'      => array( __( 'Text messages about orders', 'wp-easycart' ), __( 'Shoppers get a text as their order moves: confirmed, shipped, ready for pickup.', 'wp-easycart' ), '' ),
			);
			$groups = array();
			foreach ( self::GROUPS as $id => $section ) {
				if ( empty( $group[ $id ] ) ) {
					continue;
				}
				$locked  = $page && isset( $page['sections'][ $section ] ) && wp_easycart_admin_settings_registry::is_locked( $page['sections'][ $section ] );
				$applies = $this->group_applies( $id );
				$on      = 'withdrawal' === $id ? $this->on( 'ec_option_withdrawal_enabled' ) : ( 'pickup' === $id ? ( $this->on( 'ec_option_restaurant_allow_scheduling' ) || $this->on( 'ec_option_pickup_enable_locations' ) ) : $this->on( 'ec_option_enable_cloud_messages' ) );
				if ( $locked ) {
					$state = $this->plan_words( 'pro' );
					$tone  = 'plan';
				} elseif ( $on ) {
					$state = __( 'On', 'wp-easycart' );
					$tone  = 'ok';
				} elseif ( $applies ) {
					$state = 'withdrawal' === $id ? __( 'Asked for where you sell', 'wp-easycart' ) : __( 'You sell these', 'wp-easycart' );
					$tone  = 'warn';
				} else {
					$state = 'pickup' === $id ? __( 'You sell none', 'wp-easycart' ) : __( 'Off', 'wp-easycart' );
					$tone  = 'off';
				}
				$groups[] = array(
					'id'      => $id,
					'title'   => $words[ $id ][0],
					'text'    => $words[ $id ][1],
					'state'   => $state,
					'tone'    => $tone,
					'open'    => $applies && ! $locked,
					/* 6.0.7: the text messages section is drawn whole, with WP EasyCart PRO's message editor ( its 'render' ). */
					'keys'     => 'texts' === $id ? array() : $group[ $id ],
					'sections' => 'texts' === $id ? array( $section ) : array(),
					'actions'  => $words[ $id ][2],
				);
			}
			return array(
				'page'         => self::PAGE,
				'keys'         => $keys,
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'For some stores', 'wp-easycart' ),
				'groups_text'  => __( 'Each is open while your store needs it: on, asked for where you sell, or you sell what it’s for.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Checkout fields', 'wp-easycart' ),
					'url'   => $this->settings_url( 'checkout-fields' ),
					'desc'  => __( 'Questions of your own at checkout, such as a delivery date.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Accounts', 'wp-easycart' ),
					'url'   => $this->settings_url( 'account' ),
					'desc'  => __( 'Guest checkout, the create account form and sign-in protection.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Checkout protection', 'wp-easycart' ),
					'url'   => $this->settings_url( 'checkout-protection' ),
					'desc'  => __( 'Stops card testing and bots.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Stock alerts', 'wp-easycart' ),
					'url'   => $this->settings_url( 'products' ) . '#pr_stock',
					'desc'  => __( 'Low stock and sold out emails, on Products › Stock.', 'wp-easycart' ),
				),
			);
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			/* Store details', Products' and Accounts' cards, chips, switches and previews are this page's too. */
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_checkout_v2_css', $base . 'css/setup-checkout-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_checkout_v2_js', $base . 'js/setup-checkout-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_checkout_v2_js',
				'ecsu_chk_vars',
				array(
					'i18n' => array(
						'saved'         => __( 'Saved.', 'wp-easycart' ),
						'drafted'       => __( 'Drafted. Read it, change what you need, then publish it.', 'wp-easycart' ),
						'publish_title' => __( 'Publish this page?', 'wp-easycart' ),
						'publish_text'  => __( 'Anyone can read it once it’s published. Make sure it says what your store does.', 'wp-easycart' ),
						'publish_ok'    => __( 'Publish', 'wp-easycart' ),
						'done'          => __( 'Done. Undo is under Recent changes.', 'wp-easycart' ),
					),
				)
			);
			/* The order status editor in its drawer, and the withdrawal box's page actions: their sections' own assets. */
			$page = self::declaration();
			if ( $page ) {
				foreach ( array( 'orders', 'withdrawal', 'text-notifications' ) as $section ) {
					if ( isset( $page['sections'][ $section ]['enqueue'] ) && is_callable( $page['sections'][ $section ]['enqueue'] ) ) {
						call_user_func( $page['sections'][ $section ]['enqueue'], $page, $page['sections'][ $section ] );
					}
				}
			}
		}

		/* ---- Writes ---- */

		/**
		 * The options this page writes, and the settings page that declares each ( '' = not declared: written as an option ).
		 *
		 * @return array key => page.
		 */
		public static function keys() {
			$out = array_fill_keys( self::DRAWN, self::PAGE );
			return array_merge(
				$out,
				array(
					'ec_option_use_state_dropdown' => self::PAGE,
					'ec_option_returns_page'       => 'search-ai',
					'ec_option_stripe_address_autocomplete' => '',
				)
			);
		}

		/**
		 * A declared field, with its key.
		 *
		 * @param string $key Option.
		 * @return array|false
		 */
		private function field( $key ) {
			$keys = self::keys();
			$page = isset( $keys[ $key ] ) ? $keys[ $key ] : self::PAGE;
			if ( '' === $page || ! class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				return false;
			}
			$field = wp_easycart_admin_settings_registry::field( $page, $key );
			return $field ? array_merge( $field, array( 'key' => $key ) ) : false;
		}

		/**
		 * Write one setting through its declaration ( sanitized, validated, noted for Recent changes ). A field the store's plan locks is
		 * refused.
		 *
		 * @param string $key   Option ( keys() ).
		 * @param mixed  $value Value.
		 * @return true|WP_Error
		 */
		public static function set( $key, $value ) {
			$keys = self::keys();
			if ( ! array_key_exists( $key, $keys ) ) {
				return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
			}
			$page = $keys[ $key ];
			if ( '' === $page ) {
				$before = get_option( $key, '' );
				update_option( $key, $value );
				$words = array(
					'ec_option_stripe_address_autocomplete' => __( 'Suggest addresses as shoppers type', 'wp-easycart' ),
				);
				wp_easycart_settings_history::note(
					array(
						'page'     => 'payment',
						'key'      => $key,
						'label'    => isset( $words[ $key ] ) ? $words[ $key ] : $key,
						'old'      => $before,
						'new'      => $value,
						'old_text' => $before ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
						'new_text' => $value ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
					)
				);
				return true;
			}
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( $page );
			}
			$done = self::save_field( $page, $key, $value );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( class_exists( 'wp_easycart_checkout_policies' ) ) {
				wp_easycart_checkout_policies::forget();
			}
			return true;
		}

		/**
		 * Link a page as a policy: its address for terms and privacy, its id for returns.
		 *
		 * @param string $type    terms | privacy | returns.
		 * @param int    $post_id Page.
		 * @return true|WP_Error
		 */
		public static function link_page( $type, $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post || 'page' !== $post->post_type ) {
				return new WP_Error( 'wp_easycart_setup_page', __( 'That page wasn’t found.', 'wp-easycart' ) );
			}
			if ( 'returns' === $type ) {
				/* Through the engine, not the declaration's list of choices: a page drafted here is not published yet ( the list holds published pages ). */
				$done = self::write_setting( 'search-ai', 'ec_option_returns_page', (string) $post->ID );
				if ( true === $done && class_exists( 'wp_easycart_checkout_policies' ) ) {
					wp_easycart_checkout_policies::forget();
				}
				return $done;
			}
			$key = 'privacy' === $type ? 'ec_option_privacy_link' : 'ec_option_terms_link';
			return self::set( $key, (string) get_permalink( $post ) );
		}

		/** Register the AJAX handler and the fixes. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_checkout', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_checkout_fix', array( __CLASS__, 'fix' ) );
		}

		/** AJAX ecv2_setup_checkout. */
		public static function ajax() {
			ecv2_setup_guard();
			self::declaration();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$message = __( 'Saved.', 'wp-easycart' );
			$extra   = array();
			$done    = true;
			switch ( $do ) {
				case 'set':
				case 'switch':
					if ( in_array( $key, array( 'ec_option_terms_link', 'ec_option_privacy_link', 'ec_option_returns_page', 'ec_option_minimum_order_total' ), true ) ) {
						$done = new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
						break;
					}
					if ( 'lists' === $key ) {
						/* Countries and states as lists: one answer, both settings. */
						$on   = '1' === $value ? '1' : '0';
						$done = self::set( 'ec_option_use_country_dropdown', $on );
						if ( true === $done ) {
							$done = self::set( 'ec_option_use_state_dropdown', $on );
						}
						break;
					}
					$done = self::set( $key, $value );
					break;
				case 'ask':
					if ( ! in_array( $key, array( 'phone', 'company' ), true ) || ! in_array( $value, array( 'off', 'optional', 'required' ), true ) ) {
						$done = new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
						break;
					}
					$pair = self::ask_keys( $key );
					$done = self::set( $pair[0], 'off' === $value ? '0' : '1' );
					if ( true === $done ) {
						$done = self::set( $pair[1], 'required' === $value ? '1' : '0' );
					}
					break;
				case 'minimum':
					$amount = self::parse_money( $value );
					if ( null === $amount ) {
						$done = new WP_Error( 'wp_easycart_setup_amount', __( 'Enter an amount, such as 25.00.', 'wp-easycart' ) );
						break;
					}
					if ( 'on' === $key && $amount <= 0 ) {
						$done = new WP_Error( 'wp_easycart_setup_amount', __( 'Enter the smallest amount a cart can check out with.', 'wp-easycart' ) );
						break;
					}
					$done = self::set( 'ec_option_minimum_order_total', $amount > 0 ? (string) round( $amount, max( 0, (int) self::money_format()['decimals'] ) ) : '0' );
					if ( true === $done ) {
						/* translators: %s: an amount of money */
						$message = $amount > 0 ? sprintf( __( 'Carts under %s can’t check out now.', 'wp-easycart' ), ( new self() )->money( $amount ) ) : __( 'Any amount can check out now.', 'wp-easycart' );
					}
					break;
				case 'draft':
					if ( ! class_exists( 'wp_easycart_admin_policy_drafts' ) || ! current_user_can( 'edit_pages' ) ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'This page cannot be created here.', 'wp-easycart' ) );
						break;
					}
					$made = wp_easycart_admin_policy_drafts::create( $key );
					if ( is_wp_error( $made ) ) {
						$done = $made;
						break;
					}
					$done          = self::link_page( $key, $made['id'] );
					$message       = __( 'Drafted. Read it, change what you need, then publish it.', 'wp-easycart' );
					$extra['edit'] = $made['edit'];
					break;
				case 'link':
					$done = in_array( $key, array( 'terms', 'privacy', 'returns' ), true ) ? self::link_page( $key, (int) $value ) : new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					break;
				case 'link_url':
					$raw  = isset( $_POST['value'] ) ? esc_url_raw( wp_unslash( $_POST['value'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce above.
					$done = in_array( $key, array( 'terms', 'privacy' ), true ) ? self::link_address( $key, $raw ) : new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					break;
				case 'publish':
					$pages = class_exists( 'wp_easycart_checkout_policies' ) ? wp_easycart_checkout_policies::pages( true ) : array();
					$page  = isset( $pages[ $key ] ) ? $pages[ $key ] : null;
					if ( ! $page || $page['post_id'] <= 0 || ! current_user_can( 'publish_pages' ) || ! current_user_can( 'edit_post', $page['post_id'] ) ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'That page can’t be published from here.', 'wp-easycart' ) );
						break;
					}
					wp_publish_post( $page['post_id'] );
					if ( 'wp_privacy' === $page['source'] ) {
						$done = self::set( 'ec_option_privacy_link', (string) get_permalink( $page['post_id'] ) );
					}
					$message = __( 'Published.', 'wp-easycart' );
					break;
				default:
					$done = new WP_Error( 'wp_easycart_setup_do', __( 'Unknown request.', 'wp-easycart' ) );
			}
			wp_easycart_settings_history::commit( 'setup-checkout' );
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			wp_send_json_success( array_merge( array( 'message' => $message ), $extra ) );
		}

		/** A Worth a look fix ( admin-post with a nonce ): does it, then back to this page. */
		public static function fix() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own roles register this capability.
				wp_die( esc_html__( 'Permission denied.', 'wp-easycart' ) );
			}
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is named for the fix and checked on the next line.
			check_admin_referer( 'wp-easycart-setup-checkout-fix-' . $fix );
			self::declaration();
			$done = new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			if ( 'first_way' === $fix ) {
				$ways = ( new self() )->pay_ways();
				foreach ( $ways as $value => $way ) {
					if ( $way['on'] ) {
						$done = self::set( 'ec_option_default_payment_type', $value );
						break;
					}
				}
			}
			wp_easycart_settings_history::commit( 'setup-checkout' );
			wp_safe_redirect( add_query_arg( 'co_done', is_wp_error( $done ) ? 'failed' : $fix, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}
	}

	wp_easycart_admin_setup_checkout::init();

endif;
