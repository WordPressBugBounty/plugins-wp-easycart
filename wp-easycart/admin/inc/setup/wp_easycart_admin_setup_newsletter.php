<?php
/**
 * WP EasyCart Admin — Settings › Email marketing as a setup page ( 6.0.7, D3 and D10 of the remaining settings plan, as recommended:
 * https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ).
 *
 * Where sign-ups come from ( the newsletter box at checkout and sign-up, declared on Settings › Accounts; the popup, declared here since
 * 6.0.7; Elementor forms; added by hand or imported ), with each place's sign-ups in the last 30 days; the list itself ( subscribed, new,
 * where they signed up, Subscribers and the export ); then the email service it goes to: MailerLite, Kit and ActiveCampaign ( Pro ) as
 * tiles that open each service's own settings below, Mailchimp and Klaviyo through the Email Marketing extension ( Premium ). A Free store
 * gets a working page with only the services locked ( D10 ). Each service's settings stay the declared sections WP EasyCart PRO adds its
 * pickers, status and actions to; the page draws them whole, every row shown ( none behind advanced ), one box per service under the page
 * ( fine_tune() groups with 'sections' ). The preview shows what shoppers see and what the service gets.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_newsletter' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_newsletter extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'newsletter-services';

		/** Settings this page draws that another page declares ( key => that page ). */
		const ELSEWHERE = array(
			'ec_option_show_subscriber_feature' => 'account',
		);

		/** Every setting of the declared page a card draws ( the services' sections are drawn whole under the page ). */
		const DRAWN = array(
			'ec_option_enable_newsletter_popup',
		);

		/** The built-in services: id => name, the declared sections that hold its settings, its switch, the keys any one of which connects it ( a list = all of them ), and what it gets. */
		const SERVICES = array(
			'mailerlite'     => array(
				'name'     => 'MailerLite',
				'sections' => array( 'mailerlite', 'mailerlite-store' ),
				'on'       => 'ec_option_enable_mailerlite',
				'keys'     => array( 'ec_option_mailerlite_api_key' ),
				'orders'   => 'ec_option_mailerlite_ecommerce',
				'carts'    => 'ec_option_mailerlite_carts',
			),
			'kit'            => array(
				'name'     => 'Kit',
				'sections' => array( 'kit', 'kit-store' ),
				'on'       => 'ec_option_enable_convertkit',
				'keys'     => array( 'ec_option_kit_api_key', 'ec_option_convertkit_api_secret', 'ec_option_convertkit_api_key' ),
				'orders'   => 'ec_option_kit_purchases',
				'carts'    => 'ec_option_kit_carts',
			),
			'activecampaign' => array(
				'name'     => 'ActiveCampaign',
				'sections' => array( 'activecampaign', 'activecampaign-store' ),
				'on'       => 'ec_option_enable_activecampaign',
				'keys'     => array( array( 'ec_option_activecampaign_api_url', 'ec_option_activecampaign_api_key' ) ),
				'orders'   => 'ec_option_activecampaign_ecommerce',
				'carts'    => 'ec_option_activecampaign_carts',
			),
		);

		/** Where a sign-up came from ( ec_subscriber.source ) => the place it is counted under. */
		const PLACES = array(
			'checkout'   => 'box',
			'register'   => 'box',
			'account'    => 'box',
			'newsletter' => 'popup',
			'elementor'  => 'elementor',
			'admin'      => 'you',
			'import'     => 'you',
		);

		/** 6.0.7: when each service's credentials were last changed ( id => time ), for status_from_log() with an older WP EasyCart PRO. */
		const KEYS_CHANGED = 'wp_easycart_newsletter_keys_changed';

		/** What this request already read ( forget() after a change ). */
		private static $cache = array();

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = array();
		}

		public function slug() {
			return 'newsletter';
		}

		public function title() {
			return __( 'Email marketing', 'wp-easycart' );
		}

		/** Not a setup step ( Settings › Marketing's part ). */
		public function stage() {
			return 'grow';
		}

		public function parent() {
			return 'marketing';
		}

		public function order() {
			return 20;
		}

		public function icon() {
			return 'mail';
		}

		/** No sidebar entry of its own: the settings list already has Email marketing. */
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
			return __( 'Email marketing', 'wp-easycart' );
		}

		public function description() {
			return __( 'Where sign-ups come from, your list, and the email service your newsletters go out from. Only people who said yes join a newsletter.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function borrowed_keys() {
			return self::ELSEWHERE;
		}

		public function crumb() {
			return array(
				'label' => __( 'Marketing', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=marketing' ),
			);
		}

		/** Every setting of the declared page is on this page ( a card, or a service's box ). */
		public function draws_key( $key ) {
			return true;
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( self::subscribers_url() ) . '">' . esc_html__( 'Subscribers', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/**
		 * Under the page, one box per service ( its declared sections, whole ), open while it has credentials ( connected, not checked
		 * yet or not working: each needs a look ); the extension's services last. 6.0.7: the chip says how it stands ( status() ).
		 */
		public function fine_tune() {
			$groups = array();
			$pro    = self::pro();
			foreach ( self::SERVICES as $id => $svc ) {
				list( $words, $tone ) = self::state_words( $id );
				$status               = self::status( $id );
				$groups[]             = array(
					'id'       => 'svc_' . $id,
					'title'    => $svc['name'],
					'text'     => self::service_line( $id ),
					'state'    => ! $pro ? $this->plan_words( 'pro' ) : $words,
					'tone'     => ! $pro ? 'plan' : $tone,
					'open'     => $pro && 'off' !== $status['state'],
					'sections' => $svc['sections'],
				);
			}
			return array(
				'page'         => self::PAGE,
				'keys'         => array(),
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'Your email service', 'wp-easycart' ),
				'groups_text'  => __( 'Each service’s connection and what it gets. Open one to set it up.', 'wp-easycart' ),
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
					'label' => __( 'Subscribers', 'wp-easycart' ),
					'url'   => self::subscribers_url(),
					'desc'  => __( 'Everyone on your list, with where and when they signed up; import and export.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Accounts', 'wp-easycart' ),
					'url'   => $this->settings_url( 'account' ),
					'desc'  => __( 'The create account form, where the newsletter box is one of its parts.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_newsletter_v2_js', $base . 'js/setup-newsletter-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
		}

		/* ---- Addresses ---- */

		/** The subscribers list. */
		public static function subscribers_url() {
			return admin_url( 'admin.php?page=wp-easycart-users&subpage=subscribers' );
		}

		/** The subscriber list's CSV export ( Users › Subscribers' own export ). */
		public static function export_url() {
			return wp_nonce_url( admin_url( 'admin-ajax.php?action=ecv2_subscriber_export' ), 'wp-easycart-subv2', 'nonce' );
		}

		/** The Language editor, searched for the words given. */
		public static function words_url( $find ) {
			return add_query_arg( 'find', rawurlencode( $find ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' ) );
		}

		/** The Email Marketing extension ( Mailchimp, Klaviyo ): its settings once on, else its card. */
		private static function extension_url() {
			if ( ! class_exists( 'wp_easycart_admin_extensions' ) || ! method_exists( 'wp_easycart_admin_extensions', 'url' ) ) {
				return admin_url( 'admin.php?page=wp-easycart-extensions' );
			}
			return wp_easycart_admin_extensions::is_active( 'email-marketing' ) ? wp_easycart_admin_extensions::url( 'email-marketing' ) : wp_easycart_admin_extensions::url() . '#ecext-email-marketing';
		}

		/* ---- What the store is set to ---- */

		/** The declared page a setting belongs to. */
		public static function page_of( $key ) {
			return isset( self::ELSEWHERE[ $key ] ) ? self::ELSEWHERE[ $key ] : self::PAGE;
		}

		/** Every setting this page's cards write ( key => its page ). */
		public static function keys() {
			return array_merge( array_fill_keys( self::DRAWN, self::PAGE ), self::ELSEWHERE );
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			$field = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( self::page_of( $key ), $key ) : null;
			return $field ? array_merge( $field, array( 'key' => $key ) ) : null;
		}

		/** Whether a switch is on ( the declaration's default while never saved ). */
		private static function on( $key ) {
			$field = self::field( $key );
			return (bool) (int) ( $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( $key ) );
		}

		/** Whether WP EasyCart PRO's features are on for this store. */
		private static function pro() {
			if ( ! isset( self::$cache['pro'] ) ) {
				self::$cache['pro'] = class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array() );
			}
			return self::$cache['pro'];
		}

		/**
		 * Whether a built-in service is connected: switched on, and the service accepts the store's credentials ( status() ok ). 6.0.7
		 * ( Matt: MailerLite read Connected while it refused every send ): a key that is only saved, never tried, or refused is not
		 * connected.
		 */
		public static function connected( $id ) {
			$status = self::status( $id );
			return $status['on'] && 'ok' === $status['state'];
		}

		/** Whether a built-in service has its credentials saved ( any one of its keys; a list = all of them ). */
		public static function has_keys( $id ) {
			if ( ! isset( self::SERVICES[ $id ] ) ) {
				return false;
			}
			foreach ( self::SERVICES[ $id ]['keys'] as $keys ) {
				$all = true;
				foreach ( (array) $keys as $key ) {
					$all = $all && '' !== trim( (string) get_option( $key, '' ) );
				}
				if ( $all ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * How a built-in service stands ( 6.0.7 ): WP EasyCart PRO 6.0.7's own answer ( wp_easycart_marketing_pro::connection() ), else
		 * the same rule read from what an older PRO keeps ( status_from_log() ).
		 *
		 * @return array state ( off: no credentials | unchecked: saved, nothing has tried them | ok: the last check passed or the last
		 *               send went through | failing: the last check failed, or the service refused the credentials on the last send ),
		 *               on ( the sync switch ), reason ( why it is failing ), source ( check | send | '' ), at, checked, account
		 */
		public static function status( $id ) {
			if ( isset( self::$cache['status'][ $id ] ) ) {
				return self::$cache['status'][ $id ];
			}
			$out = array(
				'state'   => 'off',
				'on'      => false,
				'reason'  => '',
				'source'  => '',
				'at'      => 0,
				'checked' => 0,
				'account' => '',
			);
			if ( isset( self::SERVICES[ $id ] ) ) {
				if ( class_exists( 'wp_easycart_marketing_pro' ) && method_exists( 'wp_easycart_marketing_pro', 'connection' ) ) {
					$out = array_merge( $out, (array) wp_easycart_marketing_pro::connection( $id ) );
				} else {
					$out = array_merge( $out, self::status_from_log( $id ) );
				}
			}
			self::$cache['status'][ $id ] = $out;
			return $out;
		}

		/**
		 * WP EasyCart PRO before 6.0.7 has no connection(): the same rule, from its saved state and log ( state() and recent(), since
		 * 6.0.2 ), counted since this store last changed the service's credentials ( KEYS_CHANGED ). Without WP EasyCart PRO a saved
		 * key is never more than unchecked.
		 */
		private static function status_from_log( $id ) {
			$out = array(
				'on'    => (bool) get_option( self::SERVICES[ $id ]['on'] ),
				'state' => self::has_keys( $id ) ? 'unchecked' : 'off',
			);
			if ( 'off' === $out['state'] || ! class_exists( 'wp_easycart_marketing_pro' ) || ! method_exists( 'wp_easycart_marketing_pro', 'state' ) || ! method_exists( 'wp_easycart_marketing_pro', 'recent' ) ) {
				return $out;
			}
			$changed = get_option( self::KEYS_CHANGED, array() );
			$since   = ( is_array( $changed ) && isset( $changed[ $id ] ) ) ? (int) $changed[ $id ] : 0;
			$checked = (int) wp_easycart_marketing_pro::state( $id, 'checked', 0 );
			$rows    = (array) wp_easycart_marketing_pro::recent( $id );
			$check   = null;
			$send    = null;
			if ( $checked > 0 && $checked >= $since ) {
				$ok    = (bool) wp_easycart_marketing_pro::state( $id, 'check_ok', false );
				$check = array( $checked, $ok, '' );
				foreach ( $ok ? array() : $rows as $row ) {
					if ( is_array( $row ) && isset( $row['op'], $row['s'], $row['t'] ) && 'check' === $row['op'] && 'error' === $row['s'] && abs( (int) $row['t'] - $checked ) <= 5 ) {
						$check[2] = trim( (string) ( isset( $row['m'] ) ? $row['m'] : '' ) );
						break;
					}
				}
				$out['checked'] = $checked;
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! isset( $row['op'], $row['s'], $row['t'] ) || 'check' === $row['op'] || (int) $row['t'] < $since || 'Unsubscribed in the service: removed from the store list.' === ( isset( $row['m'] ) ? (string) $row['m'] : '' ) ) {
					continue;
				}
				if ( 'sent' === $row['s'] ) {
					$send = array( (int) $row['t'], true, '' );
					break;
				}
				if ( 'error' === $row['s'] && isset( $row['m'] ) && preg_match( '/\bHTTP\s+40[13]\b/', (string) $row['m'] ) ) {
					$send = array( (int) $row['t'], false, (string) $row['m'] );
					break;
				}
			}
			$decided = ( $check && ( ! $send || $check[0] >= $send[0] ) ) ? $check : $send;
			if ( ! $decided ) {
				return $out;
			}
			$out['source'] = $decided === $check ? 'check' : 'send';
			$out['at']     = $decided[0];
			if ( $decided[1] ) {
				$out['state']   = 'ok';
				$out['account'] = (string) wp_easycart_marketing_pro::state( $id, 'account', '' );
				return $out;
			}
			$out['state'] = 'failing';
			if ( 'send' === $out['source'] ) {
				$http = preg_match( '/HTTP\s+\d{3}.*$/u', $decided[2], $m ) ? rtrim( $m[0], '. ' ) : '';
				/* translators: 1: email service, such as MailerLite, 2: its credential, such as API token, 3: the service's answer, such as HTTP 401 Unauthenticated. */
				$out['reason'] = sprintf( __( '%1$s refused the %2$s ( %3$s ).', 'wp-easycart' ), self::SERVICES[ $id ]['name'], self::key_words( $id ), $http );
			} else {
				$out['reason'] = '' !== $decided[2] ? $decided[2] : __( 'The last connection check failed.', 'wp-easycart' );
			}
			return $out;
		}

		/** What a built-in service calls its credentials, for messages. */
		private static function key_words( $id ) {
			if ( 'mailerlite' === $id ) {
				return __( 'API token', 'wp-easycart' );
			}
			if ( 'activecampaign' === $id ) {
				return __( 'API URL and key', 'wp-easycart' );
			}
			return __( 'API key', 'wp-easycart' );
		}

		/** A fingerprint of a service's saved credentials ( a Worth a look item comes back when they change ); never shown. */
		private static function keys_fingerprint( $id ) {
			$values = array();
			foreach ( isset( self::SERVICES[ $id ] ) ? self::SERVICES[ $id ]['keys'] : array() as $keys ) {
				foreach ( (array) $keys as $key ) {
					$values[] = (string) get_option( $key, '' );
				}
			}
			return md5( implode( "\n", $values ) );
		}

		/**
		 * A service's state in two words and a tone ( ok | warn | bad | off ): the tiles, the box's chip and its connection row.
		 *
		 * @return array words, tone
		 */
		public static function state_words( $id ) {
			$status = self::status( $id );
			if ( 'failing' === $status['state'] ) {
				return array( __( 'Not working', 'wp-easycart' ), 'bad' );
			}
			if ( 'unchecked' === $status['state'] ) {
				return array( __( 'Not checked yet', 'wp-easycart' ), 'warn' );
			}
			if ( 'ok' === $status['state'] ) {
				return $status['on'] ? array( __( 'Connected', 'wp-easycart' ), 'ok' ) : array( __( 'Connected, sync off', 'wp-easycart' ), 'off' );
			}
			return array( __( 'Not connected', 'wp-easycart' ), 'off' );
		}

		/**
		 * The connection row of a service's box ( the declaration's ecst_<id>_connection ): its state, and one or two sentences on what
		 * it means and what to do.
		 *
		 * @return array state, words, tone, text
		 */
		public static function status_line( $id ) {
			list( $words, $tone ) = self::state_words( $id );

			$status = self::status( $id );
			$name   = isset( self::SERVICES[ $id ] ) ? self::SERVICES[ $id ]['name'] : '';
			$text   = '';
			if ( 'off' === $status['state'] ) {
				$words = '';
				/* translators: %s: the service's credentials, such as API token */
				$text = sprintf( __( 'Add the %s above and save, then check the connection.', 'wp-easycart' ), self::key_words( $id ) );
			} elseif ( 'unchecked' === $status['state'] ) {
				$text = __( 'Saved, but nothing has tried it yet. Check the connection to be sure your sign-ups arrive.', 'wp-easycart' );
			} elseif ( 'failing' === $status['state'] ) {
				$text = (string) $status['reason'];
				if ( 'send' === $status['source'] ) {
					/* translators: 1: the service's credentials, such as API token, 2: email service, such as MailerLite */
					$text .= ' ' . sprintf( __( 'Copy the %1$s again from %2$s, save, then check the connection.', 'wp-easycart' ), self::key_words( $id ), $name );
				}
				if ( $status['on'] ) {
					/* translators: %s: email service, such as MailerLite */
					$text .= ' ' . sprintf( __( 'Until then sign-ups and unsubscribes don’t reach %s.', 'wp-easycart' ), $name );
				}
			} else {
				/* translators: %s: the account at the service */
				$text = '' !== (string) $status['account'] ? sprintf( __( 'Connected to %s.', 'wp-easycart' ), $status['account'] ) : __( 'Connected.', 'wp-easycart' );
				if ( $status['at'] > 0 ) {
					/* translators: %s: how long ago, such as 5 mins */
					$text .= ' ' . sprintf( 'check' === $status['source'] ? __( 'Checked %s ago.', 'wp-easycart' ) : __( 'The last send went through %s ago.', 'wp-easycart' ), human_time_diff( (int) $status['at'] ) );
				}
				if ( ! $status['on'] ) {
					/* translators: %s: email service, such as MailerLite */
					$text .= ' ' . sprintf( __( 'Switch on Sync subscribers with %s below to start sending.', 'wp-easycart' ), $name );
				}
			}
			return array(
				'state' => $status['state'],
				'words' => $words,
				'tone'  => $tone,
				'text'  => trim( $text ),
			);
		}

		/** Records when a service's credentials were last changed ( for status_from_log(): a check or send before it no longer counts ). */
		public static function keys_saved( $old, $value, $option ) {
			if ( trim( (string) $old ) === trim( (string) $value ) ) {
				return;
			}
			foreach ( self::SERVICES as $id => $svc ) {
				foreach ( $svc['keys'] as $keys ) {
					if ( in_array( (string) $option, (array) $keys, true ) ) {
						$changed        = get_option( self::KEYS_CHANGED, array() );
						$changed        = is_array( $changed ) ? $changed : array();
						$changed[ $id ] = time();
						update_option( self::KEYS_CHANGED, $changed, false );
						unset( self::$cache['status'] );
						return;
					}
				}
			}
		}

		/** add_option_<key>. */
		public static function keys_added( $option, $value ) {
			self::keys_saved( '', $value, $option );
		}

		/** The connected built-in services ( id => name ). */
		public static function connected_services() {
			$out = array();
			foreach ( self::SERVICES as $id => $svc ) {
				if ( self::connected( $id ) ) {
					$out[ $id ] = $svc['name'];
				}
			}
			return $out;
		}

		/** One line under a service's name: what it gets. */
		private static function service_line( $id ) {
			if ( ! self::connected( $id ) ) {
				return __( 'Sign-ups and unsubscribes, and if you like orders and abandoned carts.', 'wp-easycart' );
			}
			$svc  = self::SERVICES[ $id ];
			$gets = array( __( 'sign-ups', 'wp-easycart' ) );
			if ( get_option( $svc['orders'] ) ) {
				$gets[] = __( 'orders', 'wp-easycart' );
			}
			if ( get_option( $svc['carts'] ) ) {
				$gets[] = __( 'abandoned carts', 'wp-easycart' );
			}
			/* translators: %s: what the service gets, such as "sign-ups, orders and abandoned carts" */
			return sprintf( __( 'Gets your %s.', 'wp-easycart' ), wp_sprintf( '%l', $gets ) );
		}

		/**
		 * The list: subscribed, joined in the last 30 days, and the last 30 days' sign-ups by place ( box, popup, elementor, you ).
		 *
		 * @return array total, recent, places
		 */
		public static function counts() {
			if ( isset( self::$cache['counts'] ) ) {
				return self::$cache['counts'];
			}
			global $wpdb;
			$out = array(
				'total'  => (int) $wpdb->get_var( 'SELECT COUNT( subscriber_id ) FROM ec_subscriber' ),
				'recent' => 0,
				'places' => array_fill_keys( array( 'box', 'popup', 'elementor', 'you', 'other' ), 0 ),
			);
			if ( class_exists( 'wp_easycart_subscribers' ) && method_exists( 'wp_easycart_subscribers', 'columns_ready' ) && wp_easycart_subscribers::columns_ready() ) {
				foreach ( (array) $wpdb->get_results( 'SELECT source, COUNT( subscriber_id ) AS n FROM ec_subscriber WHERE date_added >= DATE_SUB( NOW(), INTERVAL 30 DAY ) GROUP BY source' ) as $row ) {
					$place                    = isset( self::PLACES[ (string) $row->source ] ) ? self::PLACES[ (string) $row->source ] : 'other';
					$out['places'][ $place ] += (int) $row->n;
					$out['recent']           += (int) $row->n;
				}
			}
			self::$cache['counts'] = $out;
			return $out;
		}

		/** Pages built with Elementor that hold a form sending sign-ups to WP EasyCart ( Elementor Pro's form action ). */
		private static function elementor_pages() {
			if ( isset( self::$cache['elementor'] ) ) {
				return self::$cache['elementor'];
			}
			global $wpdb;
			self::$cache['elementor'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT pm.post_id ) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_status = 'publish' AND pm.meta_value LIKE %s", '%' . $wpdb->esc_like( 'wp_easycart_newsletter' ) . '%' ) );
			return self::$cache['elementor'];
		}

		/** A storefront phrase in the store's language, or the English given. */
		private static function phrase( $section, $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( $section, $key ) : '';
			return '' !== trim( $text ) ? wp_strip_all_tags( $text ) : $fallback;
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
			$counts    = self::counts();
			$connected = self::pro() ? self::connected_services() : array();
			$ext       = class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( 'email-marketing' );
			if ( $connected ) {
				/* translators: 1: number of subscribers, 2: email services */
				$sentence = sprintf( _n( '%1$s subscriber, kept in step with %2$s.', '%1$s subscribers, kept in step with %2$s.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ), $this->join( array_values( $connected ) ) );
			} elseif ( $ext ) {
				/* translators: %s: number of subscribers */
				$sentence = sprintf( _n( '%s subscriber, sent on by the Email Marketing extension.', '%s subscribers, sent on by the Email Marketing extension.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ) );
			} else {
				/* translators: %s: number of subscribers */
				$sentence = sprintf( _n( '%s subscriber, kept in your store.', '%s subscribers, kept in your store.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ) );
			}
			$lines = array();
			if ( $counts['recent'] > 0 ) {
				/* translators: %s: number of sign-ups */
				$lines[] = sprintf( _n( '%s new in the last 30 days.', '%s new in the last 30 days.', $counts['recent'], 'wp-easycart' ), number_format_i18n( $counts['recent'] ) );
			}
			if ( ! self::on( 'ec_option_show_subscriber_feature' ) && ! self::on( 'ec_option_enable_newsletter_popup' ) && 0 === self::elementor_pages() ) {
				$lines[] = __( 'Shoppers have no way to sign up: switch on the box at checkout or the popup.', 'wp-easycart' );
			}
			/* 6.0.7: a service that refuses the store's key is in Worth a look ( a bad item: the summary says attention ), not here again. */
			$bad = false;
			foreach ( $this->worth() as $item ) {
				$bad = $bad || 'bad' === $item['tone'];
			}
			return array(
				'status'   => $bad ? 'attention' : ( ( $connected || $ext ) ? 'ready' : 'todo' ),
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			if ( ! $this->has_page() || ! self::pro() ) {
				return array();
			}
			$items = array();
			/* 6.0.7: a service that refuses the store's credentials, or that nothing has tried yet. */
			foreach ( self::SERVICES as $id => $svc ) {
				$status = self::status( $id );
				$first  = (array) $svc['keys'][0];
				$fix    = add_query_arg( 'highlight', $first[0], $this->url() ) . '#ecst_group_svc_' . $id;
				if ( 'failing' === $status['state'] ) {
					$items[] = array(
						'id'        => 'newsletter_failing_' . $id,
						'signature' => md5( $status['reason'] . '|' . self::keys_fingerprint( $id ) ),
						'tone'      => $status['on'] ? 'bad' : 'warn',
						/* translators: %s: email service, such as MailerLite */
						'title'     => $status['on'] ? sprintf( __( '%s isn’t getting your sign-ups', 'wp-easycart' ), $svc['name'] ) : sprintf( __( '%s’s connection isn’t working', 'wp-easycart' ), $svc['name'] ),
						'text'      => $status['on'] ? $status['reason'] . ' ' . __( 'Sign-ups and unsubscribes since then didn’t reach it.', 'wp-easycart' ) : $status['reason'],
						'fix_label' => __( 'Fix the connection', 'wp-easycart' ),
						'fix_url'   => $fix,
					);
				} elseif ( 'unchecked' === $status['state'] && $status['on'] ) {
					$items[] = array(
						'id'        => 'newsletter_unchecked_' . $id,
						'signature' => self::keys_fingerprint( $id ),
						'tone'      => 'warn',
						/* translators: %s: email service, such as MailerLite */
						'title'     => sprintf( __( '%s’s connection hasn’t been checked', 'wp-easycart' ), $svc['name'] ),
						'text'      => __( 'Its key is saved but nothing has tried it yet. Check it, so you know your sign-ups arrive.', 'wp-easycart' ),
						'fix_label' => __( 'Check the connection', 'wp-easycart' ),
						'fix_url'   => add_query_arg( 'highlight', 'ecst_' . $id . '_connection', $this->url() ) . '#ecst_group_svc_' . $id,
					);
				}
			}
			if ( self::connected( 'kit' ) && get_option( 'ec_option_kit_purchases' ) && '' === trim( (string) get_option( 'ec_option_convertkit_api_secret', '' ) ) ) {
				$items[] = array(
					'id'        => 'newsletter_kit_secret',
					'signature' => '1',
					'tone'      => 'warn',
					'title'     => __( 'Kit can’t record purchases yet', 'wp-easycart' ),
					'text'      => __( 'Kit records purchases only with its V3 API secret, from Kit › Settings › Developer.', 'wp-easycart' ),
					'fix_label' => __( 'Add the secret', 'wp-easycart' ),
					'fix_url'   => add_query_arg( 'highlight', 'ec_option_convertkit_api_secret', $this->url() ) . '#ecst_group_svc_kit',
				);
			}
			$open = 0;
			foreach ( array_keys( self::SERVICES ) as $id ) {
				$open += self::connected( $id ) ? 1 : 0;
			}
			if ( $open > 1 ) {
				$items[] = array(
					'id'        => 'newsletter_many',
					'signature' => (string) $open,
					'tone'      => 'info',
					/* translators: %s: number of email services */
					'title'     => sprintf( __( '%s email services are connected', 'wp-easycart' ), number_format_i18n( $open ) ),
					'text'      => __( 'Every sign-up goes to each of them. Keep the one your newsletters go out from.', 'wp-easycart' ),
					'fix_label' => __( 'See them', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#ecsu_fine',
				);
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** A card's heading: icon, title and one line, with its state on the right. */
		private function card_head( $id, $icon, $title, $line, $state = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head ecsd2-head-flat"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $state . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the state is escaped where it is built.
		}

		/** A switch that writes one setting. */
		private function switch_input( $key, $label ) {
			$on = self::on( $key );
			$id = 'nl_sw_' . $key;
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-nl-switch="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
		}

		/* ---- The page ---- */

		public function render_page() {
			echo '<div class="ecsd2 ecpr ecac ecmk ecnl">';
			$this->print_signups();
			$this->print_list();
			$this->print_services();
			echo '</div>';
		}

		/** Where sign-ups come from, with each place's last 30 days. */
		private function print_signups() {
			$counts  = self::counts();
			$box     = self::on( 'ec_option_show_subscriber_feature' );
			$popup   = self::on( 'ec_option_enable_newsletter_popup' );
			$pages   = self::elementor_pages();
			$builder = defined( 'ELEMENTOR_PRO_VERSION' ) || $pages > 0;
			?>
			<section class="ecsd2-card" id="nl_signups" aria-labelledby="nl_signups_title">
				<?php $this->card_head( 'nl_signups', 'mail', __( 'Where sign-ups come from', 'wp-easycart' ), __( 'Each place shoppers can join your list, and who joined there in the last 30 days.', 'wp-easycart' ) ); ?>
				<ul class="ecac-list ecnl-places">
					<li data-nl-key="ec_option_show_subscriber_feature">
						<span class="ecac-list-text"><b><?php esc_html_e( 'Newsletter box at checkout and sign-up', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'A tick box on checkout, Create account and Personal information. Also on Settings › Accounts.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( self::words_url( self::phrase( 'account_register', 'account_register_subscribe', __( 'Would you like to subscribe to our email list?', 'wp-easycart' ) ) ) ); ?>"><?php esc_html_e( 'Change the words', 'wp-easycart' ); ?></a></span></span>
						<span class="ecac-num" title="<?php esc_attr_e( 'Last 30 days', 'wp-easycart' ); ?>"><?php echo esc_html( number_format_i18n( $counts['places']['box'] ) ); ?></span>
						<?php $this->switch_input( 'ec_option_show_subscriber_feature', __( 'Newsletter box at checkout and sign-up', 'wp-easycart' ) ); ?>
					</li>
					<li data-nl-key="ec_option_enable_newsletter_popup">
						<span class="ecac-list-text"><b><?php esc_html_e( 'Sign-up popup', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'On every page until the shopper signs up or closes it.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( self::words_url( self::phrase( 'ec_newsletter_popup', 'signup_form_title', __( 'Newsletter Signup', 'wp-easycart' ) ) ) ); ?>"><?php esc_html_e( 'Change the words', 'wp-easycart' ); ?></a></span></span>
						<span class="ecac-num" title="<?php esc_attr_e( 'Last 30 days', 'wp-easycart' ); ?>"><?php echo esc_html( number_format_i18n( $counts['places']['popup'] ) ); ?></span>
						<?php $this->switch_input( 'ec_option_enable_newsletter_popup', __( 'Sign-up popup', 'wp-easycart' ) ); ?>
					</li>
					<?php if ( $builder ) : ?>
						<li>
							<?php /* translators: %s: number of pages */ ?>
							<span class="ecac-list-text"><b><?php esc_html_e( 'Elementor forms', 'wp-easycart' ); ?></b><span><?php echo esc_html( $pages > 0 ? sprintf( _n( 'An Elementor Pro form with the WP EasyCart newsletter action, on %s page.', 'An Elementor Pro form with the WP EasyCart newsletter action, on %s pages.', $pages, 'wp-easycart' ), number_format_i18n( $pages ) ) : __( 'Add an Elementor Pro form and pick the WP EasyCart newsletter action after submit.', 'wp-easycart' ) ); ?></span></span>
							<span class="ecac-num" title="<?php esc_attr_e( 'Last 30 days', 'wp-easycart' ); ?>"><?php echo esc_html( number_format_i18n( $counts['places']['elementor'] ) ); ?></span>
						</li>
					<?php endif; ?>
					<li>
						<span class="ecac-list-text"><b><?php esc_html_e( 'Added by you, or imported', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'From Users › Subscribers.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( self::subscribers_url() ); ?>"><?php esc_html_e( 'Add or import', 'wp-easycart' ); ?></a></span></span>
						<span class="ecac-num" title="<?php esc_attr_e( 'Last 30 days', 'wp-easycart' ); ?>"><?php echo esc_html( number_format_i18n( $counts['places']['you'] ) ); ?></span>
					</li>
				</ul>
				<p class="ecpr-note" data-nl-none<?php echo ( $box || $popup || $pages > 0 ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Shoppers have no way to sign up: switch on the box or the popup.', 'wp-easycart' ); ?></p>
			</section>
			<?php
		}

		/** The list: its numbers, the consent it keeps, Subscribers and the export. */
		private function print_list() {
			$counts = self::counts();
			?>
			<section class="ecsd2-card" id="nl_list" aria-labelledby="nl_list_title">
				<?php $this->card_head( 'nl_list', 'users', __( 'Your list', 'wp-easycart' ), __( 'Everyone who said yes, kept in your store whatever service you use.', 'wp-easycart' ) ); ?>
				<ul class="ecmk-figs">
					<li><b><?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?></b><span><?php esc_html_e( 'subscribed', 'wp-easycart' ); ?></span></li>
					<li><b><?php echo esc_html( '+' . number_format_i18n( $counts['recent'] ) ); ?></b><span><?php esc_html_e( 'new in 30 days', 'wp-easycart' ); ?></span></li>
					<li><b><?php echo esc_html( number_format_i18n( $counts['places']['box'] + $counts['places']['popup'] + $counts['places']['elementor'] ) ); ?></b><span><?php esc_html_e( 'signed up on your site in 30 days', 'wp-easycart' ); ?></span></li>
				</ul>
				<p class="ecpr-note"><?php esc_html_e( 'Each sign-up keeps the date, where it came from and the shopper’s account. A shopper who unsubscribes from any email or from My Account leaves your list and your service’s.', 'wp-easycart' ); ?></p>
				<div class="ecmk-links">
					<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( self::subscribers_url() ); ?>"><?php esc_html_e( 'Open Subscribers', 'wp-easycart' ); ?></a>
					<a class="ecv2-btn" href="<?php echo esc_url( self::export_url() ); ?>"><?php esc_html_e( 'Export the list ( CSV )', 'wp-easycart' ); ?></a>
				</div>
			</section>
			<?php
		}

		/** The services as tiles, each opening its box under the page; the extension's beside them. */
		private function print_services() {
			$pro     = self::pro();
			$ext     = class_exists( 'wp_easycart_admin_extensions' ) ? $this->extension_lock( 'email-marketing' ) : 'get';
			$onclick = ( ! $pro && class_exists( 'wp_easycart_admin_upsell' ) ) ? wp_easycart_admin_upsell::onclick( 'default', 'marketing' ) : '';
			?>
			<section class="ecsd2-card" id="nl_services" aria-labelledby="nl_services_title">
				<?php $this->card_head( 'nl_services', 'share', __( 'Send your list to an email service', 'wp-easycart' ), __( 'Your newsletters go out from the service. WP EasyCart keeps it in step: new sign-ups, unsubscribes, and if you like orders and abandoned carts.', 'wp-easycart' ) ); ?>
				<div class="ecnl-tiles">
					<?php foreach ( self::SERVICES as $id => $svc ) : ?>
						<?php
						/* 6.0.7: Connected only while the service accepts the store's credentials; a refused key says why. */
						list( $words, $tone ) = self::state_words( $id );

						$status = self::status( $id );
						$tile   = ! $pro ? 'off' : $tone;
						$state  = ! $pro ? $this->plan_words( 'pro' ) : ( 'off' === $status['state'] ? __( 'Set it up', 'wp-easycart' ) : $words );
						$line   = ( $pro && 'failing' === $status['state'] && '' !== $status['reason'] ) ? $status['reason'] : self::service_line( $id );
						$pill   = array(
							'ok'   => 'is-on',
							'warn' => 'is-warn',
							'bad'  => 'is-bad',
						);
						?>
						<button type="button" class="ecnl-tile<?php echo 'ok' === $tile ? ' is-on' : ( 'bad' === $tile ? ' is-bad' : '' ); ?>" data-nl-open="svc_<?php echo esc_attr( $id ); ?>" data-nl-state="<?php echo esc_attr( $pro ? $status['state'] : 'plan' ); ?>" aria-controls="ecst_group_svc_<?php echo esc_attr( $id ); ?>">
							<b><?php echo esc_html( $svc['name'] ); ?></b>
							<span><?php echo esc_html( $line ); ?></span>
							<span class="ecac-pill <?php echo esc_attr( ! $pro ? 'is-plan' : ( isset( $pill[ $tile ] ) ? $pill[ $tile ] : 'is-off' ) ); ?>"><?php echo esc_html( $state ); ?></span>
						</button>
					<?php endforeach; ?>
					<?php foreach ( array( 'Mailchimp', 'Klaviyo' ) as $name ) : ?>
						<a class="ecnl-tile<?php echo '' === $ext ? ' is-on' : ''; ?>" href="<?php echo esc_url( self::extension_url() ); ?>">
							<b><?php echo esc_html( $name ); ?></b>
							<span><?php esc_html_e( 'Through the Email Marketing extension.', 'wp-easycart' ); ?></span>
							<span class="ecac-pill <?php echo '' === $ext ? 'is-on' : ( 'activate' === $ext ? 'is-off' : 'is-plan' ); ?>"><?php echo esc_html( '' === $ext ? __( 'Its settings', 'wp-easycart' ) : ( 'activate' === $ext ? __( 'Installed, off', 'wp-easycart' ) : $this->plan_words( 'premium' ) ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
				<?php if ( ! $pro ) : ?>
					<div class="ecmk-lock"><span><?php esc_html_e( 'Connecting MailerLite, Kit or ActiveCampaign comes with Pro. Your sign-ups and your list work on every plan.', 'wp-easycart' ); ?></span><button type="button" class="ecv2-btn ecv2-btn-primary" onclick="<?php echo esc_attr( $onclick ); ?>"><?php echo esc_html( $this->pro_button_words() ); ?></button></div>
				<?php endif; ?>
			</section>
			<?php
		}

		/** What shoppers see ( the box, the popup ), and what the connected service gets. */
		public function render_preview() {
			$box   = self::on( 'ec_option_show_subscriber_feature' );
			$popup = self::on( 'ec_option_enable_newsletter_popup' );
			?>
			<div class="ecac-show ecmk-show ecnl-show">
				<span class="ecac-show-title"><?php esc_html_e( 'What shoppers see', 'wp-easycart' ); ?></span>
				<span class="ecmk-tick" data-nl-part="ec_option_show_subscriber_feature"<?php echo $box ? '' : ' hidden'; ?>><span class="ecac-box" aria-hidden="true"></span><?php echo esc_html( self::phrase( 'account_register', 'account_register_subscribe', __( 'Would you like to subscribe to our email list?', 'wp-easycart' ) ) ); ?></span>
				<span class="ecmk-popup" data-nl-part="ec_option_enable_newsletter_popup"<?php echo $popup ? '' : ' hidden'; ?>>
					<b><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_title', __( 'Newsletter Signup', 'wp-easycart' ) ) ); ?></b>
					<span><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_subtitle', __( 'Sign up now and never miss a thing!', 'wp-easycart' ) ) ); ?></span>
					<span class="ecmk-input"><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_name_placeholder', __( 'your name', 'wp-easycart' ) ) ); ?></span>
					<span class="ecmk-input"><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_email_placeholder', __( 'email address', 'wp-easycart' ) ) ); ?></span>
					<span class="ecmk-btn"><?php echo esc_html( self::phrase( 'ec_newsletter_popup', 'signup_form_button_text', __( 'SUBMIT', 'wp-easycart' ) ) ); ?></span>
				</span>
				<span class="ecpr-note" data-nl-none<?php echo ( $box || $popup ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Neither the box nor the popup is on.', 'wp-easycart' ); ?></span>
			</div>
			<?php
			/* 6.0.7: every service switched on with credentials; one that refuses them gets nothing, and says so. */
			foreach ( self::pro() ? self::SERVICES : array() as $id => $svc ) :
				$status = self::status( $id );
				if ( ! $status['on'] || 'off' === $status['state'] ) {
					continue;
				}
				$name = $svc['name'];
				?>
				<div class="ecac-show ecmk-show ecnl-show" data-nl-gets="<?php echo esc_attr( $id ); ?>" data-nl-state="<?php echo esc_attr( $status['state'] ); ?>">
					<?php /* translators: %s: email service, such as MailerLite */ ?>
					<span class="ecac-show-title"><?php echo esc_html( sprintf( __( 'What %s gets', 'wp-easycart' ), $name ) ); ?></span>
					<?php if ( 'failing' === $status['state'] ) : ?>
						<span class="ecnl-gets is-bad"><b><?php esc_html_e( 'Nothing at the moment', 'wp-easycart' ); ?></b><span><?php echo esc_html( $status['reason'] ); ?></span></span>
						<?php /* translators: %s: email service, such as MailerLite */ ?>
						<span class="ecpr-note"><?php echo esc_html( sprintf( __( 'Sign-ups since then are in your store but not in %s. Once it works again, Send your existing subscribers from its box.', 'wp-easycart' ), $name ) ); ?></span>
					<?php else : ?>
						<span class="ecnl-gets"><b><?php esc_html_e( 'A new subscriber', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Email, name and where they signed up, as soon as they say yes.', 'wp-easycart' ); ?></span></span>
						<?php if ( get_option( $svc['orders'] ) ) : ?>
							<span class="ecnl-gets"><b><?php esc_html_e( 'Each order', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'What was bought and the total, once it is paid.', 'wp-easycart' ); ?></span></span>
						<?php endif; ?>
						<?php if ( get_option( $svc['carts'] ) ) : ?>
							<span class="ecnl-gets"><b><?php esc_html_e( 'Abandoned carts', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'The items and a link back, for its own reminders.', 'wp-easycart' ); ?></span></span>
						<?php endif; ?>
						<?php if ( 'unchecked' === $status['state'] ) : ?>
							<span class="ecpr-note"><?php esc_html_e( 'Not checked yet: check the connection to be sure it arrives.', 'wp-easycart' ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_newsletter', array( __CLASS__, 'ajax' ) );
			foreach ( self::SERVICES as $svc ) {
				foreach ( $svc['keys'] as $keys ) {
					foreach ( (array) $keys as $key ) {
						add_action( 'update_option_' . $key, array( __CLASS__, 'keys_saved' ), 10, 3 );
						add_action( 'add_option_' . $key, array( __CLASS__, 'keys_added' ), 10, 2 );
					}
				}
			}
		}

		/** AJAX ecv2_setup_newsletter: do=set for a switch a card draws. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value = isset( $_POST['value'] ) && '1' === sanitize_key( wp_unslash( $_POST['value'] ) ) ? '1' : '0';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$keys = self::keys();
			if ( 'set' !== $do || ! isset( $keys[ $key ] ) ) {
				wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
			}
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( $keys[ $key ] );
			}
			$done = self::save_field( $keys[ $key ], $key, $value );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-newsletter' );
			}
			self::forget();
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			$out = array( 'message' => __( 'Saved.', 'wp-easycart' ) );
			if ( is_string( $done ) && '' !== $done ) {
				$out['warning'] = $done;
			}
			wp_send_json_success( $out );
		}
	}

	wp_easycart_admin_setup_newsletter::init();

endif;
