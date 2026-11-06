<?php
/**
 * WP EasyCart Admin — Settings › Marketing ( 6.0.7, D1, D2, D3, D5, D16 of the remaining settings plan, Matt: "A common issue surrounds
 * marketing and marketing settings. Lots of hidden features under advanced"; "Go ahead as recommended":
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * Every way the store finds shoppers and brings them back, one card per job: grow your list, bring carts back, get reviews, discounts and
 * gift cards, be found, measure, channels and partners. Each card says whether it runs, what it did in the last 30 days, draws the
 * switches that need nothing set up and what shoppers see, and opens the page or list that sets it up. Cart reminders and review
 * requests keep their own screens ( D4 ); the card says who sends the cart reminders ( D5: WP EasyCart, or the email service's own
 * automation for shoppers on the list ). The settings its switches write stay declared where they are used ( D3: Accounts, Design or
 * Email marketing, Checkout, Products, Search & AI, Integrations or Analytics & ads ) and are written through those declarations
 * ( save_field(), source setup-marketing ).
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_marketing' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_marketing extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn at. */
		const PAGE = 'marketing';

		/** The switches the cards draw ( each declared on another page: page_of() finds it ). */
		const SWITCHES = array(
			'ec_option_show_subscriber_feature',
			'ec_option_enable_newsletter_popup',
			'ec_option_show_coupons',
			'ec_option_show_giftcards',
			'ec_option_show_card_savings',
			'ec_option_product_schema',
			'ec_option_order_sources',
			'ec_option_store_activity',
		);

		/** Email services that can send the cart reminders ( D5 ): id => their settings. */
		const SENDERS = array(
			'mailerlite'     => array(
				'name'      => 'MailerLite',
				'on'        => 'ec_option_enable_mailerlite',
				'keys'      => array( 'ec_option_mailerlite_api_key' ),
				'carts'     => array( 'ec_option_mailerlite_ecommerce', 'ec_option_mailerlite_carts' ),
				'reminders' => 'ec_option_mailerlite_cart_reminders',
			),
			'kit'            => array(
				'name'      => 'Kit',
				'on'        => 'ec_option_enable_convertkit',
				'keys'      => array( 'ec_option_kit_api_key' ),
				'carts'     => array( 'ec_option_kit_carts' ),
				'reminders' => 'ec_option_kit_cart_reminders',
			),
			'activecampaign' => array(
				'name'      => 'ActiveCampaign',
				'on'        => 'ec_option_enable_activecampaign',
				'keys'      => array( 'ec_option_activecampaign_api_url', 'ec_option_activecampaign_api_key' ),
				'carts'     => array( 'ec_option_activecampaign_ecommerce', 'ec_option_activecampaign_carts' ),
				'reminders' => 'ec_option_activecampaign_cart_reminders',
			),
		);

		/** The settings page that declares the email services' switches. */
		const SERVICES_PAGE = 'newsletter-services';

		/** What this request already read ( forget() after a change ). */
		private static $cache = array();

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = array();
		}

		public function slug() {
			return 'marketing';
		}

		public function title() {
			return __( 'Marketing', 'wp-easycart' );
		}

		/** Not a setup step: the Store setup overview leaves it out ( its stages list none called grow ). */
		public function stage() {
			return 'grow';
		}

		public function order() {
			return 10;
		}

		public function icon() {
			return 'megaphone';
		}

		/** No sidebar entry of its own: the declared page is the Marketing group's first. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function nav_title() {
			return __( 'Marketing', 'wp-easycart' );
		}

		public function description() {
			return __( 'Every way your store finds shoppers and brings them back: what is running, what it did in the last 30 days, and what shoppers see.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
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

		/** The page draws none of the declared page's settings ( it has none ). */
		public function draws_key( $key ) {
			return in_array( $key, self::SWITCHES, true );
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( self::reports_url() ) . '">' . esc_html__( 'Reports', 'wp-easycart' ) . '</a>';
			echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( self::offers_url() ) . '">' . esc_html__( 'Offers', 'wp-easycart' ) . '</a>';
		}

		/** Only this page's own changes in its Recent changes ( the settings it writes belong to busier pages ). */
		public function history_pages() {
			return array();
		}

		public function all_settings() {
			$out = array(
				array(
					'label' => __( 'Email marketing', 'wp-easycart' ),
					'url'   => $this->settings_url( self::SERVICES_PAGE ),
					'desc'  => __( 'Where sign-ups come from, your list, and the email service it goes to.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Search & AI', 'wp-easycart' ),
					'url'   => $this->settings_url( 'search-ai' ),
					'desc'  => __( 'What Google and AI assistants read about your products, and the Google product feed.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Analytics and ads', 'wp-easycart' ),
					'url'   => self::analytics_url(),
					'desc'  => __( 'Google Analytics, Google Ads, the Meta Pixel, cookie consent and what Reports count.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Cart reminders', 'wp-easycart' ),
					'url'   => self::reminders_url(),
					'desc'  => __( 'The emails, their timing and their discounts.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Review requests', 'wp-easycart' ),
					'url'   => self::reviews_url(),
					'desc'  => __( 'When customers are asked, and how reviews are approved.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Subscribers', 'wp-easycart' ),
					'url'   => self::subscribers_url(),
					'desc'  => __( 'Everyone on your newsletter list, with where and when they signed up.', 'wp-easycart' ),
				),
			);
			return $out;
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			/* Store details', Products' and Accounts' cards, switches and lists are this page's too. */
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_marketing_v2_js', $base . 'js/setup-marketing-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_marketing_v2_js',
				'ecmk_vars',
				array(
					'done' => self::done_message(),
					'i18n' => array(
						'saved' => __( 'Saved.', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Addresses ---- */

		/** Reports. */
		public static function reports_url() {
			return admin_url( 'admin.php?page=wp-easycart-dashboard' );
		}

		/** The Offers hub. */
		public static function offers_url() {
			return admin_url( 'admin.php?page=wp-easycart-rates&subpage=offers' );
		}

		/** Gift cards. */
		public static function giftcards_url() {
			return admin_url( 'admin.php?page=wp-easycart-rates&subpage=gift-cards' );
		}

		/** Cart links. */
		public static function cart_links_url() {
			return admin_url( 'admin.php?page=wp-easycart-rates&subpage=cart-links' );
		}

		/** The abandoned carts list. */
		public static function carts_url() {
			return admin_url( 'admin.php?page=wp-easycart-rates&subpage=abandon-cart' );
		}

		/** The cart reminders' own settings ( D4 ). */
		public static function reminders_url() {
			return admin_url( 'admin.php?page=wp-easycart-rates&subpage=abandon-cart&tab=settings' );
		}

		/** Review requests ( D4 ). */
		public static function reviews_url() {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews&tab=requests' );
		}

		/** The reviews list. */
		public static function reviews_list_url() {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews' );
		}

		/** The subscribers list. */
		public static function subscribers_url() {
			return admin_url( 'admin.php?page=wp-easycart-users&subpage=subscribers' );
		}

		/** The page holding Google, Meta, cookie consent and what Reports count ( Analytics & ads once it exists, else Integrations ). */
		public static function analytics_url( $key = '' ) {
			$slug = ( class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( 'analytics' ) ) ? 'analytics' : 'integrations';
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( $slug ) ) {
				return wp_easycart_admin_settings_registry::page_url( $slug, $key );
			}
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . $slug );
		}

		/** Extensions, on one extension's card. */
		private static function extension_url( $slug ) {
			return class_exists( 'wp_easycart_admin_extensions' ) && method_exists( 'wp_easycart_admin_extensions', 'url' ) ? wp_easycart_admin_extensions::url() . '#ecext-' . $slug : admin_url( 'admin.php?page=wp-easycart-extensions' );
		}

		/* ---- What the store is set to ---- */

		/** The declared page a setting belongs to ( the first that declares it ), or ''. */
		public static function page_of( $key ) {
			if ( isset( self::$cache['page_of'][ $key ] ) ) {
				return self::$cache['page_of'][ $key ];
			}
			$found = '';
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				foreach ( wp_easycart_admin_settings_registry::pages() as $slug => $page ) {
					foreach ( (array) ( isset( $page['sections'] ) ? $page['sections'] : array() ) as $section ) {
						if ( isset( $section['fields'][ $key ] ) ) {
							$found = (string) $slug;
							break 2;
						}
					}
				}
			}
			self::$cache['page_of'][ $key ] = $found;
			return $found;
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			$page = self::page_of( $key );
			if ( '' === $page ) {
				return null;
			}
			$field = wp_easycart_admin_settings_registry::field( $page, $key );
			return $field ? array_merge( $field, array( 'key' => $key ) ) : null;
		}

		/** A setting's value as the store reads it ( the declaration's default while never saved ). */
		private static function val( $key ) {
			$field = self::field( $key );
			return $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( $key );
		}

		/** Whether a switch is on. */
		private static function on( $key ) {
			return (bool) (int) self::val( $key );
		}

		/** Whether a typed setting holds something. */
		private static function filled( $key ) {
			return '' !== trim( (string) get_option( $key, '' ) );
		}

		/** Whether WP EasyCart PRO's features are on for this store. */
		private static function pro() {
			if ( ! isset( self::$cache['pro'] ) ) {
				self::$cache['pro'] = class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array() );
			}
			return self::$cache['pro'];
		}

		/** One cached read. */
		private static function remember( $key, $callback ) {
			if ( ! array_key_exists( $key, self::$cache ) ) {
				self::$cache[ $key ] = call_user_func( $callback );
			}
			return self::$cache[ $key ];
		}

		/** The order statuses that count as a sale ( Reports' rule ). */
		private static function sale_sql( $alias = 'o' ) {
			return 'INNER JOIN ec_orderstatus s ON s.status_id = ' . $alias . '.orderstatus_id WHERE s.is_approved = 1';
		}

		/**
		 * The newsletter list: subscribed, joined in the last 30 days, and those by where they signed up.
		 *
		 * @return array total, recent, sources ( source => count, last 30 days )
		 */
		public static function subscribers() {
			return self::remember(
				'subscribers',
				function () {
					global $wpdb;
					$ready = class_exists( 'wp_easycart_subscribers' ) && method_exists( 'wp_easycart_subscribers', 'columns_ready' ) && wp_easycart_subscribers::columns_ready();
					$out   = array(
						'total'   => (int) $wpdb->get_var( 'SELECT COUNT( subscriber_id ) FROM ec_subscriber' ),
						'recent'  => 0,
						'sources' => array(),
					);
					if ( $ready ) {
						foreach ( (array) $wpdb->get_results( 'SELECT source, COUNT( subscriber_id ) AS n FROM ec_subscriber WHERE date_added >= DATE_SUB( NOW(), INTERVAL 30 DAY ) GROUP BY source' ) as $row ) {
							$out['sources'][ (string) $row->source ] = (int) $row->n;
							$out['recent']                          += (int) $row->n;
						}
					}
					return $out;
				}
			);
		}

		/**
		 * Whether WP EasyCart sends cart reminders ( the V2 sequence, or the older daily reminder ).
		 *
		 * @return bool
		 */
		public static function reminders_on() {
			$core = class_exists( 'ec_abandoned_carts' ) ? ec_abandoned_carts::settings() : array();
			return ! empty( $core['sequence_enabled'] ) || (bool) get_option( 'ec_option_abandoned_cart_automation' );
		}

		/** How many reminder emails the sequence sends ( WP EasyCart PRO ), 0 when unknown. */
		private static function reminder_steps() {
			if ( ! class_exists( 'ec_abandoned_sequence' ) || ! method_exists( 'ec_abandoned_sequence', 'settings' ) ) {
				return 0;
			}
			$seq = ec_abandoned_sequence::settings();
			return count(
				array_filter(
					isset( $seq['steps'] ) ? (array) $seq['steps'] : array(),
					function ( $step ) {
						return ! empty( $step['enabled'] );
					}
				)
			);
		}

		/** The first reminder's words ( WP EasyCart PRO ), for the preview. */
		private static function first_reminder() {
			$step = array();
			if ( class_exists( 'ec_abandoned_sequence' ) && method_exists( 'ec_abandoned_sequence', 'settings' ) ) {
				$seq = ec_abandoned_sequence::settings();
				foreach ( isset( $seq['steps'] ) ? (array) $seq['steps'] : array() as $one ) {
					if ( ! empty( $one['enabled'] ) ) {
						$step = (array) $one;
						break;
					}
				}
			}
			return wp_parse_args(
				$step,
				array(
					'subject' => __( 'You left something behind', 'wp-easycart' ),
					'heading' => __( 'Your cart is waiting', 'wp-easycart' ),
					'button'  => __( 'Return to your cart', 'wp-easycart' ),
				)
			);
		}

		/** Abandoned carts in the last 30 days ( ec_abandoned_carts::stats() ). */
		public static function carts() {
			return self::remember(
				'carts',
				function () {
					$stats = class_exists( 'ec_abandoned_carts' ) ? (array) ec_abandoned_carts::stats( 30 ) : array();
					return array(
						'total'     => isset( $stats['total'] ) ? (int) $stats['total'] : 0,
						'recovered' => isset( $stats['recovered'] ) ? (int) $stats['recovered'] : 0,
						'revenue'   => isset( $stats['revenue'] ) ? (float) $stats['revenue'] : 0.0,
					);
				}
			);
		}

		/**
		 * The email services that can send the cart reminders: connected, with abandoned carts sent to them.
		 *
		 * @return array id => name
		 */
		public static function senders() {
			return self::remember(
				'senders',
				function () {
					$out = array();
					foreach ( self::SENDERS as $id => $svc ) {
						$ready = (bool) get_option( $svc['on'] );
						foreach ( $svc['keys'] as $key ) {
							$ready = $ready && self::filled( $key );
						}
						foreach ( $svc['carts'] as $key ) {
							$ready = $ready && (bool) get_option( $key );
						}
						/* 6.0.7: a service refusing the store's credentials never gets the carts; WP EasyCart PRO 6.0.7 then keeps
						   sending the store's own reminders ( its reminder_sender() ), so it is no choice here either. */
						if ( $ready && self::service_failing( $id, true ) ) {
							$ready = false;
						}
						if ( $ready ) {
							$out[ $id ] = $svc['name'];
						}
					}
					return $out;
				}
			);
		}

		/** Who sends the cart reminders now: easycart, or the first service whose own switch is on ( WP EasyCart PRO's order ). */
		public static function sender() {
			foreach ( self::senders() as $id => $name ) {
				if ( get_option( self::SENDERS[ $id ]['reminders'] ) ) {
					return $id;
				}
			}
			return 'easycart';
		}

		/** Whether review requests are on, and how long after an order they go. */
		private static function review_settings() {
			$s = class_exists( 'ec_reviews' ) ? (array) ec_reviews::settings() : array();
			return wp_parse_args(
				$s,
				array(
					'request_enabled' => 0,
					'request_delay'   => 7,
					'request_subject' => '',
				)
			);
		}

		/** Reviews: customers asked and reviews in over the last 30 days, approved reviews and their average. */
		public static function reviews() {
			return self::remember(
				'reviews',
				function () {
					global $wpdb;
					$ready = class_exists( 'ec_reviews' ) && method_exists( 'ec_reviews', 'columns_exist' ) && ec_reviews::columns_exist();
					$row   = $wpdb->get_row( 'SELECT COUNT( review_id ) AS total, AVG( rating ) AS average FROM ec_review WHERE approved = 1' );
					return array(
						'asked'   => $ready ? (int) $wpdb->get_var( 'SELECT COUNT( DISTINCT order_id ) FROM ec_review_request WHERE sent_at >= DATE_SUB( NOW(), INTERVAL 30 DAY )' ) : 0,
						'recent'  => (int) $wpdb->get_var( 'SELECT COUNT( review_id ) FROM ec_review WHERE date_submitted >= DATE_SUB( NOW(), INTERVAL 30 DAY )' ),
						'total'   => $row ? (int) $row->total : 0,
						'average' => ( $row && null !== $row->average ) ? round( (float) $row->average, 1 ) : 0.0,
					);
				}
			);
		}

		/** Discounts: offers running, orders that used one in 30 days and what they took off, gift cards sold, cart links live. */
		public static function discounts() {
			return self::remember(
				'discounts',
				function () {
					global $wpdb;
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- sale_sql() is a fixed string.
					$used = $wpdb->get_row( 'SELECT COUNT( o.order_id ) AS n, COALESCE( SUM( o.discount_total - COALESCE( o.giftcard_total, 0 ) ), 0 ) AS amount FROM ec_order o ' . self::sale_sql() . ' AND o.order_date >= DATE_SUB( NOW(), INTERVAL 30 DAY ) AND o.discount_total - COALESCE( o.giftcard_total, 0 ) > 0.004' );
					$sold = (int) $wpdb->get_var( 'SELECT COALESCE( SUM( d.quantity ), 0 ) FROM ec_orderdetail d INNER JOIN ec_order o ON o.order_id = d.order_id ' . self::sale_sql() . ' AND d.is_giftcard = 1 AND o.order_date >= DATE_SUB( NOW(), INTERVAL 30 DAY )' );
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
					return array(
						'offers'   => (int) $wpdb->get_var( "SELECT COUNT( offer_id ) FROM ec_offer WHERE offer_status = 'active' AND ( end_date IS NULL OR end_date > NOW() )" ),
						'orders'   => $used ? (int) $used->n : 0,
						'amount'   => $used ? (float) $used->amount : 0.0,
						'giftcard' => $sold,
						'links'    => (int) $wpdb->get_var( 'SELECT COUNT( cart_link_id ) FROM ec_cart_link WHERE is_active = 1 AND ( expires IS NULL OR expires > NOW() )' ),
					);
				}
			);
		}

		/** Where the last 30 days' orders came from ( order sources ): the top three names. */
		private static function top_sources() {
			return self::remember(
				'sources',
				function () {
					global $wpdb;
					if ( ! $wpdb->get_var( "SHOW COLUMNS FROM ec_order LIKE 'source_name'" ) ) {
						return array();
					}
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- sale_sql() is a fixed string.
					return (array) $wpdb->get_results( 'SELECT o.source_name AS name, COUNT( o.order_id ) AS n, COALESCE( SUM( o.grand_total ), 0 ) AS total FROM ec_order o ' . self::sale_sql() . " AND o.order_date >= DATE_SUB( NOW(), INTERVAL 30 DAY ) AND o.source_name <> '' GROUP BY o.source_name ORDER BY n DESC LIMIT 3" );
				}
			);
		}

		/** The product a preview shows: the store's newest active product, or null. */
		private static function sample_product() {
			return self::remember(
				'product',
				function () {
					global $wpdb;
					$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- wp_easycart_product_draft_sql() is a fixed string.
					return $wpdb->get_row( 'SELECT product_id, title, price FROM ec_product WHERE activate_in_store = 1' . $drafts . ' ORDER BY product_id DESC LIMIT 1' );
				}
			);
		}

		/** Which tags are set up: GA4 ( and its server events ), Google Ads, the Meta Pixel ( and its server events ). */
		private static function tags() {
			return array(
				'ga4'        => self::filled( 'ec_option_google_ga4_property_id' ),
				'ga4_server' => self::filled( 'ec_option_google_ga4_property_id' ) && (bool) get_option( 'ec_option_google_ga4_tag_manager_direct' ),
				'ads'        => self::filled( 'ec_option_google_adwords_tag_id' ) || self::filled( 'ec_option_google_adwords_conversion_id' ),
				'meta'       => self::filled( 'ec_option_fb_pixel' ),
				'meta_capi'  => self::filled( 'ec_option_fb_pixel' ) && (bool) get_option( 'ec_option_fb_capi' ),
			);
		}

		/** The Universal Analytics ID still saved ( Google stopped it in July 2024 ), '' for none. */
		private static function universal_id() {
			$id = trim( (string) get_option( 'ec_option_googleanalyticsid', '' ) );
			return ( '' === $id || 'UA-XXXXXXX-X' === $id ) ? '' : $id;
		}

		/** The share links on product pages that are on ( their names ). */
		private static function share_links() {
			$names = array(
				'ec_option_use_facebook_icon'  => 'Facebook',
				'ec_option_use_twitter_icon'   => 'X',
				'ec_option_use_pinterest_icon' => 'Pinterest',
				'ec_option_use_email_icon'     => __( 'Email', 'wp-easycart' ),
				'ec_option_use_linkedin_icon'  => 'LinkedIn',
			);
			$out   = array();
			foreach ( $names as $key => $name ) {
				if ( self::on( $key ) ) {
					$out[] = $name;
				}
			}
			return $out;
		}

		/** Which of the seven jobs run ( the summary ): key => bool. */
		private static function running() {
			$tags = self::tags();
			$disc = self::discounts();
			$ext  = false;
			foreach ( array( 'facebook', 'email-marketing', 'affiliatewp', 'groupon' ) as $slug ) {
				$ext = $ext || ( class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( $slug ) );
			}
			return array(
				'list'     => self::on( 'ec_option_show_subscriber_feature' ) || self::on( 'ec_option_enable_newsletter_popup' ),
				'carts'    => self::pro() && ( self::reminders_on() || 'easycart' !== self::sender() ),
				'reviews'  => self::pro() && ! empty( self::review_settings()['request_enabled'] ),
				'discount' => ( self::pro() && $disc['offers'] > 0 ) || self::on( 'ec_option_show_coupons' ) || $disc['links'] > 0,
				'found'    => self::on( 'ec_option_product_schema' ),
				'measure'  => ( self::pro() && ( $tags['ga4'] || $tags['ads'] || $tags['meta'] ) ) || self::on( 'ec_option_order_sources' ) || self::on( 'ec_option_store_activity' ),
				'channels' => $ext || ( self::pro() && (bool) get_option( 'ec_option_enable_shareasale' ) ),
			);
		}

		/* ---- AI assistants ( 6.0.7, D17: get-marketing-setup, switch-marketing-tool ) ---- */

		/**
		 * The marketing tools an assistant may switch on or off: the ones that need nothing new set up. Each is a declared setting
		 * ( saved through the settings engine ), or share_links ( the product page's share links ), review_requests and cart_reminders
		 * ( Pro, while set up ).
		 */
		const TOOLS = array(
			'newsletter_box'   => 'ec_option_show_subscriber_feature',
			'newsletter_popup' => 'ec_option_enable_newsletter_popup',
			'coupon_box'       => 'ec_option_show_coupons',
			'gift_card_box'    => 'ec_option_show_giftcards',
			'card_savings'     => 'ec_option_show_card_savings',
			'product_data'     => 'ec_option_product_schema',
			'order_sources'    => 'ec_option_order_sources',
			'store_activity'   => 'ec_option_store_activity',
			'share_links'      => '',
			'review_requests'  => '',
			'cart_reminders'   => '',
		);

		/** The share links on the product page: name => setting. */
		const SHARE = array(
			'facebook'  => 'ec_option_use_facebook_icon',
			'x'         => 'ec_option_use_twitter_icon',
			'pinterest' => 'ec_option_use_pinterest_icon',
			'email'     => 'ec_option_use_email_icon',
			'linkedin'  => 'ec_option_use_linkedin_icon',
		);

		/**
		 * Whether a tool can be switched now: '' yes, else why not ( plan | setup | sender ).
		 *
		 * @param string $tool Tool.
		 * @return string
		 */
		public static function tool_block( $tool ) {
			if ( 'review_requests' === $tool ) {
				if ( ! self::pro() ) {
					return 'plan';
				}
				return ( class_exists( 'ec_reviews' ) && method_exists( 'ec_reviews', 'save_settings' ) && ( ! method_exists( 'ec_reviews', 'columns_exist' ) || ec_reviews::columns_exist() ) ) ? '' : 'setup';
			}
			if ( 'cart_reminders' === $tool ) {
				if ( ! self::pro() ) {
					return 'plan';
				}
				if ( ! class_exists( 'ec_abandoned_carts' ) || ! method_exists( 'ec_abandoned_carts', 'save_settings' ) || 0 === self::reminder_steps() ) {
					return 'setup';
				}
				return 'easycart' === self::sender() ? '' : 'sender';
			}
			$keys = 'share_links' === $tool ? array_values( self::SHARE ) : array( self::TOOLS[ $tool ] );
			foreach ( $keys as $key ) {
				$field = self::field( $key );
				if ( ! $field ) {
					return 'setup';
				}
				if ( wp_easycart_admin_settings_registry::is_locked( $field ) || self::container_locked( self::page_of( $key ), $key ) ) {
					return 'plan';
				}
			}
			return '';
		}

		/** Whether a tool is on now ( share_links: any of them ). */
		public static function tool_on( $tool ) {
			if ( 'review_requests' === $tool ) {
				return ! empty( self::review_settings()['request_enabled'] );
			}
			if ( 'cart_reminders' === $tool ) {
				$core = class_exists( 'ec_abandoned_carts' ) ? ec_abandoned_carts::settings() : array();
				return ! empty( $core['sequence_enabled'] );
			}
			if ( 'share_links' === $tool ) {
				return (bool) self::share_links();
			}
			return self::on( self::TOOLS[ $tool ] );
		}

		/**
		 * Switch one tool on or off ( the caller commits the history batch ). Declared settings go through the settings engine, so their
		 * save side effects run and Recent changes can undo them; review requests and cart reminders are noted as the stored option.
		 *
		 * @param string $tool  A TOOLS key.
		 * @param bool   $on    On or off.
		 * @param array  $links share_links only: which ( SHARE keys ); none = all five.
		 * @return array|WP_Error changed ( labels ), was, now
		 */
		public static function switch_tool( $tool, $on, $links = array() ) {
			if ( ! array_key_exists( $tool, self::TOOLS ) ) {
				return new WP_Error( 'wp_easycart_marketing_tool', __( 'That isn’t a marketing tool an assistant can switch.', 'wp-easycart' ) );
			}
			$block = self::tool_block( $tool );
			if ( 'plan' === $block ) {
				return new WP_Error( 'wp_easycart_setup_locked', __( 'Your plan doesn’t include that yet.', 'wp-easycart' ) );
			}
			if ( 'setup' === $block ) {
				return new WP_Error( 'wp_easycart_marketing_setup', 'cart_reminders' === $tool ? __( 'Cart reminders have no email to send yet: the store owner writes them under Marketing › Abandoned Cart › Settings.', 'wp-easycart' ) : __( 'That isn’t set up on this store.', 'wp-easycart' ) );
			}
			if ( 'sender' === $block && $on ) {
				/* translators: %s: an email service, such as MailerLite */
				return new WP_Error( 'wp_easycart_marketing_sender', sprintf( __( '%s sends the cart reminders now. Who sends them is the store owner’s choice on Settings › Marketing, so shoppers never get both.', 'wp-easycart' ), self::SENDERS[ self::sender() ]['name'] ) );
			}
			$was     = self::tool_on( $tool );
			$changed = array();
			if ( 'review_requests' === $tool || 'cart_reminders' === $tool ) {
				$option = 'review_requests' === $tool ? 'ec_option_native_reviews' : ec_abandoned_carts::OPTION;
				$before = get_option( $option, null );
				if ( $was !== (bool) $on ) {
					if ( 'review_requests' === $tool ) {
						ec_reviews::save_settings( array_merge( ec_reviews::settings(), array( 'request_enabled' => $on ? 1 : 0 ) ) );
					} else {
						$core = ec_abandoned_carts::save_settings( array( 'sequence_enabled' => $on ? 1 : 0 ) );
						if ( ! empty( $core['sequence_enabled'] ) ) { /* as WP EasyCart PRO's Abandoned Cart › Settings saves it */
							if ( class_exists( 'ec_abandoned_sequence' ) && method_exists( 'ec_abandoned_sequence', 'retire_legacy_cron' ) ) {
								ec_abandoned_sequence::retire_legacy_cron();
							}
							if ( method_exists( 'ec_abandoned_carts', 'maybe_schedule' ) ) {
								ec_abandoned_carts::maybe_schedule();
							}
						}
					}
					$label = 'review_requests' === $tool ? __( 'Review requests', 'wp-easycart' ) : __( 'Cart reminders', 'wp-easycart' );
					if ( class_exists( 'wp_easycart_settings_history' ) ) {
						wp_easycart_settings_history::note(
							array(
								'page'     => '',
								'key'      => $option,
								'label'    => $label,
								'old'      => $before,
								'new'      => get_option( $option, null ),
								'old_text' => $was ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
								'new_text' => $on ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
							)
						);
					}
					$changed[] = $label;
				}
			} else {
				$keys = array( self::TOOLS[ $tool ] );
				if ( 'share_links' === $tool ) {
					$keys = array();
					foreach ( $links ? (array) $links : array_keys( self::SHARE ) as $name ) {
						if ( isset( self::SHARE[ $name ] ) ) {
							$keys[] = self::SHARE[ $name ];
						}
					}
					if ( ! $keys ) {
						return new WP_Error( 'wp_easycart_marketing_tool', __( 'Name the share links: facebook, x, pinterest, email or linkedin.', 'wp-easycart' ) );
					}
				}
				foreach ( $keys as $key ) {
					if ( self::on( $key ) === (bool) $on ) {
						continue;
					}
					$done = self::save_field( self::page_of( $key ), $key, $on ? '1' : '0' );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$field     = self::field( $key );
					$changed[] = $field ? (string) $field['label'] : $key;
				}
			}
			self::forget();
			return array(
				'changed' => $changed,
				'was'     => $was,
				'now'     => self::tool_on( $tool ),
			);
		}

		/**
		 * What an assistant reads ( get-marketing-setup ): each card's state and its last 30 days, the tags and consent, the email services
		 * and what switches it may change. Never a key, an ID or a secret.
		 *
		 * @return array
		 */
		public function facts() {
			$subs    = self::subscribers();
			$carts   = self::carts();
			$reviews = self::reviews();
			$disc    = self::discounts();
			$tags    = self::tags();
			$rev     = self::review_settings();
			$places  = class_exists( 'wp_easycart_admin_setup_newsletter' ) ? wp_easycart_admin_setup_newsletter::counts() : array( 'places' => array() );
			$check   = class_exists( 'wp_easycart_admin_setup_analytics' ) ? wp_easycart_admin_setup_analytics::last_check() : null;
			$sources = array();
			foreach ( self::top_sources() as $row ) {
				$sources[] = array(
					'name'   => (string) $row->name,
					'orders' => (int) $row->n,
					'sales'  => $this->money( (float) $row->total ),
				);
			}
			$channels = array();
			foreach ( array( 'facebook', 'email-marketing', 'affiliatewp', 'groupon' ) as $slug ) {
				$lock              = $this->extension_lock( $slug );
				$channels[ $slug ] = '' === $lock ? 'on' : ( 'activate' === $lock ? 'installed, off' : 'not installed' );
			}
			$channels['shareasale'] = ( self::pro() && (bool) get_option( 'ec_option_enable_shareasale' ) ) ? 'on' : 'off';
			$tools                  = array();
			foreach ( array_keys( self::TOOLS ) as $tool ) {
				$block          = self::tool_block( $tool );
				$tools[ $tool ] = array(
					'on'         => self::tool_on( $tool ),
					'can_switch' => '' === $block, /* sender: WP EasyCart's own reminders can only be switched off while a service sends them */
					'why_not'    => $block,
				);
			}
			$worth = array();
			foreach ( $this->worth() as $item ) {
				$worth[] = array(
					'title' => wp_strip_all_tags( (string) $item['title'] ),
					'text'  => wp_strip_all_tags( (string) $item['text'] ),
					'tone'  => (string) $item['tone'],
				);
			}
			/* 6.0.7: services switched on that refuse the store's credentials, and why ( never a key ). */
			$not_working = array();
			foreach ( self::SENDERS as $id => $svc ) {
				$status = class_exists( 'wp_easycart_admin_setup_newsletter' ) && method_exists( 'wp_easycart_admin_setup_newsletter', 'status' ) ? wp_easycart_admin_setup_newsletter::status( $id ) : null;
				if ( $status && $status['on'] && 'failing' === $status['state'] ) {
					$not_working[] = array(
						'name'   => $svc['name'],
						'reason' => wp_strip_all_tags( (string) $status['reason'] ),
					);
				}
			}
			return array(
				'plan'            => self::pro() ? 'pro' : 'free',
				'jobs_running'    => self::running(),
				'list'            => array(
					'newsletter_box'             => self::on( 'ec_option_show_subscriber_feature' ),
					'newsletter_popup'           => self::on( 'ec_option_enable_newsletter_popup' ),
					'subscribers'                => (int) $subs['total'],
					'new_last_30_days'           => (int) $subs['recent'],
					'sign_ups_by_place'          => isset( $places['places'] ) ? (array) $places['places'] : array(),
					'email_services'             => class_exists( 'wp_easycart_admin_setup_newsletter' ) ? array_values( wp_easycart_admin_setup_newsletter::connected_services() ) : array_values( self::senders() ),
					'email_services_not_working' => $not_working,
				),
				'cart_reminders'  => array(
					'on'                   => self::pro() && self::reminders_on(),
					'sent_by'              => 'easycart' === self::sender() ? 'WP EasyCart' : self::SENDERS[ self::sender() ]['name'],
					'emails_in_sequence'   => self::reminder_steps(),
					'carts_last_30_days'   => (int) $carts['total'],
					'brought_back'         => (int) $carts['recovered'],
					'brought_back_sales'   => $this->money( (float) $carts['revenue'] ),
				),
				'review_requests' => array(
					'on'                     => self::pro() && ! empty( $rev['request_enabled'] ),
					'days_after_order'       => (int) $rev['request_delay'],
					'asked_last_30_days'     => (int) $reviews['asked'],
					'reviews_last_30_days'   => (int) $reviews['recent'],
					'reviews'                => (int) $reviews['total'],
					'average_rating'         => (float) $reviews['average'],
				),
				'discounts'       => array(
					'coupon_box'                 => self::on( 'ec_option_show_coupons' ),
					'gift_card_box'              => self::on( 'ec_option_show_giftcards' ),
					'you_save_on_cards'          => self::on( 'ec_option_show_card_savings' ),
					'offers_running'             => (int) $disc['offers'],
					'orders_with_a_discount_30d' => (int) $disc['orders'],
					'discounted_30d'             => $this->money( (float) $disc['amount'] ),
					'gift_cards_sold_30d'        => (int) $disc['giftcard'],
					'cart_links_live'            => (int) $disc['links'],
				),
				'be_found'        => array(
					'product_data' => self::on( 'ec_option_product_schema' ),
					'share_links'  => self::share_links(),
				),
				'measure'         => array(
					'cookie_consent'            => class_exists( 'wp_easycart_admin_setup_analytics' ) ? wp_easycart_admin_setup_analytics::consent_setting() : '',
					'tags'                      => $tags,
					'universal_analytics_saved' => '' !== self::universal_id(),
					'tags_checked_on_store'     => $check ? array(
						'at'    => (string) $check['at'],
						'found' => isset( $check['found'] ) ? (array) $check['found'] : array(),
					) : null,
					'order_sources'             => self::on( 'ec_option_order_sources' ),
					'store_activity'            => self::on( 'ec_option_store_activity' ),
					'top_sources_30d'           => $sources,
				),
				'channels'        => $channels,
				'worth_a_look'    => $worth,
				'switches'        => $tools,
			);
		}

		/* ---- Summary, Worth a look ---- */

		public function summary() {
			if ( ! $this->has_page() ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => null,
				);
			}
			$running = self::running();
			$count   = count( array_filter( $running ) );
			$subs    = self::subscribers();
			$carts   = self::carts();
			/* translators: 1: jobs running, 2: jobs */
			$sentence = sprintf( __( '%1$s of %2$s marketing jobs are running.', 'wp-easycart' ), number_format_i18n( $count ), number_format_i18n( count( $running ) ) );
			$lines    = array();
			if ( $subs['total'] > 0 ) {
				/* translators: 1: subscribers, 2: new in the last 30 days */
				$lines[] = sprintf( _n( '%1$s subscriber, %2$s new in the last 30 days.', '%1$s subscribers, %2$s new in the last 30 days.', $subs['total'], 'wp-easycart' ), number_format_i18n( $subs['total'] ), number_format_i18n( $subs['recent'] ) );
			}
			if ( $running['carts'] && $carts['recovered'] > 0 ) {
				/* translators: 1: carts brought back, 2: their total */
				$lines[] = sprintf( _n( 'Cart reminders brought back %1$s cart ( %2$s ) in the last 30 days.', 'Cart reminders brought back %1$s carts ( %2$s ) in the last 30 days.', $carts['recovered'], 'wp-easycart' ), number_format_i18n( $carts['recovered'] ), $this->money( $carts['revenue'] ) );
			} elseif ( ! self::pro() && $carts['total'] > 0 ) {
				/* translators: %s: number of carts */
				$lines[] = sprintf( _n( '%s shopper left a cart with their email in the last 30 days.', '%s shoppers left a cart with their email in the last 30 days.', $carts['total'], 'wp-easycart' ), number_format_i18n( $carts['total'] ) );
			}
			$bad = false;
			foreach ( $this->worth() as $item ) {
				$bad = $bad || 'bad' === $item['tone'];
			}
			return array(
				'status'   => $bad ? 'attention' : ( $count > 0 ? 'ready' : 'todo' ),
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/** A link that fixes one thing at once ( admin-post with a nonce ), then back on this page. */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_marketing_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-marketing-fix-' . $fix );
		}

		public function worth() {
			if ( ! $this->has_page() ) {
				return array();
			}
			$items = array();
			$block = class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'consent_block' ) ? wp_easycart_store_activity::consent_block() : array();
			if ( $block ) {
				$items[] = array(
					'id'        => 'marketing_consent_block',
					'signature' => md5( (string) $block['message'] ),
					'tone'      => 'bad',
					'title'     => __( 'No shopper can agree to tracking', 'wp-easycart' ),
					'text'      => (string) $block['message'],
					'fix_label' => __( 'Choose your banner', 'wp-easycart' ),
					'fix_url'   => self::analytics_url( 'ec_option_marketing_consent' ),
				);
			}
			if ( '' !== self::universal_id() ) {
				$items[] = array(
					'id'        => 'marketing_universal_analytics',
					'signature' => md5( self::universal_id() ),
					'tone'      => 'info',
					'title'     => __( 'Universal Analytics is still saved', 'wp-easycart' ),
					'text'      => __( 'Google stopped Universal Analytics in July 2024, so this ID does nothing now. Google Analytics 4 replaces it.', 'wp-easycart' ),
					'fix_label' => __( 'Remove it', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'universal' ),
				);
			}
			/* 6.0.7: an email service switched on that refuses the store's credentials gets none of the list. */
			foreach ( self::pro() ? self::SENDERS : array() as $id => $svc ) {
				$status = class_exists( 'wp_easycart_admin_setup_newsletter' ) && method_exists( 'wp_easycart_admin_setup_newsletter', 'status' ) ? wp_easycart_admin_setup_newsletter::status( $id ) : null;
				if ( $status && $status['on'] && 'failing' === $status['state'] ) {
					$items[] = array(
						'id'        => 'marketing_service_failing_' . $id,
						'signature' => md5( (string) $status['reason'] ),
						'tone'      => 'bad',
						/* translators: %s: email service, such as MailerLite */
						'title'     => sprintf( __( '%s isn’t getting your sign-ups', 'wp-easycart' ), $svc['name'] ),
						'text'      => (string) $status['reason'],
						'fix_label' => __( 'Fix the connection', 'wp-easycart' ),
						'fix_url'   => add_query_arg( 'highlight', $svc['keys'][0], $this->settings_url( self::SERVICES_PAGE ) ) . '#ecst_group_svc_' . $id,
					);
				}
			}
			$subs = self::subscribers();
			if ( $subs['total'] > 0 && ! self::senders() && ! ( class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( 'email-marketing' ) ) && ! self::service_connected() ) {
				$items[] = array(
					'id'        => 'marketing_list_unsent',
					'signature' => (string) min( 1000, (int) floor( $subs['total'] / 25 ) ),
					'tone'      => 'info',
					/* translators: %s: number of subscribers */
					'title'     => sprintf( _n( '%s subscriber, kept in your store', '%s subscribers, kept in your store', $subs['total'], 'wp-easycart' ), number_format_i18n( $subs['total'] ) ),
					'text'      => self::pro() ? __( 'Send your list to MailerLite, Kit or ActiveCampaign to email them, or export it.', 'wp-easycart' ) : __( 'Export it any time, or send it to an email service with Pro.', 'wp-easycart' ),
					'fix_label' => __( 'Open Email marketing', 'wp-easycart' ),
					'fix_url'   => $this->settings_url( self::SERVICES_PAGE ),
				);
			}
			return $items;
		}

		/**
		 * Whether a built-in email service refuses the store's credentials ( Settings › Email marketing's status(); 6.0.7 ). With
		 * $pro_answer only WP EasyCart PRO 6.0.7's own answer counts: the cart reminders follow it there, while an older PRO hands
		 * them to the service whatever it answers.
		 */
		private static function service_failing( $id, $pro_answer = false ) {
			if ( $pro_answer && ! ( class_exists( 'wp_easycart_marketing_pro' ) && method_exists( 'wp_easycart_marketing_pro', 'connection' ) ) ) {
				return false;
			}
			if ( ! class_exists( 'wp_easycart_admin_setup_newsletter' ) || ! method_exists( 'wp_easycart_admin_setup_newsletter', 'status' ) ) {
				return false;
			}
			$status = wp_easycart_admin_setup_newsletter::status( $id );
			return 'failing' === $status['state'];
		}

		/** Whether any built-in email service is connected ( with or without its carts ). */
		private static function service_connected() {
			foreach ( self::SENDERS as $svc ) {
				$ready = (bool) get_option( $svc['on'] );
				foreach ( $svc['keys'] as $key ) {
					$ready = $ready && self::filled( $key );
				}
				if ( $ready ) {
					return true;
				}
			}
			return false;
		}

		/* ---- Building blocks ---- */

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** The plan chip, or '' for Free. */
		private function plan_chip( $plan ) {
			if ( '' === $plan || ( 'pro' === $plan && self::pro() ) ) {
				return '';
			}
			return '<span class="ecpr-plan">' . esc_html( $this->plan_words( $plan ) ) . '</span>';
		}

		/** A card's heading: icon, title, plan chip and one line, with its state on the right. */
		private function card_head( $id, $icon, $title, $line, $plan, $state ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head ecsd2-head-flat"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . ' ' . $this->plan_chip( $plan ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $state . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the chip and state are escaped where they are built.
		}

		/**
		 * A labelled switch that writes one setting.
		 *
		 * @param string $key   Option.
		 * @param string $label Words.
		 * @param string $tip   One line under it.
		 */
		private function switch_row( $key, $label, $tip = '' ) {
			$on = self::on( $key );
			$id = 'mk_sw_' . $key;
			echo '<div class="ecpr-sw" data-mk-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-mk-switch="' . esc_attr( $key ) . '" aria-describedby="' . esc_attr( $id . '_tip' ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( $tip ) . '</span>';
			echo '</span></div>';
		}

		/** One line of a state list: what, a note, its state chip and a link. */
		private static function state_row( $title, $note, $pill, $link_url = '', $link_words = '' ) {
			echo '<li><span class="ecac-list-text"><b>' . esc_html( $title ) . '</b>' . ( '' !== $note ? '<span>' . esc_html( $note ) . '</span>' : '' ) . '</span>' . $pill; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes.
			if ( '' !== $link_url ) {
				echo '<a class="ecsd2-link" href="' . esc_url( $link_url ) . '">' . esc_html( $link_words ) . '</a>';
			}
			echo '</li>';
		}

		/** Three figures for the last 30 days. */
		private static function figures( $figs ) {
			echo '<ul class="ecmk-figs">';
			foreach ( $figs as $fig ) {
				echo '<li><b>' . esc_html( $fig[0] ) . '</b><span>' . esc_html( $fig[1] ) . '</span></li>';
			}
			echo '</ul>';
		}

		/** A Pro job on a Free store: what the store already has, and the trial ( else the plans ). */
		private function lock_row( $text, $context, $feature = '' ) {
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $context, $feature ) : '';
			echo '<div class="ecmk-lock"><span>' . esc_html( $text ) . '</span><button type="button" class="ecv2-btn ecv2-btn-primary" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button></div>';
		}

		/** The links under a card ( the first one primary ). */
		private static function links( $links ) {
			echo '<div class="ecmk-links">';
			$first = true;
			foreach ( $links as $link ) {
				echo '<a class="ecv2-btn' . ( $first ? ' ecv2-btn-primary' : '' ) . '" href="' . esc_url( $link[1] ) . '">' . esc_html( $link[0] ) . '</a>';
				$first = false;
			}
			echo '</div>';
		}

		/** The "What shoppers see" box's opening. */
		private static function show_open( $title ) {
			echo '<div class="ecac-show ecmk-show"><span class="ecac-show-title">' . esc_html( $title ) . '</span>';
		}

		/** A storefront phrase in the store's language, or the English given. */
		private static function phrase( $section, $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( $section, $key ) : '';
			return '' !== trim( $text ) ? wp_strip_all_tags( $text ) : $fallback;
		}

		/* ---- The page ---- */

		public function render_page() {
			/* One card per job, across the page: its settings beside what shoppers see. */
			echo '<div class="ecsd2 ecpr ecac ecmk">';
			$this->print_list();
			$this->print_carts();
			$this->print_reviews();
			$this->print_discounts();
			$this->print_found();
			$this->print_measure();
			$this->print_channels();
			echo '</div>';
		}

		/** The plain view at &view=all: the marketing pages and lists. */
		public static function render_fallback() {
			$area = new self();
			echo '<ul class="ecsu-allset-list">';
			foreach ( $area->all_settings() as $link ) {
				echo '<li><a href="' . esc_url( $link['url'] ) . '"><b>' . esc_html( $link['label'] ) . '</b><span>' . esc_html( $link['desc'] ) . '</span></a></li>';
			}
			echo '</ul>';
		}

		/** Grow your list: the newsletter box and the popup, the list's numbers. */
		private function print_list() {
			$subs   = self::subscribers();
			$box    = self::on( 'ec_option_show_subscriber_feature' );
			$popup  = self::on( 'ec_option_enable_newsletter_popup' );
			$state  = ( $box || $popup ) ? self::pill( 'on', __( 'On', 'wp-easycart' ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) );
			$where  = array(
				'checkout'   => __( 'checkout', 'wp-easycart' ),
				'register'   => __( 'sign-up', 'wp-easycart' ),
				'account'    => __( 'My Account', 'wp-easycart' ),
				'newsletter' => __( 'the popup', 'wp-easycart' ),
			);
			$recent = array();
			foreach ( $where as $source => $words ) {
				if ( ! empty( $subs['sources'][ $source ] ) ) {
					/* translators: 1: number, 2: where, such as checkout */
					$recent[] = sprintf( __( '%1$s from %2$s', 'wp-easycart' ), number_format_i18n( $subs['sources'][ $source ] ), $words );
				}
			}
			?>
			<section class="ecsd2-card" id="mk_list" aria-labelledby="mk_list_title">
				<?php $this->card_head( 'mk_list', 'mail', __( 'Grow your list', 'wp-easycart' ), __( 'Shoppers sign up at checkout, when they create an account, and from the popup.', 'wp-easycart' ), '', $state ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<?php
						self::figures(
							array(
								array( number_format_i18n( $subs['total'] ), __( 'subscribed', 'wp-easycart' ) ),
								array( '+' . number_format_i18n( $subs['recent'] ), __( 'new in 30 days', 'wp-easycart' ) ),
								array( $recent ? $this->join( $recent ) : __( 'none yet', 'wp-easycart' ), __( 'where they signed up', 'wp-easycart' ) ),
							)
						);
						$this->switch_row( 'ec_option_show_subscriber_feature', __( 'Newsletter box at checkout and sign-up', 'wp-easycart' ), __( 'Also on Settings › Accounts.', 'wp-easycart' ) );
						$this->switch_row( 'ec_option_enable_newsletter_popup', __( 'Sign-up popup', 'wp-easycart' ), __( 'On every page until the shopper signs up or closes it.', 'wp-easycart' ) );
						?>
					</div>
					<?php self::show_open( __( 'What shoppers see', 'wp-easycart' ) ); ?>
						<span class="ecmk-tick" data-mk-part="ec_option_show_subscriber_feature"<?php echo $box ? '' : ' hidden'; ?>><span class="ecac-box" aria-hidden="true"></span><?php echo esc_html( self::phrase( 'account_register', 'account_register_subscribe', __( 'Would you like to subscribe to our email list?', 'wp-easycart' ) ) ); ?></span>
						<span class="ecmk-popup" data-mk-part="ec_option_enable_newsletter_popup"<?php echo $popup ? '' : ' hidden'; ?>>
							<b><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_title', __( 'Newsletter Signup', 'wp-easycart' ) ) ); ?></b>
							<span><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_subtitle', __( 'Sign up now and never miss a thing!', 'wp-easycart' ) ) ); ?></span>
							<span class="ecmk-input"><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_email_placeholder', __( 'email address', 'wp-easycart' ) ) ); ?></span>
							<span class="ecmk-btn"><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_button_text', __( 'SUBMIT', 'wp-easycart' ) ) ); ?></span>
						</span>
						<span class="ecpr-note" data-mk-when-none<?php echo ( $box || $popup ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Shoppers have no way to sign up.', 'wp-easycart' ); ?></span>
					</div>
				</div>
				<?php
				self::links(
					array(
						array( __( 'Email marketing', 'wp-easycart' ), $this->settings_url( self::SERVICES_PAGE ) ),
						array( __( 'Subscribers', 'wp-easycart' ), self::subscribers_url() ),
					)
				);
				?>
			</section>
			<?php
		}

		/** Bring carts back: the reminders' state, the last 30 days, who sends them ( D5 ). */
		private function print_carts() {
			$pro   = self::pro();
			$on    = self::reminders_on();
			$carts = self::carts();
			$steps = self::reminder_steps();
			/* translators: %s: number of reminder emails */
			$on_words = $steps > 0 ? sprintf( _n( 'On · %s email', 'On · %s emails', $steps, 'wp-easycart' ), number_format_i18n( $steps ) ) : __( 'On', 'wp-easycart' );
			$sender   = self::sender();
			if ( ! $pro ) {
				$state = self::pill( 'off', __( 'Off', 'wp-easycart' ) );
			} elseif ( 'easycart' !== $sender ) {
				/* translators: %s: email service, such as MailerLite */
				$state = self::pill( 'on', sprintf( __( 'Sent by %s', 'wp-easycart' ), self::SENDERS[ $sender ]['name'] ) );
			} else {
				$state = $on ? self::pill( 'on', $on_words ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) );
			}
			$first   = self::first_reminder();
			$product = self::sample_product();
			?>
			<section class="ecsd2-card" id="mk_carts" aria-labelledby="mk_carts_title">
				<?php $this->card_head( 'mk_carts', 'cart', __( 'Bring carts back', 'wp-easycart' ), __( 'A shopper who leaves a cart with their email gets reminders, which stop the moment they buy.', 'wp-easycart' ), 'pro', $state ); ?>
				<?php if ( ! $pro ) : ?>
					<?php
					$this->lock_row(
						$carts['total'] > 0
							/* translators: %s: number of carts */
							? sprintf( _n( '%s shopper left a cart with their email in the last 30 days. Pro sends them reminders.', '%s shoppers left a cart with their email in the last 30 days. Pro sends them reminders.', $carts['total'], 'wp-easycart' ), number_format_i18n( $carts['total'] ) )
							: __( 'Pro emails shoppers who leave a cart with their email, up to three times, with a discount if you like.', 'wp-easycart' ),
						'abandoned_cart'
					);
					?>
				<?php else : ?>
					<div class="ecac-split">
						<div class="ecac-col">
							<?php
							self::figures(
								array(
									array( number_format_i18n( $carts['total'] ), __( 'carts left', 'wp-easycart' ) ),
									array( number_format_i18n( $carts['recovered'] ), __( 'brought back', 'wp-easycart' ) ),
									array( $this->money( $carts['revenue'] ), __( 'recovered', 'wp-easycart' ) ),
								)
							);
							$this->print_sender();
							?>
						</div>
						<?php self::show_open( __( 'What shoppers get', 'wp-easycart' ) ); ?>
							<span class="ecmk-mail-subject"><?php echo esc_html( $first['subject'] ); ?></span>
							<b class="ecmk-mail-heading"><?php echo esc_html( str_replace( '{first_name}', __( 'Dana', 'wp-easycart' ), (string) $first['heading'] ) ); ?></b>
							<?php if ( $product ) : ?>
								<span class="ecmk-line"><?php echo esc_html( wp_strip_all_tags( (string) $product->title ) ); ?> · <?php echo esc_html( $this->money( (float) $product->price ) ); ?></span>
							<?php endif; ?>
							<span class="ecmk-btn"><?php echo esc_html( (string) $first['button'] ); ?></span>
						</div>
					</div>
				<?php endif; ?>
				<?php
				self::links(
					$pro ? array(
						array( __( 'Cart reminder settings', 'wp-easycart' ), self::reminders_url() ),
						array( __( 'Abandoned carts', 'wp-easycart' ), self::carts_url() ),
					) : array( array( __( 'Abandoned carts', 'wp-easycart' ), self::carts_url() ) )
				);
				?>
			</section>
			<?php
		}

		/** Who sends the cart reminders ( D5 ): WP EasyCart, or a connected email service that gets the carts. */
		private function print_sender() {
			$senders = self::senders();
			if ( ! $senders ) {
				return;
			}
			$now     = self::sender();
			$choices = array( 'easycart' => __( 'WP EasyCart', 'wp-easycart' ) ) + $senders;
			?>
			<div class="ecpr-group ecmk-sender">
				<span class="ecsd2-label" id="mk_sender_label"><?php esc_html_e( 'Who sends the reminders?', 'wp-easycart' ); ?></span>
				<div class="ecsd2-seg" role="group" aria-labelledby="mk_sender_label">
					<?php foreach ( $choices as $id => $name ) : ?>
						<button type="button" class="ecsd2-seg-btn<?php echo $id === $now ? ' is-on' : ''; ?>" aria-pressed="<?php echo $id === $now ? 'true' : 'false'; ?>" data-mk-sender="<?php echo esc_attr( $id ); ?>" id="mk_sender_<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $name ); ?></button>
					<?php endforeach; ?>
				</div>
				<span class="ecpr-note">
					<?php
					if ( 'easycart' === $now ) {
						esc_html_e( 'WP EasyCart sends every reminder, from your Account emails address. Your email service still gets each abandoned cart.', 'wp-easycart' );
					} else {
						/* translators: %1$s: email service, such as MailerLite */
						echo esc_html( sprintf( __( '%1$s’s own automation emails shoppers on your list; WP EasyCart sends the rest. Set the automation up in %1$s.', 'wp-easycart' ), $choices[ $now ] ) );
					}
					?>
				</span>
			</div>
			<?php
		}

		/** Get reviews: review requests' state, the last 30 days, the reviews. */
		private function print_reviews() {
			$pro    = self::pro();
			$set    = self::review_settings();
			$on     = ! empty( $set['request_enabled'] );
			$counts = self::reviews();
			/* translators: %s: number of days */
			$state   = ! $pro ? self::pill( 'off', __( 'Off', 'wp-easycart' ) ) : ( $on ? self::pill( 'on', sprintf( _n( 'On · %s day after delivery', 'On · %s days after delivery', (int) $set['request_delay'], 'wp-easycart' ), number_format_i18n( (int) $set['request_delay'] ) ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) ) );
			$subject = '' !== trim( (string) $set['request_subject'] ) ? (string) $set['request_subject'] : __( 'How did you like your order?', 'wp-easycart' );
			$product = self::sample_product();
			?>
			<section class="ecsd2-card" id="mk_reviews" aria-labelledby="mk_reviews_title">
				<?php $this->card_head( 'mk_reviews', 'star', __( 'Get reviews', 'wp-easycart' ), __( 'One email per order after it arrives, with stars that open the review form.', 'wp-easycart' ), 'pro', $state ); ?>
				<?php if ( ! $pro ) : ?>
					<?php
					$this->lock_row(
						$counts['total'] > 0
							/* translators: %s: number of reviews */
							? sprintf( _n( 'Your products have %s review. Pro asks each customer once their order arrives.', 'Your products have %s reviews. Pro asks each customer once their order arrives.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ) )
							: __( 'Pro asks each customer for a review once their order arrives.', 'wp-easycart' ),
						'default',
						'marketing'
					);
					?>
				<?php else : ?>
					<div class="ecac-split">
						<div class="ecac-col">
							<?php
							self::figures(
								array(
									array( number_format_i18n( $counts['asked'] ), __( 'orders asked', 'wp-easycart' ) ),
									array( number_format_i18n( $counts['recent'] ), __( 'reviews in', 'wp-easycart' ) ),
									array( $counts['total'] > 0 ? number_format_i18n( $counts['average'], 1 ) : '–', __( 'average stars', 'wp-easycart' ) ),
								)
							);
							?>
							<p class="ecpr-note"><?php esc_html_e( 'When they are asked, the reminder and how reviews are approved are set on Review requests.', 'wp-easycart' ); ?></p>
						</div>
						<?php self::show_open( __( 'What customers get', 'wp-easycart' ) ); ?>
							<span class="ecmk-mail-subject"><?php echo esc_html( $subject ); ?></span>
							<?php if ( $product ) : ?>
								<b class="ecmk-mail-heading"><?php echo esc_html( wp_strip_all_tags( (string) $product->title ) ); ?></b>
							<?php endif; ?>
							<span class="ecmk-stars" aria-hidden="true">☆ ☆ ☆ ☆ ☆</span>
							<span class="ecmk-btn"><?php esc_html_e( 'Write a review', 'wp-easycart' ); ?></span>
						</div>
					</div>
				<?php endif; ?>
				<?php
				self::links(
					$pro ? array(
						array( __( 'Review requests', 'wp-easycart' ), self::reviews_url() ),
						array( __( 'Reviews', 'wp-easycart' ), self::reviews_list_url() ),
					) : array( array( __( 'Reviews', 'wp-easycart' ), self::reviews_list_url() ) )
				);
				?>
			</section>
			<?php
		}

		/** Discounts and gift cards: offers ( Pro ), the boxes at checkout, You save on store cards, cart links. */
		private function print_discounts() {
			$pro  = self::pro();
			$disc = self::discounts();
			if ( $pro && $disc['offers'] > 0 ) {
				/* translators: %s: number of offers */
				$state = self::pill( 'on', sprintf( _n( '%s offer running', '%s offers running', $disc['offers'], 'wp-easycart' ), number_format_i18n( $disc['offers'] ) ) );
			} else {
				$state = self::on( 'ec_option_show_coupons' ) ? self::pill( 'on', __( 'Codes box on', 'wp-easycart' ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) );
			}
			$product = self::sample_product();
			$price   = $product ? (float) $product->price : 40.0;
			?>
			<section class="ecsd2-card" id="mk_discounts" aria-labelledby="mk_discounts_title">
				<?php $this->card_head( 'mk_discounts', 'tag', __( 'Discounts and gift cards', 'wp-easycart' ), __( 'Codes, automatic offers, gift cards and links that fill a cart.', 'wp-easycart' ), '', $state ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<?php
						self::figures(
							array(
								array( number_format_i18n( $disc['orders'] ), __( 'orders used a discount', 'wp-easycart' ) ),
								array( $this->money( $disc['amount'] ), __( 'taken off', 'wp-easycart' ) ),
								array( number_format_i18n( $disc['giftcard'] ), __( 'gift cards sold', 'wp-easycart' ) ),
							)
						);
						$this->switch_row( 'ec_option_show_coupons', __( 'Coupon code box', 'wp-easycart' ), __( 'Also on Settings › Checkout.', 'wp-easycart' ) );
						$this->switch_row( 'ec_option_show_giftcards', __( 'Gift card box', 'wp-easycart' ), __( 'Also on Settings › Checkout.', 'wp-easycart' ) );
						$this->switch_row( 'ec_option_show_card_savings', __( 'Show what shoppers save on store cards', 'wp-easycart' ), __( 'Also on Settings › Products.', 'wp-easycart' ) );
						?>
						<?php if ( ! $pro ) : ?>
							<?php $this->lock_row( __( 'Offers, coupon codes and gift cards come with Pro. Cart links, which fill a cart from one link, are free.', 'wp-easycart' ), 'offers' ); ?>
						<?php endif; ?>
					</div>
					<?php self::show_open( __( 'What shoppers see', 'wp-easycart' ) ); ?>
						<?php if ( $product ) : ?>
							<b class="ecmk-mail-heading"><?php echo esc_html( wp_strip_all_tags( (string) $product->title ) ); ?></b>
						<?php endif; ?>
						<span class="ecmk-line"><s><?php echo esc_html( $this->money( $price ) ); ?></s> <b><?php echo esc_html( $this->money( round( $price * 0.8, 2 ) ) ); ?></b></span>
						<?php /* translators: 1: amount saved, 2: percent */ ?>
						<span class="ecmk-save" data-mk-part="ec_option_show_card_savings"<?php echo self::on( 'ec_option_show_card_savings' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'You save %1$s ( %2$s )', 'wp-easycart' ), $this->money( round( $price * 0.2, 2 ) ), '20%' ) ); ?></span>
						<span class="ecmk-input" data-mk-part="ec_option_show_coupons"<?php echo self::on( 'ec_option_show_coupons' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Coupon code', 'wp-easycart' ); ?></span>
						<span class="ecmk-input" data-mk-part="ec_option_show_giftcards"<?php echo self::on( 'ec_option_show_giftcards' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Gift card', 'wp-easycart' ); ?></span>
					</div>
				</div>
				<?php
				$links = array();
				if ( $pro ) {
					$links[] = array( __( 'Offers', 'wp-easycart' ), self::offers_url() );
					$links[] = array( __( 'Gift cards', 'wp-easycart' ), self::giftcards_url() );
				}
				/* translators: %s: number of links */
				$links[] = array( $disc['links'] > 0 ? sprintf( _n( 'Cart links ( %s )', 'Cart links ( %s )', $disc['links'], 'wp-easycart' ), number_format_i18n( $disc['links'] ) ) : __( 'Cart links', 'wp-easycart' ), self::cart_links_url() );
				self::links( $links );
				?>
			</section>
			<?php
		}

		/** Be found: product data for search and AI, the Google feed ( Pro ), crawler access, share links. */
		private function print_found() {
			$pro     = self::pro();
			$feed    = get_option( 'wp_easycart_google_feed_state' );
			$crawl   = get_transient( 'wpec_search_ai_crawlers' );
			$blocked = array();
			if ( is_array( $crawl ) && isset( $crawl['bots'] ) ) {
				foreach ( (array) $crawl['bots'] as $bot ) {
					if ( empty( $bot['allowed'] ) && ! empty( $bot['name'] ) ) {
						$blocked[] = (string) $bot['name'];
					}
				}
			}
			$share   = self::share_links();
			$schema  = self::on( 'ec_option_product_schema' );
			$state   = $schema ? self::pill( 'on', __( 'Product data shared', 'wp-easycart' ) ) : self::pill( 'warn', __( 'Product data off', 'wp-easycart' ) );
			$product = self::sample_product();
			?>
			<section class="ecsd2-card" id="mk_found" aria-labelledby="mk_found_title">
				<?php $this->card_head( 'mk_found', 'search', __( 'Be found', 'wp-easycart' ), __( 'What Google, Bing and AI assistants read about your products, and the links shoppers share.', 'wp-easycart' ), '', $state ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<?php $this->switch_row( 'ec_option_product_schema', __( 'Share product details with search engines and AI assistants', 'wp-easycart' ), __( 'Price, stock, reviews, returns and shipping. Also on Settings › Search & AI.', 'wp-easycart' ) ); ?>
						<ul class="ecac-list">
							<?php
							if ( ! $pro ) {
								self::state_row( __( 'Google product feed', 'wp-easycart' ), __( 'Your catalog in Google Shopping, Microsoft and Pinterest.', 'wp-easycart' ), self::pill( 'plan', $this->plan_words( 'pro' ) ) );
							} elseif ( is_array( $feed ) && ! empty( $feed['built'] ) ) {
								/* translators: 1: number of products, 2: when */
								self::state_row( __( 'Google product feed', 'wp-easycart' ), sprintf( __( '%1$s items · built %2$s', 'wp-easycart' ), number_format_i18n( isset( $feed['items'] ) ? (int) $feed['items'] : 0 ), function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $feed['built'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'day_time' ) : gmdate( 'M j', (int) $feed['built'] ) ), self::pill( 'on', __( 'Built', 'wp-easycart' ) ) );
							} else {
								self::state_row( __( 'Google product feed', 'wp-easycart' ), __( 'Not built yet.', 'wp-easycart' ), self::pill( 'off', __( 'Off', 'wp-easycart' ) ), $this->settings_url( 'search-ai' ), __( 'Set it up', 'wp-easycart' ) );
							}
							if ( ! is_array( $crawl ) || ! isset( $crawl['bots'] ) ) {
								self::state_row( __( 'AI assistants can read your store', 'wp-easycart' ), __( 'Not checked yet.', 'wp-easycart' ), self::pill( 'off', __( 'Not checked', 'wp-easycart' ) ), $this->settings_url( 'search-ai' ), __( 'Check', 'wp-easycart' ) );
							} elseif ( $blocked ) {
								/* translators: %s: crawler names */
								self::state_row( __( 'AI assistants can read your store', 'wp-easycart' ), sprintf( __( 'robots.txt keeps out %s.', 'wp-easycart' ), implode( ', ', array_slice( $blocked, 0, 3 ) ) ), self::pill( 'warn', __( 'Some kept out', 'wp-easycart' ) ), $this->settings_url( 'search-ai' ), __( 'See why', 'wp-easycart' ) );
							} else {
								self::state_row( __( 'AI assistants can read your store', 'wp-easycart' ), __( 'ChatGPT, Gemini, Perplexity and Copilot are let in.', 'wp-easycart' ), self::pill( 'on', __( 'Yes', 'wp-easycart' ) ) );
							}
							self::state_row( __( 'Share links on product pages', 'wp-easycart' ), $share ? $this->join( $share ) : __( 'None', 'wp-easycart' ), $share ? self::pill( 'on', __( 'On', 'wp-easycart' ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) ), $this->settings_url( 'products', 'ec_option_use_facebook_icon' ), __( 'Change', 'wp-easycart' ) );
							?>
						</ul>
					</div>
					<?php self::show_open( __( 'In a search result', 'wp-easycart' ) ); ?>
						<span class="ecmk-result-url"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span>
						<b class="ecmk-result-title"><?php echo esc_html( ( $product ? wp_strip_all_tags( (string) $product->title ) . ' – ' : '' ) . wp_strip_all_tags( get_bloginfo( 'name' ) ) ); ?></b>
						<span class="ecmk-line" data-mk-part="ec_option_product_schema"<?php echo $schema ? '' : ' hidden'; ?>><?php echo esc_html( $product ? $this->money( (float) $product->price ) . ' · ' . __( 'In stock', 'wp-easycart' ) : __( 'Price · In stock · Reviews', 'wp-easycart' ) ); ?></span>
					</div>
				</div>
				<?php self::links( array( array( __( 'Search & AI', 'wp-easycart' ), $this->settings_url( 'search-ai' ) ) ) ); ?>
			</section>
			<?php
		}

		/** Measure: the tags ( Pro ), cookie consent, what Reports count. */
		private function print_measure() {
			$pro     = self::pro();
			$tags    = self::tags();
			$block   = class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'consent_block' ) ? wp_easycart_store_activity::consent_block() : array();
			$consent = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::status() : array( 'setting' => 'off' );
			$count   = (int) $tags['ga4'] + (int) $tags['ads'] + (int) $tags['meta'];
			/* translators: %s: number of tags */
			$state   = $pro ? ( $count > 0 ? self::pill( 'on', sprintf( __( '%s of 3 tags', 'wp-easycart' ), number_format_i18n( $count ) ) ) : self::pill( 'off', __( 'No tags', 'wp-easycart' ) ) ) : ( self::on( 'ec_option_order_sources' ) ? self::pill( 'on', __( 'Reports counting', 'wp-easycart' ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) ) );
			$sources = self::top_sources();
			?>
			<section class="ecsd2-card" id="mk_measure" aria-labelledby="mk_measure_title">
				<?php $this->card_head( 'mk_measure', 'chart', __( 'Measure', 'wp-easycart' ), __( 'What Google and Meta learn from your store, whether shoppers agreed, and what your own Reports count.', 'wp-easycart' ), '', $state ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<ul class="ecac-list">
							<?php
							$tag_rows = array(
								array( __( 'Google Analytics 4', 'wp-easycart' ), $tags['ga4'], $tags['ga4_server'] ? __( 'Also from your server', 'wp-easycart' ) : '' ),
								array( __( 'Google Ads', 'wp-easycart' ), $tags['ads'], '' ),
								array( __( 'Meta Pixel', 'wp-easycart' ), $tags['meta'], $tags['meta_capi'] ? __( 'Also from your server', 'wp-easycart' ) : '' ),
							);
							foreach ( $tag_rows as $row ) {
								self::state_row( $row[0], $row[2], ! $pro ? self::pill( 'plan', $this->plan_words( 'pro' ) ) : ( $row[1] ? self::pill( 'on', __( 'Connected', 'wp-easycart' ) ) : self::pill( 'off', __( 'Not set up', 'wp-easycart' ) ) ) );
							}
							if ( $block ) {
								self::state_row( __( 'Cookie consent', 'wp-easycart' ), __( 'No banner answers, so no tag can load.', 'wp-easycart' ), self::pill( 'bad', __( 'Nothing answers', 'wp-easycart' ) ) );
							} elseif ( 'off' === $consent['setting'] ) {
								self::state_row( __( 'Cookie consent', 'wp-easycart' ), __( 'Tags run without asking shoppers.', 'wp-easycart' ), self::pill( isset( $consent['level'] ) && 'error' === $consent['level'] ? 'bad' : 'off', __( 'Not asking', 'wp-easycart' ) ) );
							} else {
								$found = isset( $consent['found'] ) ? array_values( (array) $consent['found'] ) : array();
								/* translators: %s: cookie banner name */
								self::state_row( __( 'Cookie consent', 'wp-easycart' ), $found ? sprintf( __( 'Follows %s.', 'wp-easycart' ), $found[0] ) : __( 'Follows your cookie banner.', 'wp-easycart' ), self::pill( 'on', __( 'Asking', 'wp-easycart' ) ) );
							}
							?>
						</ul>
						<?php
						$this->switch_row( 'ec_option_order_sources', __( 'Record where orders come from', 'wp-easycart' ), __( 'Google, ChatGPT, email, ads and the sites that sent them, on each order and in Reports.', 'wp-easycart' ) );
						$this->switch_row( 'ec_option_store_activity', __( 'Count store activity for Reports', 'wp-easycart' ), __( 'Product views, carts, searches and checkout steps, as daily counts, never who.', 'wp-easycart' ) );
						?>
					</div>
					<?php self::show_open( __( 'Reports › Sources, last 30 days', 'wp-easycart' ) ); ?>
						<?php if ( $sources ) : ?>
							<?php foreach ( $sources as $row ) : ?>
								<?php /* translators: 1: number of orders, 2: their total */ ?>
								<span class="ecmk-line"><b><?php echo esc_html( (string) $row->name ); ?></b> · <?php echo esc_html( sprintf( _n( '%1$s order · %2$s', '%1$s orders · %2$s', (int) $row->n, 'wp-easycart' ), number_format_i18n( (int) $row->n ), $this->money( (float) $row->total ) ) ); ?></span>
							<?php endforeach; ?>
						<?php else : ?>
							<span class="ecpr-note"><?php esc_html_e( 'No orders with a source yet. Each new order notes where its shopper came from.', 'wp-easycart' ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php
				self::links(
					array(
						array( __( 'Analytics and ads', 'wp-easycart' ), self::analytics_url() ),
						array( __( 'Reports', 'wp-easycart' ), self::reports_url() ),
					)
				);
				?>
			</section>
			<?php
		}

		/** Channels and partners: the marketing extensions ( Premium ) and ShareASale ( Pro ). */
		private function print_channels() {
			$pro  = self::pro();
			$exts = array(
				'facebook'        => array( 'Facebook & Instagram', __( 'Your catalog in Facebook and Instagram shops, and purchases sent to Meta.', 'wp-easycart' ) ),
				'email-marketing' => array( __( 'Email Marketing ( Mailchimp, Klaviyo )', 'wp-easycart' ), __( 'Your list, orders and abandoned carts in Mailchimp or Klaviyo.', 'wp-easycart' ) ),
				'affiliatewp'     => array( 'AffiliateWP', __( 'Your own affiliate program, with commission rules by product.', 'wp-easycart' ) ),
				'groupon'         => array( __( 'Groupon & Deal Sites', 'wp-easycart' ), __( 'Import deal codes and redeem them at checkout.', 'wp-easycart' ) ),
			);
			$on   = 0;
			foreach ( array_keys( $exts ) as $slug ) {
				$on += ( '' === $this->extension_lock( $slug ) ) ? 1 : 0;
			}
			/* translators: 1: installed, 2: listed */
			$state = self::pill( $on > 0 ? 'on' : 'off', sprintf( __( '%1$s of %2$s on', 'wp-easycart' ), number_format_i18n( $on ), number_format_i18n( count( $exts ) ) ) );
			?>
			<section class="ecsd2-card" id="mk_channels" aria-labelledby="mk_channels_title">
				<?php $this->card_head( 'mk_channels', 'share', __( 'Channels and partners', 'wp-easycart' ), __( 'Sell where shoppers already are, and pay the people who send them.', 'wp-easycart' ), '', $state ); ?>
				<ul class="ecac-list ecmk-channels">
					<?php
					foreach ( $exts as $slug => $ext ) {
						$lock = $this->extension_lock( $slug );
						$pill = '' === $lock ? self::pill( 'on', __( 'On', 'wp-easycart' ) ) : ( 'activate' === $lock ? self::pill( 'warn', __( 'Installed, off', 'wp-easycart' ) ) : self::pill( 'plan', $this->plan_words( 'premium' ) ) );
						self::state_row( $ext[0], $ext[1], $pill, self::extension_url( $slug ), '' === $lock ? __( 'Its settings', 'wp-easycart' ) : __( 'See it', 'wp-easycart' ) );
					}
					$share = $pro && (bool) get_option( 'ec_option_enable_shareasale' );
					self::state_row( 'ShareASale', __( 'Report each sale to your ShareASale affiliates.', 'wp-easycart' ), ! $pro ? self::pill( 'plan', $this->plan_words( 'pro' ) ) : ( $share ? self::pill( 'on', __( 'On', 'wp-easycart' ) ) : self::pill( 'off', __( 'Off', 'wp-easycart' ) ) ), self::analytics_url( 'ec_option_enable_shareasale' ), __( 'Set it up', 'wp-easycart' ) );
					?>
				</ul>
			</section>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_marketing', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_marketing_fix', array( __CLASS__, 'fix' ) );
		}

		/**
		 * One change from a card.
		 *
		 * @param string $do      set | sender | universal.
		 * @param string $value   Its value.
		 * @param string $message What the answer says ( changed in place ).
		 * @return string|WP_Error The field's save warning, or why it was refused.
		 */
		private static function apply( $do, $value, &$message ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() ( AJAX ) or check_admin_referer() ( fix ) runs first.
			switch ( $do ) {
				case 'set':
					$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$page = in_array( $key, self::SWITCHES, true ) ? self::page_of( $key ) : '';
					if ( '' === $page ) {
						return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					}
					return self::save_field( $page, $key, '1' === $value ? '1' : '0' );
				case 'sender':
					$choices = array_keys( self::senders() );
					if ( 'easycart' !== $value && ! in_array( $value, $choices, true ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'That email service isn’t connected.', 'wp-easycart' ) );
					}
					foreach ( self::SENDERS as $id => $svc ) {
						$want = ( $id === $value ) ? '1' : '0';
						if ( (string) (int) get_option( $svc['reminders'] ) === $want ) {
							continue;
						}
						$done = self::save_field( self::SERVICES_PAGE, $svc['reminders'], $want );
						if ( is_wp_error( $done ) ) {
							return $done;
						}
					}
					/* translators: %s: who sends the reminders */
					$message = 'easycart' === $value ? __( 'WP EasyCart sends the cart reminders.', 'wp-easycart' ) : sprintf( __( '%s sends the cart reminders to shoppers on your list.', 'wp-easycart' ), self::SENDERS[ $value ]['name'] );
					return '';
				case 'universal':
					$message = __( 'The Universal Analytics ID is removed.', 'wp-easycart' );
					$page    = self::page_of( 'ec_option_googleanalyticsid' );
					if ( '' === $page ) {
						delete_option( 'ec_option_googleanalyticsid' );
						return '';
					}
					return self::save_field( $page, 'ec_option_googleanalyticsid', '' );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
		}

		/** AJAX ecv2_setup_marketing. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$message = __( 'Saved.', 'wp-easycart' );
			$done    = in_array( $do, array( 'set', 'sender' ), true ) ? self::apply( $do, $value, $message ) : new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-marketing' );
			}
			self::forget();
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			$out = array( 'message' => $message );
			if ( is_string( $done ) && '' !== $done ) {
				$out['warning'] = $done;
			}
			wp_send_json_success( $out );
		}

		/** A Worth a look fix ( admin-post with a nonce ): does it, then back to this page. */
		public static function fix() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				wp_die( esc_html__( 'Permission denied.', 'wp-easycart' ) );
			}
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is named for the fix and checked on the next line.
			check_admin_referer( 'wp-easycart-setup-marketing-fix-' . $fix );
			$message = '';
			$done    = ( 'universal' === $fix ) ? self::apply( $fix, '', $message ) : new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-marketing' );
			}
			if ( ! is_wp_error( $done ) && '' !== $message ) {
				set_transient( 'wpec_setup_marketing_done_' . get_current_user_id(), $message, 120 );
			}
			wp_safe_redirect( add_query_arg( 'mk_done', is_wp_error( $done ) ? 'failed' : $fix, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}

		/** What a fix said, once ( the page's script shows it ). */
		public static function done_message() {
			$key     = 'wpec_setup_marketing_done_' . get_current_user_id();
			$message = (string) get_transient( $key );
			if ( '' !== $message ) {
				delete_transient( $key );
			}
			return $message;
		}
	}

	wp_easycart_admin_setup_marketing::init();

endif;
