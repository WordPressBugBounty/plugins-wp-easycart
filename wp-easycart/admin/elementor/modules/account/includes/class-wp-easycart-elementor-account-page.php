<?php
/**
 * EasyCart's account page, as the Elementor account widgets draw it ( 6.0.2 ).
 *
 * Extends ec_accountpage, so every view is drawn by the store's own display methods and templates ( and a theme's copies
 * in wp-easycart-data ): pay links, document links and download rules, checkout-field answers, order payments,
 * subscriptions and every account hook come along. The constructor keeps ec_accountpage's ownership rules: the order from
 * ?order_id belongs to the signed-in customer ( or matches its guest key ), the subscription from ?subscription_id to the
 * signed-in customer.
 *
 * Adds the views the classic account page has no page for ( downloads, payment methods ), the customer's latest order for
 * the Order Details widget, and the editor's sample data.
 *
 * @package  Wp_Easycart_Elementor
 * @since    6.0.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_EasyCart_Elementor_Account_Page' ) && class_exists( 'ec_accountpage' ) ) :

	/**
	 * The account page the widgets draw with.
	 */
	class WP_EasyCart_Elementor_Account_Page extends ec_accountpage {

		/**
		 * Editor samples in use ( null on the storefront ).
		 *
		 * @var WP_EasyCart_Elementor_Account_Samples|null
		 */
		public $wpec_samples = null;

		/**
		 * Everything is sample data ( the editing admin is not signed in to the store ).
		 *
		 * @var bool
		 */
		public $wpec_sample_customer = false;

		/**
		 * 6.0.6: the drawing widget shows the account's modern look ( Look: Modern, every widget's default ): the dashboard, the
		 * orders as cards, an order's page with its Print receipt button, the subscriptions. False: the markup the widgets drew
		 * before 6.0.6 ( Look: Classic ). The forms ( addresses, account details, sign in, sign up, passwords ) draw the older
		 * markup in both looks: they are styled by the widgets' own field and button settings ( account.css ), which the store's
		 * modern form rules would override ( they size the buttons with !important ).
		 *
		 * @var bool
		 */
		public $wpec_modern = true;

		/**
		 * 6.0.6: the store's own account menu beside the page, with its breadcrumbs ( the Account Dashboard widget's "Show the
		 * store's account menu beside it" ).
		 *
		 * @var bool
		 */
		public $wpec_store_menu = false;

		/**
		 * 6.0.6: an order's or a subscription's page leads back to its list ( the Order Details widget's Show "Back to orders" ).
		 *
		 * @var bool
		 */
		public $wpec_back_link = true;

		/**
		 * 6.0.6: the details page being drawn ( order | subscription ), for its back link's words.
		 *
		 * @var string
		 */
		private $wpec_detail = '';

		/**
		 * The account's modern look ( 6.0.6 ): what the drawing widget chose ( wpec_modern ), through the store's own filter.
		 *
		 * @return bool
		 */
		public function account_modern() {
			/** This filter is documented in inc/classes/account/ec_accountpage.php */
			return (bool) apply_filters( 'wp_easycart_account_modern_layout', (bool) $this->wpec_modern, $this );
		}

		/**
		 * The editor's sample customer previews what a signed-in customer sees ( an order's page leads back to the orders, not the
		 * guest's order title ).
		 *
		 * @return bool
		 */
		public function account_signed_in() {
			return $this->wpec_sample_customer || parent::account_signed_in();
		}

		/**
		 * The widgets draw their own account menu ( My Account, Account Navigation ): the store's prints only where a widget asks
		 * for it ( wpec_store_menu ). Its links still join the widgets' menu, which fires the same actions ( menu_links() ).
		 *
		 * @param string $current The page shown.
		 */
		public function display_account_navigation( $current = '' ) {
			if ( $this->wpec_store_menu ) {
				parent::display_account_navigation( $current );
			}
		}

		/**
		 * In the widgets the menu says where the customer is, so a list has no breadcrumbs; an order's or a subscription's page gets
		 * one link back to its list where the store's page has breadcrumbs. The store's breadcrumbs only beside the store's menu.
		 *
		 * @param array $trail Each array( text, address ) from the account down ( account_crumb_trail() ).
		 */
		public function display_account_crumbs( $trail ) {
			if ( $this->wpec_store_menu ) {
				parent::display_account_crumbs( $trail );
				return;
			}
			$trail = array_values( array_filter( (array) $trail, 'is_array' ) );
			$up    = count( $trail ) - 2;
			if ( $up < 0 || ! $this->wpec_back_link || empty( $trail[ $up ][1] ) ) {
				return;
			}
			if ( 'subscription' === $this->wpec_detail && class_exists( 'ec_subscription' ) && method_exists( 'ec_subscription', 'get_text' ) ) {
				$text = html_entity_decode( wp_strip_all_tags( ec_subscription::get_text( 'subscription_details_back', 'Back to subscriptions' ) ), ENT_QUOTES, 'UTF-8' );
			} else {
				$text = WP_EasyCart_Elementor_Account::text( 'back_to_orders', 'Back to orders' );
			}
			WP_EasyCart_Elementor_Account_Views::back_link( (string) $trail[ $up ][1], $text );
		}

		/**
		 * The billing form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_billing_information_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_billing_information_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The shipping form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_shipping_information_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_shipping_information_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The name and email form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_personal_information_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_personal_information_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The password form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_password_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_password_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The sign-in form keeps the older markup in both looks ( see wpec_modern ).
		 *
		 * @param int|false $page_id        Page a failed sign-in returns to.
		 * @param array     $shortcode_atts Shortcode attributes.
		 */
		public function display_account_login_page( $page_id = false, $shortcode_atts = array() ) {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_account_login_page( $page_id, $shortcode_atts );
			$this->wpec_modern = $saved;
		}

		/**
		 * The sign-up form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_register_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_register_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The lost password form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_forgot_password_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_forgot_password_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * The new password form keeps the older markup in both looks ( see wpec_modern ).
		 */
		public function display_reset_password_page() {
			$saved             = $this->wpec_modern;
			$this->wpec_modern = false;
			parent::display_reset_password_page();
			$this->wpec_modern = $saved;
		}

		/**
		 * Puts the editor's sample data in: everything ( $full ), or only what the signed-in admin's account lacks.
		 *
		 * @param WP_EasyCart_Elementor_Account_Samples $samples Samples.
		 * @param bool                                  $full    Sample customer.
		 */
		public function wpec_use_samples( $samples, $full ) {
			if ( ! class_exists( 'WP_EasyCart_Elementor_Account_Sample_DB' ) ) {
				return;
			}
			$this->wpec_samples         = $samples;
			$this->wpec_sample_customer = (bool) $full;
			$this->mysqli               = new WP_EasyCart_Elementor_Account_Sample_DB( $samples );
			$user                       = $full ? $samples->user( isset( $GLOBALS['ec_user'] ) ? $GLOBALS['ec_user'] : null ) : $GLOBALS['ec_user'];
			if ( $full || ! is_object( $this->orders ) || empty( $this->orders->num_orders ) ) {
				$this->orders            = $samples->order_list();
				$this->orders_view_cache = null; /* 6.0.6: the orders page's view is worked out from the list it shows */
			}
			if ( $full || ! is_object( $this->subscriptions ) || empty( $this->subscriptions->subscription_list ) ) {
				$this->subscriptions = $samples->subscription_list( $user );
			}
			if ( $full || empty( $this->downloads ) ) {
				$this->downloads = $samples->download_rows();
			}
			if ( $full ) {
				$this->order        = null;
				$this->subscription = null;
			}
		}

		/**
		 * No Stripe setup intent for the sample customer.
		 *
		 * @return string
		 */
		public function get_stripe_intent_client_secret() {
			if ( $this->wpec_sample_customer ) {
				return '';
			}
			return parent::get_stripe_intent_client_secret();
		}

		/**
		 * The order the Order Details view shows: the one the link asked for ( ownership checked by ec_accountpage ), else
		 * with $latest the customer's newest order, else in the editor a sample order.
		 *
		 * @param bool $latest Fall back to the newest order.
		 * @return ec_orderdisplay|null
		 */
		public function wpec_details_order( $latest ) {
			if ( $this->order && ! $this->wpec_sample_customer ) {
				return $this->order;
			}
			$user_id = isset( $GLOBALS['ec_cart_data']->cart_data->user_id ) ? (int) $GLOBALS['ec_cart_data']->cart_data->user_id : 0;
			/* 6.0.6: only the newest order is built ( ec_orderlist::recent() ). */
			$newest = ( $latest && $user_id > 0 && ! $this->wpec_sample_customer && is_object( $this->orders ) ) ? ( method_exists( $this->orders, 'recent' ) ? current( $this->orders->recent( 1 ) ) : ( empty( $this->orders->orders ) ? false : $this->orders->orders[0] ) ) : false;
			if ( $newest ) {
				if ( isset( $newest->order_id ) && ( ! $this->wpec_samples || ! $this->wpec_samples->is_sample_order( $newest->order_id ) ) ) {
					$row = $this->mysqli->get_order_row( (int) $newest->order_id, $user_id );
					if ( $row ) {
						return new ec_orderdisplay( $row, true );
					}
				}
			}
			if ( $this->wpec_samples && ( $latest || $this->wpec_sample_customer ) ) {
				return $this->wpec_samples->order_details();
			}
			return null;
		}

		/**
		 * Draws an order's details page, or the "no order found" message.
		 *
		 * @param ec_orderdisplay|null $order Order ( from wpec_details_order() ).
		 */
		public function wpec_display_order_details( $order ) {
			if ( $order ) {
				$saved             = $this->order;
				$this->order       = $order;
				$this->wpec_detail = 'order';
				$this->display_order_details_page();
				$this->wpec_detail = '';
				$this->order       = $saved;
				return;
			}
			echo '<section class="ec_account_page" id="ec_account_order_details">';
			echo '<div class="ec_account_no_order_found">' . esc_html( wp_easycart_language()->get_text( 'account_order_details', 'no_order_found' ) ) . '</div>';
			echo '<div class="ec_account_return_to_dashboard_button"><a href="' . esc_url( wpeasycart_links()->get_account_page( 'orders' ) ) . '">' . esc_html( wp_easycart_language()->get_text( 'account_order_details', 'return_to_dashboard' ) ) . '</a></div>';
			echo '</section>';
		}

		/**
		 * The subscription the details view shows ( ownership checked by ec_accountpage ), or in the editor a sample one.
		 *
		 * @return ec_subscription|false|null
		 */
		public function wpec_details_subscription() {
			if ( $this->subscription && ! $this->wpec_sample_customer ) {
				return $this->subscription;
			}
			if ( $this->wpec_samples && ( $this->wpec_sample_customer || ! $this->subscription ) && WP_EasyCart_Elementor_Account::is_editor() ) {
				return $this->wpec_samples->subscription( true );
			}
			return $this->subscription;
		}

		/**
		 * Draws a subscription's details page.
		 *
		 * @param ec_subscription|false|null $subscription Subscription.
		 */
		public function wpec_display_subscription_details( $subscription ) {
			$saved              = $this->subscription;
			$this->subscription = $subscription;
			$this->wpec_detail  = 'subscription';
			$this->display_subscription_details_page();
			$this->wpec_detail  = '';
			$this->subscription = $saved;
		}

		/**
		 * The signed-in customer's downloads: lines with a download on approved orders, minus lines whose chosen options
		 * turn the download off ( as the order details page does ).
		 *
		 * @return array Each array( 'item' => ec_orderdetail, 'extra' => additional file keys, 'order_id' => int ).
		 */
		public function wpec_downloads() {
			if ( $this->wpec_sample_customer && $this->wpec_samples ) {
				return $this->wpec_samples->download_items();
			}
			$user_id = isset( $GLOBALS['ec_cart_data']->cart_data->user_id ) ? (int) $GLOBALS['ec_cart_data']->cart_data->user_id : 0;
			if ( $user_id <= 0 ) {
				return array();
			}
			global $wpdb;
			$order_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ec_orderdetail.order_id FROM ec_orderdetail, ec_order, ec_orderstatus WHERE ec_order.order_id = ec_orderdetail.order_id AND ec_orderstatus.status_id = ec_order.orderstatus_id AND ec_orderstatus.is_approved = 1 AND ec_order.user_id = %d AND ec_orderdetail.is_download = 1 ORDER BY ec_orderdetail.order_id DESC LIMIT 100', $user_id ) );
			$items     = array();
			foreach ( (array) $order_ids as $order_id ) {
				$rows = $this->mysqli->get_order_details( (int) $order_id, $user_id );
				foreach ( (array) $rows as $row ) {
					if ( empty( $row->is_download ) ) {
						continue;
					}
					$item    = new ec_orderdetail( $row );
					$allowed = true;
					$extra   = array();
					if ( $item->use_advanced_optionset ) {
						foreach ( (array) $this->mysqli->get_order_options( $item->orderdetail_id ) as $option ) {
							if ( isset( $option->optionitem_allow_download ) && ! $option->optionitem_allow_download ) {
								$allowed = false;
							}
							if ( ! empty( $option->download_addition_file ) ) {
								$extra[] = $option->download_addition_file;
							}
						}
					}
					if ( $allowed ) {
						$items[] = array(
							'item'     => $item,
							'extra'    => $extra,
							'order_id' => (int) $order_id,
						);
					}
				}
			}
			if ( empty( $items ) && $this->wpec_samples && WP_EasyCart_Elementor_Account::is_editor() ) {
				return $this->wpec_samples->download_items();
			}
			return $items;
		}

		/**
		 * The card on file and the subscriptions whose payment method the customer can change.
		 *
		 * @return array array( 'brand' => string, 'last4' => string, 'subscriptions' => ec_subscription[], 'cards' => array ( 6.0.5:
		 *               subscription id => the card it bills, wp_easycart_subscription_cards ) )
		 */
		public function wpec_payment_methods() {
			$user = isset( $GLOBALS['ec_user'] ) ? $GLOBALS['ec_user'] : null;
			$out  = array(
				'brand'         => ( $user && isset( $user->card_type ) ) ? (string) $user->card_type : '',
				'last4'         => ( $user && isset( $user->last4 ) ) ? (string) $user->last4 : '',
				'subscriptions' => array(),
				'cards'         => array(),
			);
			$list = ( is_object( $this->subscriptions ) && isset( $this->subscriptions->subscription_list ) ) ? (array) $this->subscriptions->subscription_list : array();
			foreach ( $list as $subscription ) {
				if ( is_object( $subscription ) && ! $subscription->is_canceled() && ( $this->wpec_sample_customer || $subscription->can_update_payment_method() ) ) {
					$out['subscriptions'][] = $subscription;
				}
			}
			if ( ! $this->wpec_sample_customer && class_exists( 'wp_easycart_subscription_cards' ) && ! empty( $out['subscriptions'] ) ) {
				$ids = array();
				foreach ( $out['subscriptions'] as $subscription ) {
					$ids[] = (int) $subscription->subscription_id;
				}
				$out['cards'] = wp_easycart_subscription_cards::many( $ids );
			}
			return $out;
		}
	}

endif;
