<?php
/**
 * WP EasyCart Admin — Settings › Analytics & ads as a setup page ( 6.0.7, D6–D9 of the remaining settings plan, as recommended:
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * Consent first ( D7 ): do shoppers have to agree, with the cookie banner WP EasyCart found and what it answers. Then each tag ( Google
 * Analytics 4, Google Ads, the Meta Pixel; Pro ) in three steps: on every page, also from your server ( Google Ads: count purchases ),
 * and check it's working ( D8: from what the store can see: the tag found on the store page by a check the owner runs, the last server
 * event and the answer it got, the banner's answer; nothing is asked of Google or Meta ). The older Google fields show only while saved
 * ( D9 ): the Universal Analytics ID with Remove, the older conversion tag with Move to the Google tag; purchases go to Google Ads through
 * the Google tag ( wp_easycart_google_ads_purchase() ). Then affiliates ( ShareASale, AffiliateWP ) and what the store's own Reports count
 * ( order sources, store activity; Free ). Each tag's settings stay its declared section ( WP EasyCart PRO adds the Conversions API's
 * events and Send test event to Meta's ), drawn whole as a box under the page, every row shown. The preview is what one order sends, with
 * and without the shopper's yes.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_analytics' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_analytics extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'analytics';

		/** The store page check ( D8 ): when it ran and which tags the page printed. */
		const CHECK_OPTION = 'wp_easycart_analytics_page_check';

		/** The GA4 server sender's last answer ( WP EasyCart PRO 6.0.7 keeps it ). */
		const GA4_LAST = 'wp_easycart_ga4_server_last';

		/** The tags: id => name, its section, the ID that puts it on every page, its lettermark. */
		const TAGS = array(
			'ga4'  => array(
				'name'    => 'Google Analytics 4',
				'section' => 'google-analytics',
				'id'      => 'ec_option_google_ga4_property_id',
				'mark'    => 'GA',
				'bg'      => '#b45309',
			),
			'ads'  => array(
				'name'    => 'Google Ads',
				'section' => 'google-ads',
				'id'      => 'ec_option_google_adwords_tag_id',
				'mark'    => 'Ads',
				'bg'      => '#1a73e8',
			),
			'meta' => array(
				'name'    => 'Meta Pixel',
				'section' => 'meta-pixel',
				'id'      => 'ec_option_fb_pixel',
				'mark'    => 'f',
				'bg'      => '#0866ff',
			),
		);

		/** The settings a card writes itself: key => what it takes. */
		const SET_KEYS = array(
			'ec_option_marketing_consent' => 'consent',
			'ec_option_order_sources'     => 'yes',
			'ec_option_store_activity'    => 'yes',
		);

		/** What this request already read ( forget() after a change ). */
		private static $cache = array();

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = array();
		}

		public function slug() {
			return 'analytics';
		}

		public function title() {
			return __( 'Analytics & ads', 'wp-easycart' );
		}

		/** Not a setup step ( Settings › Marketing's part ). */
		public function stage() {
			return 'grow';
		}

		public function parent() {
			return 'marketing';
		}

		public function order() {
			return 30;
		}

		public function icon() {
			return 'chart';
		}

		/** No sidebar entry of its own: the settings list has Analytics & ads. */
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
			return __( 'Analytics & ads', 'wp-easycart' );
		}

		public function description() {
			return __( 'What Google, Meta and your affiliate network learn from your store, whether shoppers agreed, and what your own Reports count.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function crumb() {
			return array(
				'label' => __( 'Marketing', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=marketing' ),
			);
		}

		/** Every row is on this page ( a card or a tag's box ) but the cookie banner notes, which follow the consent choice. */
		public function draws_key( $key ) {
			return 0 !== strpos( (string) $key, 'ecst_consent_note_' );
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-reports' ) ) . '">' . esc_html__( 'Reports', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/** Under the page, a box per tag holding its declared section, and one for what the Reports count. */
		public function fine_tune() {
			$pro    = self::pro();
			$groups = array();
			foreach ( self::TAGS as $tag => $info ) {
				$on       = self::tag_on( $tag ) || ( 'ads' === $tag && '' !== self::older_conversion_id() );
				$groups[] = array(
					'id'       => 'tag_' . $tag,
					'title'    => $info['name'],
					'text'     => self::tag_line( $tag ),
					'state'    => ! $pro ? $this->plan_words( 'pro' ) : ( $on ? __( 'On', 'wp-easycart' ) : __( 'Not set up', 'wp-easycart' ) ),
					'tone'     => ! $pro ? 'plan' : ( $on ? 'ok' : 'off' ),
					'open'     => false,
					'sections' => array( $info['section'] ),
				);
			}
			$sas      = $pro && get_option( 'ec_option_enable_shareasale' );
			$groups[] = array(
				'id'       => 'tag_shareasale',
				'title'    => 'ShareASale',
				'text'     => __( 'Reports each sale to ShareASale for its affiliates.', 'wp-easycart' ),
				'state'    => ! $pro ? $this->plan_words( 'pro' ) : ( $sas ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ),
				'tone'     => ! $pro ? 'plan' : ( $sas ? 'ok' : 'off' ),
				'open'     => false,
				'sections' => array( 'shareasale' ),
			);
			/* The box's state says which of the card's two switches are on, so a switch drawing the box again shows the rows under it. */
			$counting = array();
			if ( get_option( 'ec_option_order_sources', 1 ) ) {
				$counting[] = __( 'Sources', 'wp-easycart' );
			}
			if ( get_option( 'ec_option_store_activity', 1 ) ) {
				$counting[] = __( 'Activity', 'wp-easycart' );
			}
			$groups[] = array(
				'id'       => 'reports',
				'title'    => __( 'Order sources and store activity', 'wp-easycart' ),
				'text'     => __( 'What waits for consent, sites to ignore, how long daily counts are kept.', 'wp-easycart' ),
				'state'    => $counting ? implode( ' · ', $counting ) : __( 'Off', 'wp-easycart' ),
				'tone'     => $counting ? 'ok' : 'off',
				'open'     => false,
				'sections' => array( 'order-sources', 'store-activity' ),
				'skip'     => array( 'ec_option_order_sources', 'ec_option_store_activity' ), /* the card draws them */
			);
			return array(
				'page'         => self::PAGE,
				'keys'         => array(),
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'Every setting', 'wp-easycart' ),
				'groups_text'  => __( 'Each tag’s settings, all of them shown. A Change button above opens its box.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Marketing', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=marketing' ),
					'desc'  => __( 'Every marketing job, with its last 30 days.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Search & AI', 'wp-easycart' ),
					'url'   => $this->settings_url( 'search-ai' ),
					'desc'  => __( 'Product data for Google and AI assistants, and the Google product feed.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Reports', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-reports' ),
					'desc'  => __( 'Sales, sources and store activity, counted in your store.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_analytics_v2_js', $base . 'js/setup-analytics-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			$done = get_transient( 'wpec_analytics_done_' . get_current_user_id() );
			if ( $done ) {
				delete_transient( 'wpec_analytics_done_' . get_current_user_id() );
			}
			wp_localize_script(
				'wp_easycart_admin_setup_analytics_v2_js',
				'ecan_vars',
				array(
					'done'     => is_string( $done ) ? $done : '',
					'checking' => __( 'Opening your store page…', 'wp-easycart' ),
				)
			);
		}

		/* ---- What the store is set to ---- */

		/** Whether WP EasyCart PRO's features are on for this store. */
		private static function pro() {
			if ( ! isset( self::$cache['pro'] ) ) {
				self::$cache['pro'] = class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array() );
			}
			return self::$cache['pro'];
		}

		/** A saved option as text. */
		private static function text( $key ) {
			return trim( (string) get_option( $key, '' ) );
		}

		/** Whether a tag has its ID ( and so runs on every page, Pro ). */
		public static function tag_on( $tag ) {
			return isset( self::TAGS[ $tag ] ) && '' !== self::text( self::TAGS[ $tag ]['id'] );
		}

		/** The cookie consent choice ( off when not one WP EasyCart knows ). */
		public static function consent_setting() {
			return class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::setting() : 'off';
		}

		/** off | banner | gcm: the three ways to answer "do shoppers have to agree?". */
		public static function consent_way( $setting = null ) {
			$setting = null === $setting ? self::consent_setting() : (string) $setting;
			if ( 'off' === $setting ) {
				return 'off';
			}
			return 'google_consent_mode' === $setting ? 'gcm' : 'banner';
		}

		/** The older Universal Analytics ID, while one is saved ( the placeholder is none ). */
		public static function universal_id() {
			$id = self::text( 'ec_option_googleanalyticsid' );
			return ( '' === $id || 'UA-XXXXXXX-X' === $id ) ? '' : $id;
		}

		/** The older Google Ads conversion tag's ID as saved ( the consent filter left out: this is the store's own setting ). */
		public static function older_conversion_id() {
			$filter = array( 'wp_easycart_consent', 'legacy_conversion_id' );
			$had    = has_filter( 'option_ec_option_google_adwords_conversion_id', $filter );
			if ( false !== $had ) {
				remove_filter( 'option_ec_option_google_adwords_conversion_id', $filter, $had );
			}
			$id = self::text( 'ec_option_google_adwords_conversion_id' );
			if ( false !== $had ) {
				add_filter( 'option_ec_option_google_adwords_conversion_id', $filter, $had );
			}
			return $id;
		}

		/** One line under a tag's name. */
		private static function tag_line( $tag ) {
			$lines = array(
				'ga4'  => __( 'Views, carts, checkout steps and purchases, in your GA4 property.', 'wp-easycart' ),
				'ads'  => __( 'Counts purchases as conversions and builds remarketing audiences.', 'wp-easycart' ),
				'meta' => __( 'Views, carts, checkout and purchases for Facebook and Instagram ads.', 'wp-easycart' ),
			);
			return isset( $lines[ $tag ] ) ? $lines[ $tag ] : '';
		}

		/** What GA4's server events still need ( labels ), while they are on. */
		private static function ga4_server_missing() {
			$missing = array();
			if ( ! get_option( 'ec_option_google_ga4_tag_manager_direct' ) ) {
				return $missing;
			}
			if ( '' === self::text( 'ec_option_google_ga4_tag_manager_measurement_id' ) ) {
				$missing[] = __( 'the measurement ID', 'wp-easycart' );
			}
			if ( '' === self::text( 'ec_option_google_ga4_tag_manager_api_secret' ) ) {
				$missing[] = __( 'the API secret', 'wp-easycart' );
			}
			if ( '' === self::text( 'ec_option_google_ga4_tag_manager_server_url' ) ) {
				$missing[] = __( 'the server container URL', 'wp-easycart' );
			}
			return $missing;
		}

		/** The last check of the store page ( or null ). */
		public static function last_check() {
			$check = get_option( self::CHECK_OPTION, null );
			return is_array( $check ) && isset( $check['at'] ) ? $check : null;
		}

		/** The store page a visitor sees first. */
		private static function store_url() {
			$id  = (int) get_option( 'ec_option_storepage' );
			$url = $id ? get_permalink( $id ) : '';
			return $url ? $url : home_url( '/' );
		}

		/**
		 * D8: open the store page as a signed-out visitor and note which tags it prints ( each tag's own ID found in the page ).
		 *
		 * @return array at, url, code, error, found ( tag => bool ), ids ( tag => the ID looked for ).
		 */
		public static function check_store_page() {
			$url      = self::store_url();
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 3,
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
			$check    = array(
				'at'    => time(),
				'url'   => $url,
				'code'  => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
				'error' => is_wp_error( $response ) ? $response->get_error_message() : '',
				'found' => array(),
				'ids'   => array(),
			);
			foreach ( self::TAGS as $tag => $info ) {
				$id = self::text( $info['id'] );
				if ( '' === $id ) {
					continue;
				}
				$check['ids'][ $tag ]   = $id;
				$check['found'][ $tag ] = '' !== $body && false !== strpos( $body, $id );
			}
			update_option( self::CHECK_OPTION, $check, false );
			return $check;
		}

		/** The GA4 server sender's last answer ( WP EasyCart PRO 6.0.7 ), else its last error in the gateway log. */
		private static function ga4_last() {
			$last = get_option( self::GA4_LAST, null );
			if ( is_array( $last ) && isset( $last['at'] ) ) {
				return $last;
			}
			global $wpdb;
			$row = $wpdb->get_row( "SELECT response_time, response_text FROM ec_response WHERE processor = 'Google Tags Direct (error)' ORDER BY response_id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the latest error, read when the page draws.
			if ( ! $row ) {
				return null;
			}
			$parts = explode( ' --- ', (string) $row->response_text );
			return array(
				'at'     => strtotime( (string) $row->response_time ),
				'event'  => '',
				'code'   => isset( $parts[1] ) ? (int) $parts[1] : 0,
				'ok'     => false,
				'detail' => isset( $parts[2] ) ? substr( $parts[2], 0, 200 ) : '',
			);
		}

		/** The Conversions API's latest event ( WP EasyCart PRO ). */
		private static function meta_last() {
			if ( ! class_exists( 'wp_easycart_meta_capi' ) || ! method_exists( 'wp_easycart_meta_capi', 'recent' ) ) {
				return null;
			}
			$rows = wp_easycart_meta_capi::recent();
			return ( $rows && is_array( $rows[0] ) ) ? $rows[0] : null;
		}

		/** "3 hours ago" for a time. */
		private static function ago( $time ) {
			/* translators: %s: how long ago, such as "3 hours" */
			return sprintf( __( '%s ago', 'wp-easycart' ), human_time_diff( (int) $time, time() ) );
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
			$on = array();
			if ( self::pro() ) {
				foreach ( self::TAGS as $tag => $info ) {
					if ( self::tag_on( $tag ) ) {
						$on[] = $info['name'];
					}
				}
				if ( get_option( 'ec_option_enable_shareasale' ) && '' !== self::text( 'ec_option_shareasale_merchant_id' ) ) {
					$on[] = 'ShareASale';
				}
			}
			$way      = self::consent_way();
			$sentence = $on
				/* translators: %s: the tags that run, such as "Google Analytics 4 and Meta Pixel" */
				? sprintf( __( '%s run on your store.', 'wp-easycart' ), $this->join( $on ) )
				: __( 'No analytics or ads tag runs on your store.', 'wp-easycart' );
			$lines = array();
			if ( 'off' === $way ) {
				$lines[] = __( 'Tags run without asking shoppers first.', 'wp-easycart' );
			} elseif ( 'gcm' === $way ) {
				$lines[] = __( 'Google tags follow Google Consent Mode; the rest wait for a yes.', 'wp-easycart' );
			} else {
				$lines[] = __( 'Tags wait for a yes in your cookie banner.', 'wp-easycart' );
			}
			$bad = false;
			foreach ( $this->worth() as $item ) {
				$bad = $bad || 'bad' === $item['tone'];
			}
			return array(
				'status'   => $bad ? 'attention' : ( $on ? 'ready' : 'todo' ),
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/** An admin-post fix link. */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_analytics_fix&fix=' . $fix ), 'wp-easycart-setup-analytics-' . $fix );
		}

		public function worth() {
			if ( ! $this->has_page() ) {
				return array();
			}
			$items  = array();
			$status = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::status() : null;
			if ( $status && 'error' === $status['level'] && '' !== $status['suggest'] ) {
				$items[] = array(
					'id'        => 'analytics_banner_ignored',
					'signature' => (string) $status['suggest'],
					'tone'      => 'bad',
					'title'     => __( 'Your cookie banner is ignored', 'wp-easycart' ),
					'text'      => (string) $status['message'],
					'fix_label' => (string) $status['suggest_label'],
					'fix_url'   => self::fix_url( 'follow' ),
				);
			}
			$block = class_exists( 'wp_easycart_store_activity' ) && method_exists( 'wp_easycart_store_activity', 'consent_block' ) ? wp_easycart_store_activity::consent_block() : null;
			if ( $block ) {
				$items[] = array(
					'id'        => 'analytics_consent_block',
					'signature' => self::consent_setting(),
					'tone'      => 'bad',
					'title'     => __( 'Nothing on your site answers the consent question', 'wp-easycart' ),
					'text'      => isset( $block['message'] ) ? wp_strip_all_tags( (string) $block['message'] ) : '',
					'fix_label' => __( 'Choose another way', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#an_consent',
				);
			}
			if ( '' !== self::universal_id() ) {
				$items[] = array(
					'id'        => 'analytics_universal',
					'signature' => self::universal_id(),
					'tone'      => 'warn',
					'title'     => __( 'A Universal Analytics ID is still saved', 'wp-easycart' ),
					'text'      => __( 'Google stopped processing Universal Analytics in 2024, so its tag loads for nothing.', 'wp-easycart' ),
					'fix_label' => __( 'Remove it', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'universal' ),
				);
			}
			if ( ! self::pro() ) {
				return $items;
			}
			if ( '' !== self::older_conversion_id() ) {
				$label   = '' !== self::text( 'ec_option_google_adwords_label' );
				$items[] = array(
					'id'        => 'analytics_older_conversion',
					'signature' => self::older_conversion_id(),
					'tone'      => 'info',
					'title'     => __( 'Purchases go to Google Ads through the older conversion tag', 'wp-easycart' ),
					'text'      => $label ? __( 'Move them to the Google tag, which loads once for Google Analytics and Google Ads and follows consent.', 'wp-easycart' ) : __( 'Add the conversion label, then move them to the Google tag.', 'wp-easycart' ),
					'fix_label' => $label ? __( 'Move to the Google tag', 'wp-easycart' ) : __( 'Add the label', 'wp-easycart' ),
					'fix_url'   => $label ? self::fix_url( 'ads' ) : add_query_arg( 'highlight', 'ec_option_google_adwords_label', $this->url() ),
				);
			}
			$missing = self::ga4_server_missing();
			if ( $missing ) {
				$items[] = array(
					'id'        => 'analytics_ga4_server',
					'signature' => implode( ',', $missing ),
					'tone'      => 'warn',
					'title'     => __( 'Google Analytics server events can’t be sent', 'wp-easycart' ),
					/* translators: %s: what is missing, such as "the API secret" */
					'text'      => sprintf( __( 'They are on but need %s.', 'wp-easycart' ), $this->join( $missing ) ),
					'fix_label' => __( 'Add them', 'wp-easycart' ),
					'fix_url'   => add_query_arg( 'highlight', 'ec_option_google_ga4_tag_manager_direct', $this->url() ),
				);
			}
			if ( get_option( 'ec_option_fb_capi' ) && '' === self::text( 'ec_option_fb_capi_token' ) && ! has_filter( 'wp_easycart_meta_connection' ) ) {
				$items[] = array(
					'id'        => 'analytics_capi_token',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'Meta server events can’t be sent', 'wp-easycart' ),
					'text'      => __( 'They are on but have no Conversions API access token.', 'wp-easycart' ),
					'fix_label' => __( 'Add the token', 'wp-easycart' ),
					'fix_url'   => add_query_arg( 'highlight', 'ec_option_fb_capi_token', $this->url() ),
				);
			}
			$check = self::last_check();
			if ( $check && 'off' === self::consent_way() ) {
				foreach ( (array) $check['found'] as $tag => $found ) {
					if ( ! $found && self::tag_on( $tag ) && isset( $check['ids'][ $tag ] ) && self::text( self::TAGS[ $tag ]['id'] ) === $check['ids'][ $tag ] ) {
						$items[] = array(
							'id'        => 'analytics_missing_' . $tag,
							'signature' => $check['ids'][ $tag ] . ':' . (int) $check['at'],
							'tone'      => 'bad',
							/* translators: %s: tag name, such as Meta Pixel */
							'title'     => sprintf( __( '%s wasn’t found on your store page', 'wp-easycart' ), self::TAGS[ $tag ]['name'] ),
							'text'      => __( 'A caching or optimization plugin may be serving an older copy of the page, or removing the tag.', 'wp-easycart' ),
							'fix_label' => __( 'Check again', 'wp-easycart' ),
							'fix_url'   => self::fix_url( 'check' ),
						);
					}
				}
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** The plan chip, or '' when the plan has it. */
		private function plan_chip( $plan ) {
			if ( '' === $plan || ( 'pro' === $plan && self::pro() ) ) {
				return '';
			}
			return ' <span class="ecpr-plan">' . esc_html( $this->plan_words( $plan ) ) . '</span>';
		}

		/** A card's heading: icon ( or a lettermark ), title with its plan, one line, its state. */
		private function card_head( $id, $icon, $title, $line, $plan = '', $state = '', $mark = null ) {
			if ( $mark ) {
				$ic = '<span class="ecsd2-ic ecan-mark" aria-hidden="true" style="background:' . esc_attr( $mark['bg'] ) . '">' . esc_html( $mark['mark'] ) . '</span>';
			} else {
				$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
				$ic  = '<span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span>';
			}
			echo '<div class="ecsd2-head ecsd2-head-flat">' . $ic . '<div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . $this->plan_chip( $plan ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $state . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG and escaped parts.
		}

		/** A button that opens a box under the page at a setting. */
		private static function open_button( $group, $key, $words ) {
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" data-an-open="' . esc_attr( $group ) . '" data-an-key="' . esc_attr( $key ) . '">' . esc_html( $words ) . '</button>';
		}

		/** One step of a tag: its number, title, what it does now and its button. */
		private static function tag_step( $n, $title, $now, $tone = 'off', $button = '', $more = '' ) {
			echo '<li class="ecan-step is-' . esc_attr( $tone ) . '"><span class="ecan-step-n" aria-hidden="true">' . esc_html( (string) $n ) . '</span><span class="ecan-step-text"><b>' . esc_html( $title ) . '</b><span>' . esc_html( $now ) . '</span>' . $more . '</span>' . $button . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the button and the more lines are escaped where they are built.
		}

		/** A switch that writes one setting a card draws. */
		private function switch_row( $key, $label, $tip ) {
			$on = (bool) get_option( $key, 1 );
			$id = 'an_sw_' . $key;
			echo '<div class="ecpr-sw" data-an-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-an-switch="' . esc_attr( $key ) . '" aria-describedby="' . esc_attr( $id . '_tip' ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( $tip ) . '</span></span></div>';
		}

		/** The plan's button for a locked tag. */
		private function lock_row( $text, $min = '' ) {
			$lock    = $this->pro_lock( $min );
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'default', 'analytics' ) : '';
			if ( 'update' === $lock ) {
				echo '<div class="ecmk-lock"><span>' . esc_html__( 'Update WP EasyCart PRO to use this.', 'wp-easycart' ) . '</span><a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update', 'wp-easycart' ) . '</a></div>';
				return;
			}
			echo '<div class="ecmk-lock"><span>' . esc_html( $text ) . '</span><button type="button" class="ecv2-btn ecv2-btn-primary" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button></div>';
		}

		/** What the store page check says about one tag ( a step line ). */
		private static function check_line( $tag ) {
			$check = self::last_check();
			$id    = self::text( self::TAGS[ $tag ]['id'] );
			if ( ! $check || ! isset( $check['ids'][ $tag ] ) || $check['ids'][ $tag ] !== $id ) {
				return array( 'off', __( 'Not checked yet: Check your store page opens it as a shopper would.', 'wp-easycart' ) );
			}
			if ( ! empty( $check['found'][ $tag ] ) ) {
				/* translators: 1: the tag's ID, 2: how long ago */
				return array( 'on', sprintf( __( 'Found %1$s on your store page, %2$s.', 'wp-easycart' ), $id, self::ago( $check['at'] ) ) );
			}
			if ( 'off' !== self::consent_way() ) {
				/* translators: %s: how long ago */
				return array( 'warn', sprintf( __( 'Not in your store page, %s. While shoppers are asked first, your banner may hold the tag until a shopper agrees.', 'wp-easycart' ), self::ago( $check['at'] ) ) );
			}
			/* translators: %s: how long ago */
			return array( 'bad', sprintf( __( 'Not in your store page, %s. A caching or optimization plugin may serve an older copy or remove it.', 'wp-easycart' ), self::ago( $check['at'] ) ) );
		}

		/** The consent line under a tag's check: what it waits for. */
		private static function consent_line( $category ) {
			$way = self::consent_way();
			if ( 'off' === $way ) {
				return __( 'Runs for every shopper: you don’t ask first.', 'wp-easycart' );
			}
			if ( 'gcm' === $way && 'google' === $category ) {
				return __( 'Loads at once and follows your banner’s Google Consent Mode answer.', 'wp-easycart' );
			}
			$source = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::label( wp_easycart_consent::source() ) : '';
			return 'statistics' === $category
				/* translators: %s: cookie banner, such as Complianz */
				? sprintf( __( 'Waits for a yes to statistics in %s.', 'wp-easycart' ), '' !== $source ? $source : __( 'your banner', 'wp-easycart' ) )
				/* translators: %s: cookie banner, such as Complianz */
				: sprintf( __( 'Waits for a yes to marketing in %s.', 'wp-easycart' ), '' !== $source ? $source : __( 'your banner', 'wp-easycart' ) );
		}

		/* ---- The page ---- */

		public function render_page() {
			echo '<div class="ecsd2 ecpr ecac ecmk ecan">';
			$this->print_consent();
			$this->print_check_bar();
			$this->print_ga4();
			$this->print_ads();
			$this->print_meta();
			$this->print_affiliates();
			$this->print_reports();
			echo '</div>';
		}

		/** First: do shoppers have to agree? */
		private function print_consent() {
			$setting = self::consent_setting();
			$way     = self::consent_way( $setting );
			$found   = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::found() : array();
			$status  = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::status() : array(
				'level'         => 'off',
				'message'       => '',
				'suggest'       => '',
				'suggest_label' => '',
			);
			$names   = array_values( $found );
			$ways    = array(
				'off'    => array( 'off', __( 'Don’t ask', 'wp-easycart' ), __( 'Every tag runs for every shopper.', 'wp-easycart' ) ),
				'banner' => array(
					'off' === $setting || 'google_consent_mode' === $setting ? ( $found ? (string) key( $found ) : 'auto' ) : $setting,
					__( 'Ask, through my cookie banner', 'wp-easycart' ),
					$names
						/* translators: %s: cookie banners found, such as "Complianz" */
						? sprintf( __( 'Found: %s. Tags wait for its answer.', 'wp-easycart' ), implode( ', ', $names ) )
						: __( 'Complianz, CookieYes, Cookiebot or any banner that supports the WP Consent API.', 'wp-easycart' ),
				),
				'gcm'    => array( 'google_consent_mode', __( 'Google Consent Mode', 'wp-easycart' ), __( 'Google tags load at once and follow your banner’s answer; Meta waits.', 'wp-easycart' ) ),
			);
			$tones   = array(
				'ok'     => 'on',
				'notice' => 'on',
				'warn'   => 'warn',
				'error'  => 'bad',
				'off'    => 'off',
			);
			$tone    = isset( $tones[ $status['level'] ] ) ? $tones[ $status['level'] ] : 'off';
			$banners = array(
				'auto'           => $names ? sprintf( /* translators: %s: banner name */ __( 'Find it for me ( %s )', 'wp-easycart' ), $names[0] ) : __( 'Find it for me', 'wp-easycart' ),
				'complianz'      => 'Complianz',
				'cookieyes'      => 'CookieYes',
				'cookiebot'      => 'Cookiebot',
				'wp_consent_api' => __( 'WP Consent API', 'wp-easycart' ),
			);
			?>
			<section class="ecsd2-card" id="an_consent" aria-labelledby="an_consent_title" data-ecsu-key="ec_option_marketing_consent">
				<?php $this->card_head( 'an_consent', 'shield', __( 'First: do shoppers have to agree?', 'wp-easycart' ), __( 'This decides whether every tag below may run. Stores selling in the EU, the UK and many US states usually ask.', 'wp-easycart' ) ); ?>
				<div class="ecpr-tiles ecan-ways" role="radiogroup" aria-labelledby="an_consent_title">
					<?php foreach ( $ways as $key => $w ) : ?>
						<?php $on = $key === $way; ?>
						<button type="button" class="ecpr-tile<?php echo $on ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" tabindex="<?php echo $on ? '0' : '-1'; ?>" data-an-consent="<?php echo esc_attr( $w[0] ); ?>" data-an-way="<?php echo esc_attr( $key ); ?>">
							<span class="ecsd2-radio" aria-hidden="true"></span>
							<span class="ecpr-tile-body"><b><?php echo esc_html( $w[1] ); ?></b><span><?php echo esc_html( $w[2] ); ?></span></span>
						</button>
					<?php endforeach; ?>
				</div>
				<?php if ( 'banner' === $way ) : ?>
					<div class="ecan-banner">
						<label for="an_banner"><?php esc_html_e( 'Which banner', 'wp-easycart' ); ?></label>
						<select id="an_banner" data-an-banner>
							<?php foreach ( $banners as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $setting, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
				<?php if ( '' !== (string) $status['message'] ) : ?>
					<div class="ecan-note is-<?php echo esc_attr( $tone ); ?>">
						<span><?php echo esc_html( wp_strip_all_tags( (string) $status['message'] ) ); ?></span>
						<?php if ( '' !== (string) $status['suggest'] ) : ?>
							<button type="button" class="ecv2-btn ecv2-btn-sm" data-an-consent="<?php echo esc_attr( $status['suggest'] ); ?>"><?php echo esc_html( $status['suggest_label'] ); ?></button>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( 'off' !== $way && class_exists( 'wp_easycart_consent' ) ) : ?>
					<p class="ecpr-note"><?php esc_html_e( 'Checkout and newsletter sign-ups work either way.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( wp_easycart_consent::check_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See what your store hears from the banner', 'wp-easycart' ); ?></a></p>
				<?php endif; ?>
			</section>
			<?php
		}

		/** The store page check, one line above the tags. */
		private function print_check_bar() {
			if ( ! self::pro() ) {
				return;
			}
			$any = false;
			foreach ( array_keys( self::TAGS ) as $tag ) {
				$any = $any || self::tag_on( $tag );
			}
			if ( ! $any ) {
				return;
			}
			$check = self::last_check();
			?>
			<div class="ecan-checkbar" id="an_checkbar">
				<span>
					<?php
					if ( $check && $check['error'] ) {
						/* translators: 1: how long ago, 2: the error */
						echo esc_html( sprintf( __( 'Your store page couldn’t be opened %1$s: %2$s', 'wp-easycart' ), self::ago( $check['at'] ), $check['error'] ) );
					} elseif ( $check ) {
						/* translators: %s: how long ago */
						echo esc_html( sprintf( __( 'Your store page was checked %s.', 'wp-easycart' ), self::ago( $check['at'] ) ) );
					} else {
						esc_html_e( 'See which tags your store page prints for a shopper.', 'wp-easycart' );
					}
					?>
				</span>
				<button type="button" class="ecv2-btn ecv2-btn-sm" data-an-check><?php echo esc_html( $check ? __( 'Check again', 'wp-easycart' ) : __( 'Check your store page', 'wp-easycart' ) ); ?></button>
			</div>
			<?php
		}

		/** Google Analytics 4: on every page, from your server, check it's working. */
		private function print_ga4() {
			$pro = self::pro();
			$id  = self::text( 'ec_option_google_ga4_property_id' );
			$on  = $pro && '' !== $id;
			?>
			<section class="ecsd2-card" id="an_ga4" aria-labelledby="an_ga4_title">
				<?php $this->card_head( 'an_ga4', '', 'Google Analytics 4', self::tag_line( 'ga4' ), 'pro', $pro ? self::pill( $on ? 'on' : 'off', $on ? __( 'On', 'wp-easycart' ) : __( 'Not set up', 'wp-easycart' ) ) : '', self::TAGS['ga4'] ); ?>
				<?php if ( ! $pro ) : ?>
					<?php $this->lock_row( __( 'Send what shoppers do to Google Analytics, from the page and from your server.', 'wp-easycart' ) ); ?>
				<?php else : ?>
					<ol class="ecan-steps">
						<?php
						$gtm = (bool) get_option( 'ec_option_google_ga4_tag_manager' );
						self::tag_step(
							1,
							__( 'On every page', 'wp-easycart' ),
							'' !== $id
								/* translators: %s: GA4 measurement ID */
								? sprintf( $gtm ? __( 'Events go to your Tag Manager container’s dataLayer for %s.', 'wp-easycart' ) : __( '%s loads on store pages: product views, carts, checkout steps and purchases.', 'wp-easycart' ), $id )
								: __( 'Add your G- measurement ID from GA4 › Admin › Data streams.', 'wp-easycart' ),
							'' !== $id ? 'on' : 'off',
							self::open_button( 'tag_ga4', 'ec_option_google_ga4_property_id', '' !== $id ? __( 'Change', 'wp-easycart' ) : __( 'Add', 'wp-easycart' ) )
						);
						$direct  = (bool) get_option( 'ec_option_google_ga4_tag_manager_direct' );
						$missing = self::ga4_server_missing();
						self::tag_step(
							2,
							__( 'Also from your server', 'wp-easycart' ),
							! $direct ? __( 'Off. Through a server-side Tag Manager container, an ad blocker or a closed tab can’t lose a purchase.', 'wp-easycart' )
								/* translators: %s: what is missing */
								: ( $missing ? sprintf( __( 'On, but it needs %s.', 'wp-easycart' ), $this->join( $missing ) ) : __( 'On: views, carts, checkout steps and the purchase are sent from your server too.', 'wp-easycart' ) ),
							! $direct ? 'off' : ( $missing ? 'warn' : 'on' ),
							self::open_button( 'tag_ga4', 'ec_option_google_ga4_tag_manager_direct', __( 'Change', 'wp-easycart' ) )
						);
						$more = '';
						if ( '' !== $id ) {
							list( $tone, $words ) = self::check_line( 'ga4' );
							$more                .= '<span class="ecan-check is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
						}
						if ( $direct ) {
							$last = self::ga4_last();
							if ( $last ) {
								/* translators: 1: how long ago, 2: HTTP status */
								$words = $last['ok'] ? sprintf( __( 'Last server event %1$s: accepted ( %2$d ).', 'wp-easycart' ), self::ago( $last['at'] ), (int) $last['code'] ) : sprintf( __( 'Last server event %1$s: refused ( %2$d ).', 'wp-easycart' ), self::ago( $last['at'] ), (int) $last['code'] );
								$more .= '<span class="ecan-check is-' . ( $last['ok'] ? 'on' : 'bad' ) . '">' . esc_html( $words ) . '</span>';
							} else {
								$more .= '<span class="ecan-check is-off">' . esc_html__( 'No server event sent yet.', 'wp-easycart' ) . '</span>';
							}
						}
						$more .= '<span class="ecan-check is-off">' . esc_html( self::consent_line( 'gcm' === self::consent_way() ? 'google' : 'statistics' ) ) . '</span>';
						self::tag_step( 3, __( 'Check it’s working', 'wp-easycart' ), __( 'What your store can see. Open GA4 › Admin › DebugView to watch events arrive.', 'wp-easycart' ), 'off', '', $more );
						?>
					</ol>
				<?php endif; ?>
				<?php if ( '' !== self::universal_id() ) : ?>
					<div class="ecan-older">
						<?php /* translators: %s: Universal Analytics ID */ ?>
						<span><b><?php echo esc_html( sprintf( __( 'An older Universal Analytics ID is saved ( %s )', 'wp-easycart' ), self::universal_id() ) ); ?></b><?php esc_html_e( 'Google stopped processing Universal Analytics in 2024, so its tag loads for nothing.', 'wp-easycart' ); ?></span>
						<button type="button" class="ecv2-btn ecv2-btn-sm" data-an-do="clear_ua"><?php esc_html_e( 'Remove it', 'wp-easycart' ); ?></button>
					</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/** Google Ads: the Google tag, purchases as conversions, check it's working; the older conversion tag while saved. */
		private function print_ads() {
			$pro   = self::pro();
			$id    = self::text( 'ec_option_google_adwords_tag_id' );
			$label = self::text( 'ec_option_google_adwords_label' );
			$older = self::older_conversion_id();
			$on    = $pro && ( '' !== $id || '' !== $older );
			?>
			<section class="ecsd2-card" id="an_ads" aria-labelledby="an_ads_title">
				<?php $this->card_head( 'an_ads', '', 'Google Ads', self::tag_line( 'ads' ), 'pro', $pro ? self::pill( $on ? 'on' : 'off', $on ? __( 'On', 'wp-easycart' ) : __( 'Not set up', 'wp-easycart' ) ) : '', self::TAGS['ads'] ); ?>
				<?php if ( ! $pro ) : ?>
					<?php $this->lock_row( __( 'Count each purchase, with its value and order number, as a Google Ads conversion.', 'wp-easycart' ) ); ?>
				<?php else : ?>
					<ol class="ecan-steps">
						<?php
						self::tag_step(
							1,
							__( 'On every page', 'wp-easycart' ),
							'' !== $id
								/* translators: %s: Google Ads tag ID */
								? sprintf( __( 'The Google tag for %s loads on store pages and builds remarketing audiences.', 'wp-easycart' ), $id )
								: __( 'Add the AW- tag ID from Google Ads › Tools › Data manager › Google tag.', 'wp-easycart' ),
							'' !== $id ? 'on' : 'off',
							self::open_button( 'tag_ads', 'ec_option_google_adwords_tag_id', '' !== $id ? __( 'Change', 'wp-easycart' ) : __( 'Add', 'wp-easycart' ) )
						);
						$remarketing = 'true' === (string) get_option( 'ec_option_google_adwords_remarketing_only', 'false' );
						if ( $remarketing ) {
							$now  = __( 'Remarketing only: visits build audiences and no conversion is sent.', 'wp-easycart' );
							$tone = 'off';
						} elseif ( '' !== $older ) {
							$now  = __( 'Through the older conversion tag, below.', 'wp-easycart' );
							$tone = 'warn';
						} elseif ( '' !== $id && '' !== $label ) {
							/* translators: %s: conversion label */
							$now  = sprintf( __( 'Each order’s total and number go to the conversion with label %s.', 'wp-easycart' ), $label );
							$tone = 'on';
						} else {
							$now  = '' === $id ? __( 'Needs the tag ID first, then the conversion label of your Purchase conversion action.', 'wp-easycart' ) : __( 'Add the conversion label of your Purchase conversion action.', 'wp-easycart' );
							$tone = 'off';
						}
						self::tag_step( 2, __( 'Count purchases', 'wp-easycart' ), $now, $tone, self::open_button( 'tag_ads', 'ec_option_google_adwords_label', __( 'Change', 'wp-easycart' ) ) );
						$more = '';
						if ( '' !== $id ) {
							list( $ctone, $words ) = self::check_line( 'ads' );
							$more                 .= '<span class="ecan-check is-' . esc_attr( $ctone ) . '">' . esc_html( $words ) . '</span>';
						}
						$more .= '<span class="ecan-check is-off">' . esc_html( self::consent_line( 'gcm' === self::consent_way() ? 'google' : 'marketing' ) ) . '</span>';
						self::tag_step( 3, __( 'Check it’s working', 'wp-easycart' ), __( 'Google Ads › Goals › Conversions shows each conversion’s status a few hours after a purchase.', 'wp-easycart' ), 'off', '', $more );
						?>
					</ol>
					<?php if ( '' !== $older ) : ?>
						<div class="ecan-older">
							<span>
								<?php /* translators: %s: conversion ID */ ?>
								<b><?php echo esc_html( sprintf( __( 'An older conversion tag is saved ( conversion ID %s )', 'wp-easycart' ), $older ) ); ?></b>
								<?php
								/* translators: 1: language, 2: format, 3: color */
								echo esc_html( sprintf( __( 'With its language %1$s, format %2$s and colour %3$s, it still sends purchases through Google’s older conversion script. The Google tag does the same and follows consent.', 'wp-easycart' ), self::text( 'ec_option_google_adwords_language' ), self::text( 'ec_option_google_adwords_format' ), self::text( 'ec_option_google_adwords_color' ) ) );
								?>
							</span>
							<?php if ( '' !== $label ) : ?>
								<button type="button" class="ecv2-btn ecv2-btn-sm" data-an-do="move_ads"><?php esc_html_e( 'Move to the Google tag', 'wp-easycart' ); ?></button>
							<?php else : ?>
								<?php echo self::open_button( 'tag_ads', 'ec_option_google_adwords_label', __( 'Add the label first', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</section>
			<?php
		}

		/** Meta Pixel: on every page, from your server, check it's working. */
		private function print_meta() {
			$pro = self::pro();
			$id  = self::text( 'ec_option_fb_pixel' );
			$on  = $pro && '' !== $id;
			?>
			<section class="ecsd2-card" id="an_meta" aria-labelledby="an_meta_title">
				<?php $this->card_head( 'an_meta', '', 'Meta Pixel', self::tag_line( 'meta' ), 'pro', $pro ? self::pill( $on ? 'on' : 'off', $on ? __( 'On', 'wp-easycart' ) : __( 'Not set up', 'wp-easycart' ) ) : '', self::TAGS['meta'] ); ?>
				<?php if ( ! $pro ) : ?>
					<?php $this->lock_row( __( 'Send what shoppers do to Meta, from the page and through the Conversions API.', 'wp-easycart' ) ); ?>
				<?php else : ?>
					<ol class="ecan-steps">
						<?php
						$where = get_option( 'ec_option_fb_pixel_sitewide' ) ? __( 'every page of your site', 'wp-easycart' ) : __( 'store, cart and account pages', 'wp-easycart' );
						self::tag_step(
							1,
							__( 'On every page', 'wp-easycart' ),
							'' !== $id
								/* translators: 1: Pixel ID, 2: where it loads */
								? sprintf( __( 'Pixel %1$s loads on %2$s.', 'wp-easycart' ), $id, $where ) . ( get_option( 'ec_option_fb_advanced_matching', 1 ) ? ' ' . __( 'Events carry a hashed email once a shopper gives one.', 'wp-easycart' ) : '' )
								: __( 'Add the Pixel ID from Meta Events Manager › Data sources.', 'wp-easycart' ),
							'' !== $id ? 'on' : 'off',
							self::open_button( 'tag_meta', 'ec_option_fb_pixel', '' !== $id ? __( 'Change', 'wp-easycart' ) : __( 'Add', 'wp-easycart' ) )
						);
						$capi_lock = $this->pro_lock( '6.0.2' );
						if ( 'update' === $capi_lock ) {
							self::tag_step( 2, __( 'Also from your server', 'wp-easycart' ), __( 'Update WP EasyCart PRO to send events through the Conversions API.', 'wp-easycart' ), 'warn', '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update', 'wp-easycart' ) . '</a>' );
						} else {
							$capi  = (bool) get_option( 'ec_option_fb_capi' );
							$token = '' !== self::text( 'ec_option_fb_capi_token' ) || has_filter( 'wp_easycart_meta_connection' );
							self::tag_step(
								2,
								__( 'Also from your server', 'wp-easycart' ),
								! $capi ? __( 'Off. The Conversions API sends the same events from your server, with the same event IDs, so Meta counts each once.', 'wp-easycart' ) : ( $token ? __( 'On: every event is also sent through the Conversions API.', 'wp-easycart' ) : __( 'On, but it needs the Conversions API access token.', 'wp-easycart' ) ),
								! $capi ? 'off' : ( $token ? 'on' : 'warn' ),
								self::open_button( 'tag_meta', 'ec_option_fb_capi', __( 'Change', 'wp-easycart' ) )
							);
						}
						$more = '';
						if ( '' !== $id ) {
							list( $tone, $words ) = self::check_line( 'meta' );
							$more                .= '<span class="ecan-check is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
						}
						$last = get_option( 'ec_option_fb_capi' ) ? self::meta_last() : null;
						if ( $last ) {
							$ok = in_array( (string) $last['s'], array( 'sent', 'skipped' ), true );
							/* translators: 1: event name, 2: how long ago, 3: the answer */
							$more .= '<span class="ecan-check is-' . ( $ok ? 'on' : 'bad' ) . '">' . esc_html( sprintf( __( 'Last server event: %1$s, %2$s, %3$s.', 'wp-easycart' ), $last['e'], self::ago( $last['t'] ), $ok ? __( 'accepted', 'wp-easycart' ) : ( '' !== (string) $last['m'] ? $last['m'] : __( 'refused', 'wp-easycart' ) ) ) ) . '</span>';
						}
						$more .= '<span class="ecan-check is-off">' . esc_html( self::consent_line( 'marketing' ) ) . '</span>';
						$test  = self::text( 'ec_option_fb_test_event_code' );
						self::tag_step(
							3,
							__( 'Check it’s working', 'wp-easycart' ),
							'' !== $test
								/* translators: %s: test event code */
								? sprintf( __( 'Test event code %s is set: server events show in Events Manager › Test events. Clear it once you have checked them.', 'wp-easycart' ), $test )
								: __( 'Paste the code from Events Manager › Test events, watch them arrive, then clear it.', 'wp-easycart' ),
							'' !== $test ? 'warn' : 'off',
							self::open_button( 'tag_meta', 'ec_option_fb_test_event_code', __( 'Test events', 'wp-easycart' ) ),
							$more
						);
						?>
					</ol>
				<?php endif; ?>
			</section>
			<?php
		}

		/** Affiliates: ShareASale ( Pro ) and AffiliateWP ( a Premium extension ). */
		private function print_affiliates() {
			$pro  = self::pro();
			$sas  = $pro && get_option( 'ec_option_enable_shareasale' );
			$mid  = self::text( 'ec_option_shareasale_merchant_id' );
			$ext  = $this->extension_lock( 'affiliatewp' );
			$eurl = class_exists( 'wp_easycart_admin_extensions' ) ? ( '' === $ext ? wp_easycart_admin_extensions::url( 'affiliatewp' ) : wp_easycart_admin_extensions::url() . '#ecext-affiliatewp' ) : admin_url( 'admin.php?page=wp-easycart-extensions' );
			?>
			<section class="ecsd2-card" id="an_affiliates" aria-labelledby="an_affiliates_title">
				<?php $this->card_head( 'an_affiliates', 'users', __( 'Affiliates', 'wp-easycart' ), __( 'Pay the sites and people who send you sales.', 'wp-easycart' ) ); ?>
				<ul class="ecac-list">
					<li>
						<span class="ecac-list-text"><b>ShareASale<?php echo $this->plan_chip( 'pro' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></b><span>
							<?php
							if ( $sas && '' !== $mid ) {
								/* translators: %s: merchant ID */
								echo esc_html( sprintf( __( 'Each paid order is reported to ShareASale as merchant %s.', 'wp-easycart' ), $mid ) );
							} elseif ( $sas ) {
								esc_html_e( 'On, but nothing is reported until the merchant ID is set.', 'wp-easycart' );
							} else {
								esc_html_e( 'Reports each sale to ShareASale: merchant ID, line items and amounts.', 'wp-easycart' );
							}
							if ( $sas && 'off' !== self::consent_way() ) {
								echo ' ' . esc_html__( 'Its sale pixel doesn’t wait for your cookie banner.', 'wp-easycart' );
							}
							?>
						</span></span>
						<?php echo $pro ? self::pill( $sas && '' !== $mid ? 'on' : ( $sas ? 'warn' : 'off' ), $sas ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ) . self::open_button( 'tag_shareasale', 'ec_option_enable_shareasale', __( 'Set up', 'wp-easycart' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
					</li>
					<li>
						<span class="ecac-list-text"><b>AffiliateWP<?php echo $this->plan_chip( 'premium' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></b><span><?php esc_html_e( 'Your own affiliate program, with commission rules by product. A Premium extension.', 'wp-easycart' ); ?></span></span>
						<a class="ecsd2-link" href="<?php echo esc_url( $eurl ); ?>"><?php echo esc_html( '' === $ext ? __( 'Its settings', 'wp-easycart' ) : __( 'See AffiliateWP', 'wp-easycart' ) ); ?></a>
					</li>
				</ul>
				<?php if ( ! $pro ) : ?>
					<?php $this->lock_row( __( 'ShareASale tracking comes with Pro.', 'wp-easycart' ) ); ?>
				<?php endif; ?>
			</section>
			<?php
		}

		/** What the store's own Reports count ( Free ): order sources and store activity. */
		private function print_reports() {
			$wait = (string) get_option( 'ec_option_order_sources_consent', 'marketing' );
			?>
			<section class="ecsd2-card" id="an_reports" aria-labelledby="an_reports_title">
				<?php $this->card_head( 'an_reports', 'chart', __( 'What your Reports count', 'wp-easycart' ), __( 'Kept in your store, never sent anywhere: counts, not who.', 'wp-easycart' ) ); ?>
				<?php
				$this->switch_row(
					'ec_option_order_sources',
					__( 'Record where orders come from', 'wp-easycart' ),
					'off' === self::consent_way()
						? __( 'The referring site and campaign tags, saved on the order: a search, an ad, a newsletter or ChatGPT.', 'wp-easycart' )
						: ( 'statistics' === $wait ? __( 'Saved on the order once the shopper says yes to statistics.', 'wp-easycart' ) : __( 'Saved on the order once the shopper says yes to marketing.', 'wp-easycart' ) )
				);
				$this->switch_row( 'ec_option_store_activity', __( 'Count store activity', 'wp-easycart' ), __( 'Daily totals of product views, add to cart, visits, checkout steps and searches. Views and searches wait for a yes to statistics while you ask.', 'wp-easycart' ) );
				?>
				<div class="ecmk-links"><?php echo self::open_button( 'reports', 'ec_option_order_sources_consent', __( 'More choices', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></div>
			</section>
			<?php
		}

		/** What one order sends, with the shopper's yes and without it. */
		public function render_preview() {
			$pro  = self::pro();
			$way  = self::consent_way();
			$rows = array();
			if ( $pro && self::tag_on( 'ga4' ) ) {
				$server = get_option( 'ec_option_google_ga4_tag_manager_direct' ) && ! self::ga4_server_missing();
				$rows[] = array( 'Google Analytics 4', __( 'purchase, with the items, total, tax and shipping', 'wp-easycart' ) . ( $server ? __( ', from the page and from your server', 'wp-easycart' ) : '' ), 'gcm' === $way ? __( 'a cookieless ping', 'wp-easycart' ) : __( 'nothing', 'wp-easycart' ) );
			}
			if ( $pro && ( self::tag_on( 'ads' ) || '' !== self::older_conversion_id() ) ) {
				$remarketing = 'true' === (string) get_option( 'ec_option_google_adwords_remarketing_only', 'false' );
				$rows[]      = array( 'Google Ads', $remarketing ? __( 'a remarketing visit', 'wp-easycart' ) : __( 'a conversion with the order total and number', 'wp-easycart' ), 'gcm' === $way ? __( 'a cookieless ping', 'wp-easycart' ) : __( 'nothing', 'wp-easycart' ) );
			}
			if ( $pro && self::tag_on( 'meta' ) ) {
				$rows[] = array( 'Meta Pixel', __( 'Purchase, with the products and value', 'wp-easycart' ) . ( get_option( 'ec_option_fb_capi' ) ? __( ', and the same from your server', 'wp-easycart' ) : '' ), __( 'nothing', 'wp-easycart' ) );
			}
			if ( $pro && get_option( 'ec_option_enable_shareasale' ) && '' !== self::text( 'ec_option_shareasale_merchant_id' ) ) {
				$rows[] = array( 'ShareASale', __( 'the sale, for the affiliate who sent the shopper', 'wp-easycart' ), __( 'the sale', 'wp-easycart' ) );
			}
			if ( get_option( 'ec_option_order_sources', 1 ) ) {
				$rows[] = array( __( 'Order sources', 'wp-easycart' ), __( 'where the shopper came from, saved on the order', 'wp-easycart' ), __( 'not recorded', 'wp-easycart' ) );
			}
			if ( get_option( 'ec_option_store_activity', 1 ) ) {
				$rows[] = array( __( 'Store activity', 'wp-easycart' ), __( 'the order, counted in Reports', 'wp-easycart' ), __( 'the order, counted in Reports', 'wp-easycart' ) );
			}
			?>
			<div class="ecac-show ecmk-show ecan-show" data-an-answer="yes">
				<span class="ecac-show-title"><?php esc_html_e( 'What one order sends', 'wp-easycart' ); ?></span>
				<?php if ( 'off' !== $way ) : ?>
					<div class="ecsd2-seg ecan-answer" role="group" aria-label="<?php esc_attr_e( 'The shopper’s answer to your cookie banner', 'wp-easycart' ); ?>">
						<button type="button" aria-pressed="true" data-an-answer-set="yes"><?php esc_html_e( 'Shopper said yes', 'wp-easycart' ); ?></button>
						<button type="button" aria-pressed="false" data-an-answer-set="no"><?php esc_html_e( 'No answer yet', 'wp-easycart' ); ?></button>
					</div>
				<?php endif; ?>
				<?php if ( ! $rows ) : ?>
					<span class="ecpr-note"><?php esc_html_e( 'Nothing: no tag is on and your Reports count nothing.', 'wp-easycart' ); ?></span>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<span class="ecnl-gets">
						<b><?php echo esc_html( $row[0] ); ?></b>
						<span data-an-when="yes"><?php echo esc_html( $row[1] ); ?></span>
						<span data-an-when="no" hidden><?php echo esc_html( 'off' === $way ? $row[1] : $row[2] ); ?></span>
					</span>
				<?php endforeach; ?>
			</div>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_analytics', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_analytics_fix', array( __CLASS__, 'fix' ) );
			add_filter( 'wp_easycart_settings_page_analytics', array( __CLASS__, 'page_filter' ) );
		}

		/**
		 * WP EasyCart PRO 6.0.2 to 6.0.6 attach the Conversions API's events and Send test event to Integrations' Meta Pixel section;
		 * this page's section gets the same.
		 *
		 * @param array $page Declaration.
		 * @return array
		 */
		public static function page_filter( $page ) {
			if ( isset( $page['sections']['meta-pixel'] ) && is_array( $page['sections']['meta-pixel'] ) && function_exists( 'wp_easycart_pro_settings_integrations_meta_section' ) ) {
				$page['sections']['meta-pixel'] = wp_easycart_pro_settings_integrations_meta_section( $page['sections']['meta-pixel'] );
			}
			return $page;
		}

		/** The value a card may write for a key, or null. */
		private static function clean( $key, $raw ) {
			if ( ! isset( self::SET_KEYS[ $key ] ) ) {
				return null;
			}
			if ( 'consent' === self::SET_KEYS[ $key ] ) {
				$keys = class_exists( 'wp_easycart_consent' ) ? wp_easycart_consent::keys() : array( 'off' );
				return in_array( $raw, $keys, true ) ? $raw : null;
			}
			return '1' === $raw ? '1' : '0';
		}

		/** Writes a setting through its declaration ( history noted; the caller commits ). */
		private static function write( $key, $value ) {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( self::PAGE );
			}
			return self::save_field( self::PAGE, $key, $value );
		}

		/** Move purchases from the older conversion tag to the Google tag: the tag ID from the conversion ID, then the older fields cleared. */
		public static function move_ads() {
			$older = self::older_conversion_id();
			if ( '' === $older ) {
				return new WP_Error( 'none', __( 'No older conversion tag is saved.', 'wp-easycart' ) );
			}
			if ( '' === self::text( 'ec_option_google_adwords_label' ) ) {
				return new WP_Error( 'label', __( 'Add the conversion label first.', 'wp-easycart' ) );
			}
			if ( '' === self::text( 'ec_option_google_adwords_tag_id' ) ) {
				$done = self::write( 'ec_option_google_adwords_tag_id', 'AW-' . preg_replace( '/[^0-9]/', '', $older ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
			}
			foreach ( array(
				'ec_option_google_adwords_conversion_id' => '',
				'ec_option_google_adwords_language'      => 'en',
				'ec_option_google_adwords_format'        => '3',
				'ec_option_google_adwords_color'         => 'ffffff',
			) as $key => $value ) {
				$done = self::write( $key, $value );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
			}
			return true;
		}

		/** AJAX ecv2_setup_analytics: do=set | clear_ua | move_ads | check. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$done = null;
			if ( 'set' === $do ) {
				$clean = self::clean( $key, $value );
				if ( null === $clean ) {
					wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
				}
				$done = self::write( $key, $clean );
			} elseif ( 'clear_ua' === $do ) {
				$done = self::write( 'ec_option_googleanalyticsid', '' );
			} elseif ( 'move_ads' === $do ) {
				if ( ! self::pro() ) {
					wp_send_json_error( array( 'message' => __( 'Google Ads comes with Pro.', 'wp-easycart' ) ) );
				}
				$done = self::move_ads();
			} elseif ( 'check' === $do ) {
				self::check_store_page();
				self::forget();
				wp_send_json_success( array( 'message' => __( 'Your store page was checked.', 'wp-easycart' ) ) );
			} else {
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'wp-easycart' ) ) );
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-analytics' );
			}
			self::forget();
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			wp_send_json_success( array( 'message' => __( 'Saved.', 'wp-easycart' ) ) );
		}

		/** admin-post wp_easycart_setup_analytics_fix: the Worth a look fixes ( follow | universal | ads | check ). */
		public static function fix() {
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
			check_admin_referer( 'wp-easycart-setup-analytics-' . $fix );
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				wp_die( esc_html__( 'You can’t change these settings.', 'wp-easycart' ) );
			}
			$done    = true;
			$message = __( 'Saved.', 'wp-easycart' );
			if ( 'follow' === $fix && class_exists( 'wp_easycart_consent' ) ) {
				$status = wp_easycart_consent::status();
				$done   = '' !== $status['suggest'] ? self::write( 'ec_option_marketing_consent', $status['suggest'] ) : true;
			} elseif ( 'universal' === $fix ) {
				$done    = self::write( 'ec_option_googleanalyticsid', '' );
				$message = __( 'The Universal Analytics ID was removed.', 'wp-easycart' );
			} elseif ( 'ads' === $fix && self::pro() ) {
				$done    = self::move_ads();
				$message = __( 'Purchases now go to Google Ads through the Google tag.', 'wp-easycart' );
			} elseif ( 'check' === $fix ) {
				self::check_store_page();
				$message = __( 'Your store page was checked.', 'wp-easycart' );
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-analytics' );
			}
			set_transient( 'wpec_analytics_done_' . get_current_user_id(), is_wp_error( $done ) ? $done->get_error_message() : $message, 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) );
			exit;
		}
	}

	wp_easycart_admin_setup_analytics::init();

endif;
