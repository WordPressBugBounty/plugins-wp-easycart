<?php
/**
 * WP EasyCart Admin — policy pages drafted from the store's own answers ( 6.0.7, D22 ).
 *
 * "Create a draft page" used to write an outline of headings and prompts. It now fills the outline in from what the store has
 * already answered: its business details, the countries it ships to, how it takes payment, the returns answers of Search & AI ›
 * Returns, whether it sells subscriptions or downloads, the EU withdrawal button, the newsletter box and the analytics it runs.
 * The page is always a draft, for the owner to read, change and publish; nothing here is published. Shopify's policy templates
 * work the same way, and payment providers look for exactly these pages ( Stripe asks for a refund and cancellation policy and
 * contact details ).
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_policy_drafts' ) ) :

	class wp_easycart_admin_policy_drafts {

		/**
		 * The policy pages a draft can be made for.
		 *
		 * @return array type => title.
		 */
		public static function types() {
			return array(
				'terms'   => __( 'Terms and Conditions', 'wp-easycart' ),
				'privacy' => __( 'Privacy Policy', 'wp-easycart' ),
				'returns' => __( 'Returns and Refunds', 'wp-easycart' ),
			);
		}

		/**
		 * What the store has answered, as the drafts use it.
		 *
		 * @return array
		 */
		public static function facts() {
			global $wpdb;
			$name    = class_exists( 'wp_easycart_business' ) && '' !== trim( (string) wp_easycart_business::name() ) ? trim( (string) wp_easycart_business::name() ) : get_bloginfo( 'name' );
			$address = class_exists( 'wp_easycart_business' ) ? trim( (string) wp_easycart_business::address() ) : '';
			$email   = (string) get_option( 'ec_option_order_from_email', '' );
			if ( ! is_email( $email ) || preg_match( '/^(no-?reply|donotreply)@/i', $email ) ) {
				$email = (string) get_option( 'admin_email' );
			}

			$countries = array();
			$all       = 0;
			if ( $wpdb ) {
				$all       = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_country' );
				$countries = $wpdb->get_col( 'SELECT name_cnt FROM ec_country WHERE ship_to_active = 1 ORDER BY sort_order, name_cnt' );
			}
			$ships = (bool) ( $wpdb ? $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_shippable = 1 AND activate_in_store = 1 LIMIT 1' ) : false );

			$pay = array();
			if ( class_exists( 'wp_easycart_admin_payment_v2' ) ) {
				foreach ( array( 'live', 'third_party' ) as $role ) {
					$key = (string) wp_easycart_admin_payment_v2::active( $role );
					$gw  = '' !== $key ? wp_easycart_admin_payment_v2::gateway( $key ) : false;
					if ( $gw && ! empty( $gw['label'] ) ) {
						$pay[] = wp_strip_all_tags( (string) $gw['label'] );
					}
				}
				if ( get_option( 'ec_option_amazonpay_enable' ) ) {
					$pay[] = 'Amazon Pay';
				}
			}
			$bank = (bool) get_option( 'ec_option_use_direct_deposit' );

			$withdrawal = class_exists( 'wp_easycart_withdrawals' ) && wp_easycart_withdrawals::enabled();
			$wd         = $withdrawal ? wp_easycart_withdrawals::settings() : array();

			$analytics = array();
			if ( '' !== trim( (string) get_option( 'ec_option_googleanalyticsid', '' ) ) || '' !== trim( (string) get_option( 'ec_option_google_ga4_tag_manager_measurement_id', '' ) ) || '' !== trim( (string) get_option( 'ec_option_google_ga4_property_id', '' ) ) ) {
				$analytics[] = 'Google Analytics';
			}
			if ( '' !== trim( (string) get_option( 'ec_option_fb_pixel', '' ) ) ) {
				$analytics[] = 'Meta Pixel';
			}

			$account = (int) get_option( 'ec_option_accountpage', 0 );
			$facts   = array(
				'name'          => $name,
				'address'       => $address,
				'email'         => $email,
				'site'          => home_url( '/' ),
				'countries'     => array_values( array_filter( array_map( 'strval', (array) $countries ) ) ),
				'all_countries' => $all > 0 && count( (array) $countries ) >= $all - 5,
				'ships'         => $ships,
				'pay'           => array_values( array_unique( $pay ) ),
				'bank'          => $bank,
				'currency'      => strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) ),
				'subscriptions' => (bool) ( $wpdb ? $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_subscription_item = 1 LIMIT 1' ) : false ),
				'downloads'     => (bool) ( $wpdb ? $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_download = 1 LIMIT 1' ) : false ),
				'withdrawal'    => $withdrawal,
				'withdraw_days' => isset( $wd['days'] ) ? max( 14, (int) $wd['days'] ) : 14,
				'withdraw_url'  => $withdrawal ? (string) wp_easycart_withdrawals::page_url() : '',
				'newsletter'    => (bool) get_option( 'ec_option_show_subscriber_feature' ),
				'phone'         => (bool) get_option( 'ec_option_collect_user_phone' ),
				'company'       => (bool) get_option( 'ec_option_enable_company_name' ),
				'vat_number'    => (bool) get_option( 'ec_option_collect_vat_registration_number' ),
				'analytics'     => $analytics,
				'account_url'   => $account > 0 ? (string) get_permalink( $account ) : '',
				'returns'       => array(
					'policy'  => (string) get_option( 'ec_option_returns_policy', '' ),
					'days'    => max( 1, (int) get_option( 'ec_option_returns_days', 30 ) ),
					'methods' => array_filter( array_map( 'trim', explode( ',', (string) get_option( 'ec_option_returns_methods', 'mail' ) ) ) ),
					'fees'    => (string) get_option( 'ec_option_returns_fees', 'free' ),
					'fee'     => (float) get_option( 'ec_option_returns_fee_amount', 0 ),
					'refund'  => array_filter( array_map( 'trim', explode( ',', (string) get_option( 'ec_option_returns_refund', 'full' ) ) ) ),
				),
			);

			/**
			 * What the policy drafts are built from.
			 *
			 * @since 6.0.7
			 * @param array $facts The store's answers.
			 */
			return (array) apply_filters( 'wp_easycart_policy_draft_facts', $facts );
		}

		/**
		 * A draft's title and content ( block editor paragraphs and headings ).
		 *
		 * @param string $type  terms | privacy | returns.
		 * @param array  $facts facts(), or null to read them.
		 * @return array|WP_Error title, content.
		 */
		public static function draft( $type, $facts = null ) {
			$types = self::types();
			if ( ! isset( $types[ $type ] ) ) {
				return new WP_Error( 'type', __( 'Unknown page type.', 'wp-easycart' ) );
			}
			$f    = null === $facts ? self::facts() : $facts;
			$html = call_user_func( array( __CLASS__, $type ), $f );

			/**
			 * A policy draft's content ( HTML ).
			 *
			 * @since 6.0.7
			 * @param string $html  The draft.
			 * @param string $type  terms | privacy | returns.
			 * @param array  $facts The store's answers.
			 */
			return array(
				'title'   => $types[ $type ],
				'content' => (string) apply_filters( 'wp_easycart_policy_draft', $html, $type, $f ),
			);
		}

		/**
		 * Make the draft page. Nothing is published.
		 *
		 * @param string $type terms | privacy | returns.
		 * @return array|WP_Error id, title, url, edit.
		 */
		public static function create( $type ) {
			$draft = self::draft( sanitize_key( $type ) );
			if ( is_wp_error( $draft ) ) {
				return $draft;
			}
			$id = wp_insert_post(
				array(
					'post_title'   => $draft['title'],
					'post_content' => $draft['content'],
					'post_status'  => 'draft',
					'post_type'    => 'page',
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			/* 6.0.7: which policy it is, so checkout links it once the store owner publishes it ( wp_easycart_site_look::page_published() ). */
			update_post_meta( (int) $id, '_wp_easycart_policy', sanitize_key( $type ) );
			return array(
				'id'    => (int) $id,
				/* translators: %s: page title */
				'title' => sprintf( __( '%s (draft)', 'wp-easycart' ), $draft['title'] ),
				'url'   => (string) get_permalink( $id ),
				'edit'  => (string) get_edit_post_link( $id, '' ),
			);
		}

		/* ---- The drafts ---- */

		/**
		 * A heading.
		 *
		 * @param string $text Words.
		 * @return string
		 */
		private static function h( $text ) {
			return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n\n";
		}

		/**
		 * A paragraph ( plain text, links allowed through $html ).
		 *
		 * @param string $text Words.
		 * @param bool   $html The words are HTML already escaped.
		 * @return string
		 */
		private static function p( $text, $html = false ) {
			return "<!-- wp:paragraph -->\n<p>" . ( $html ? $text : esc_html( $text ) ) . "</p>\n<!-- /wp:paragraph -->\n\n";
		}

		/**
		 * A list.
		 *
		 * @param string[] $items Words.
		 * @return string
		 */
		private static function ul( $items ) {
			$out = "<!-- wp:list -->\n<ul class=\"wp-block-list\">";
			foreach ( $items as $item ) {
				$out .= "<!-- wp:list-item -->\n<li>" . esc_html( $item ) . "</li>\n<!-- /wp:list-item -->";
			}
			return $out . "</ul>\n<!-- /wp:list -->\n\n";
		}

		/**
		 * Items as a sentence.
		 *
		 * @param string[] $items Words.
		 * @return string
		 */
		private static function join( $items ) {
			$items = array_values( array_filter( array_map( 'strval', (array) $items ), 'strlen' ) );
			if ( count( $items ) < 2 ) {
				return implode( '', $items );
			}
			$last = array_pop( $items );
			/* translators: 1: a list such as "Stripe, PayPal", 2: the last item */
			return sprintf( __( '%1$s and %2$s', 'wp-easycart' ), implode( _x( ', ', 'list separator', 'wp-easycart' ), $items ), $last );
		}

		/**
		 * How to reach the store, as one paragraph.
		 *
		 * @param array $f Facts.
		 * @return string
		 */
		private static function contact( $f ) {
			$out = self::p( sprintf( /* translators: 1: business name, 2: email address */ __( 'You can reach %1$s at %2$s.', 'wp-easycart' ), $f['name'], $f['email'] ) );
			if ( '' !== $f['address'] ) {
				$out .= self::p( nl2br( esc_html( $f['address'] ) ), true );
			}
			return $out;
		}

		/**
		 * Where the store ships, in words.
		 *
		 * @param array $f Facts.
		 * @return string
		 */
		private static function where( $f ) {
			if ( $f['all_countries'] || ! $f['countries'] ) {
				return __( 'the countries listed at checkout', 'wp-easycart' );
			}
			return count( $f['countries'] ) <= 8 ? self::join( $f['countries'] ) : __( 'the countries listed at checkout', 'wp-easycart' );
		}

		/**
		 * Terms and conditions.
		 *
		 * @param array $f Facts.
		 * @return string
		 */
		private static function terms( $f ) {
			/* translators: 1: business name, 2: site address */
			$out  = self::p( sprintf( __( 'These terms apply to every order placed with %1$s at %2$s. By placing an order you agree to them.', 'wp-easycart' ), $f['name'], $f['site'] ) );
			$out .= self::h( __( 'Orders and payment', 'wp-easycart' ) );
			$out .= self::p( __( 'When you place an order, we send you an email confirming it. We may decline or cancel an order, for example when an item is out of stock or a price was shown in error; if we do, we refund anything you paid.', 'wp-easycart' ) );
			$ways = $f['pay'];
			if ( $f['bank'] ) {
				$ways[] = __( 'bank transfer', 'wp-easycart' );
			}
			if ( $ways ) {
				/* translators: 1: ways to pay, e.g. "Stripe and PayPal", 2: currency code */
				$out .= self::p( sprintf( __( 'You can pay with %1$s. Prices are in %2$s, and checkout shows any tax, shipping and fees before you pay.', 'wp-easycart' ), self::join( $ways ), $f['currency'] ) );
			} else {
				/* translators: %s: currency code */
				$out .= self::p( sprintf( __( 'Prices are in %s, and checkout shows any tax, shipping and fees before you pay.', 'wp-easycart' ), $f['currency'] ) );
			}
			if ( $f['ships'] ) {
				$out .= self::h( __( 'Shipping and delivery', 'wp-easycart' ) );
				/* translators: %s: where the store ships, e.g. "United States and Canada" */
				$out .= self::p( sprintf( __( 'We ship to %s. Delivery options and their costs are shown at checkout. Delivery times are estimates; we will tell you if an order is delayed.', 'wp-easycart' ), self::where( $f ) ) );
			}
			if ( $f['downloads'] ) {
				$out .= self::h( __( 'Digital products', 'wp-easycart' ) );
				$out .= self::p( __( 'Digital products are ready to download from your account once your payment is complete. Each download link can be limited in time or in the number of downloads, as shown with the product.', 'wp-easycart' ) );
			}
			if ( $f['subscriptions'] ) {
				$out .= self::h( __( 'Subscriptions', 'wp-easycart' ) );
				$out .= self::p( __( 'A subscription renews automatically at the price and interval shown when you sign up, until you cancel. You can cancel any time from your account; cancelling stops future payments, and you keep access until the end of the period you have paid for.', 'wp-easycart' ) );
			}
			$out .= self::h( __( 'Returns and refunds', 'wp-easycart' ) );
			$out .= self::p( __( 'Our returns and refunds policy explains how to return an item and how refunds are made.', 'wp-easycart' ) );
			if ( $f['withdrawal'] ) {
				$out .= self::h( __( 'Your right to withdraw', 'wp-easycart' ) );
				/* translators: %d: days */
				$out .= self::p( sprintf( __( 'If you live in the European Union, you can withdraw from your purchase within %d days of receiving it, without giving a reason. Use the withdrawal button on your order or on our withdrawal page, and we confirm it by email.', 'wp-easycart' ), $f['withdraw_days'] ) );
			}
			$out .= self::h( __( 'Contact', 'wp-easycart' ) );
			$out .= self::contact( $f );
			return $out;
		}

		/**
		 * Privacy policy.
		 *
		 * @param array $f Facts.
		 * @return string
		 */
		private static function privacy( $f ) {
			/* translators: 1: business name, 2: site address */
			$out     = self::p( sprintf( __( 'This policy explains what %1$s collects when you shop at %2$s, why, and the choices you have.', 'wp-easycart' ), $f['name'], $f['site'] ) );
			$out    .= self::h( __( 'What we collect', 'wp-easycart' ) );
			$items   = array( __( 'Your name and email address', 'wp-easycart' ) );
			$items[] = $f['ships'] ? __( 'Your billing and shipping addresses', 'wp-easycart' ) : __( 'Your billing address', 'wp-easycart' );
			if ( $f['phone'] ) {
				$items[] = __( 'Your phone number', 'wp-easycart' );
			}
			if ( $f['company'] ) {
				$items[] = __( 'Your company name, when you give one', 'wp-easycart' );
			}
			if ( $f['vat_number'] ) {
				$items[] = __( 'Your VAT number, when you give one', 'wp-easycart' );
			}
			$items[] = __( 'What you order and what you paid', 'wp-easycart' );
			$items[] = __( 'Your account details and password, if you make an account ( the password is stored encrypted )', 'wp-easycart' );
			$out    .= self::ul( $items );
			$out    .= self::h( __( 'How we use it', 'wp-easycart' ) );
			$out    .= self::p( __( 'We use these details to take payment, deliver your order, send you emails about it, and answer your questions. We keep order records for as long as the law requires for accounting and tax.', 'wp-easycart' ) );
			$out    .= self::h( __( 'Payments', 'wp-easycart' ) );
			if ( $f['pay'] ) {
				/* translators: %s: payment providers, e.g. "Stripe and PayPal" */
				$out .= self::p( sprintf( __( 'Payments are handled by %s. Your card details go straight to them and are never stored on this site.', 'wp-easycart' ), self::join( $f['pay'] ) ) );
			} else {
				$out .= self::p( __( 'Card details are handled by our payment provider and are never stored on this site.', 'wp-easycart' ) );
			}
			if ( $f['ships'] ) {
				$out .= self::h( __( 'Delivery', 'wp-easycart' ) );
				$out .= self::p( __( 'We share your name, address and, where needed, your phone number with the carrier that delivers your order.', 'wp-easycart' ) );
			}
			if ( $f['newsletter'] ) {
				$out .= self::h( __( 'Our newsletter', 'wp-easycart' ) );
				$out .= self::p( __( 'We send our newsletter only if you tick the box to receive it. Every newsletter has a link to unsubscribe.', 'wp-easycart' ) );
			}
			$out    .= self::h( __( 'Cookies', 'wp-easycart' ) );
			$cookies = __( 'Our store uses a cookie to keep your cart and checkout while you shop.', 'wp-easycart' );
			if ( $f['analytics'] ) {
				/* translators: %s: analytics services, e.g. "Google Analytics and Meta Pixel" */
				$cookies .= ' ' . sprintf( __( 'With your consent, we also use %s to understand how our store is used and to measure our advertising.', 'wp-easycart' ), self::join( $f['analytics'] ) );
			}
			$out .= self::p( $cookies );
			$out .= self::h( __( 'Your choices', 'wp-easycart' ) );
			$out .= self::p( __( 'You can see and change your details in your account. You can ask us for a copy of the information we hold about you, or ask us to delete it, and we will answer within the time the law sets.', 'wp-easycart' ) );
			$out .= self::h( __( 'Contact', 'wp-easycart' ) );
			$out .= self::contact( $f );
			return $out;
		}

		/**
		 * Returns and refunds, from Search & AI › Returns.
		 *
		 * @param array $f Facts.
		 * @return string
		 */
		private static function returns( $f ) {
			$r   = $f['returns'];
			$out = '';
			if ( 'none' === $r['policy'] ) {
				$out .= self::p( __( 'We do not accept returns of items that arrive as ordered. If an item arrives damaged, faulty or not as described, contact us and we will put it right.', 'wp-easycart' ) );
			} else {
				if ( 'unlimited' === $r['policy'] ) {
					$out .= self::p( __( 'You can return an item at any time for a refund.', 'wp-easycart' ) );
				} else {
					/* translators: %d: days */
					$out .= self::p( sprintf( _n( 'You can return an item within %d day of delivery.', 'You can return an item within %d days of delivery.', $r['days'], 'wp-easycart' ), $r['days'] ) );
				}
				$out .= self::h( __( 'How to return an item', 'wp-easycart' ) );
				$how  = array();
				if ( in_array( 'mail', $r['methods'], true ) ) {
					/* translators: %s: email address */
					$how[] = sprintf( __( 'By mail: email us at %s with your order number, and we send you the return address.', 'wp-easycart' ), $f['email'] );
				}
				if ( in_array( 'store', $r['methods'], true ) ) {
					$how[] = __( 'In store: bring the item and your order number to our store.', 'wp-easycart' );
				}
				if ( $how ) {
					$out .= self::ul( $how );
				}
				$out .= self::p( __( 'Items should be unused and in their original packaging.', 'wp-easycart' ) );
				$out .= self::h( __( 'Return shipping', 'wp-easycart' ) );
				if ( 'customer' === $r['fees'] ) {
					$out .= self::p( __( 'You pay the cost of sending an item back, unless it arrived damaged or not as described.', 'wp-easycart' ) );
				} elseif ( 'flat' === $r['fees'] && $r['fee'] > 0 ) {
					$fee = function_exists( 'wp_easycart_admin_money_text' ) ? wp_strip_all_tags( wp_easycart_admin_money_text( $r['fee'] ) ) : number_format_i18n( $r['fee'], 2 );
					/* translators: %s: an amount of money */
					$out .= self::p( sprintf( __( 'A return costs %s, taken from your refund, unless the item arrived damaged or not as described.', 'wp-easycart' ), html_entity_decode( $fee, ENT_QUOTES, 'UTF-8' ) ) );
				} else {
					$out .= self::p( __( 'Returns are free.', 'wp-easycart' ) );
				}
				$out    .= self::h( __( 'Refunds', 'wp-easycart' ) );
				$refunds = array();
				if ( in_array( 'full', $r['refund'], true ) ) {
					$refunds[] = __( 'a full refund to the way you paid', 'wp-easycart' );
				}
				if ( in_array( 'exchange', $r['refund'], true ) ) {
					$refunds[] = __( 'an exchange', 'wp-easycart' );
				}
				if ( in_array( 'credit', $r['refund'], true ) ) {
					$refunds[] = __( 'store credit', 'wp-easycart' );
				}
				if ( ! $refunds ) {
					$refunds[] = __( 'a full refund to the way you paid', 'wp-easycart' );
				}
				/* translators: %s: what the customer gets, e.g. "a full refund to the way you paid or an exchange" */
				$out .= self::p( sprintf( __( 'Once we receive and check the item, you get %s. We email you when it is done.', 'wp-easycart' ), self::join( $refunds ) ) );
			}
			if ( $f['subscriptions'] ) {
				$out .= self::h( __( 'Subscriptions', 'wp-easycart' ) );
				$out .= self::p( __( 'You can cancel a subscription any time from your account. Cancelling stops future payments; payments already made are not refunded unless the law requires it.', 'wp-easycart' ) );
			}
			if ( $f['withdrawal'] ) {
				$out .= self::h( __( 'Your right to withdraw ( EU )', 'wp-easycart' ) );
				/* translators: %d: days */
				$out .= self::p( sprintf( __( 'If you live in the European Union, you can also withdraw from your purchase within %d days of receiving it, without giving a reason, using the withdrawal button on your order or on our withdrawal page. We refund you within 14 days of hearing from you.', 'wp-easycart' ), $f['withdraw_days'] ) );
			}
			$out .= self::h( __( 'Contact', 'wp-easycart' ) );
			$out .= self::contact( $f );
			return $out;
		}
	}

endif;
