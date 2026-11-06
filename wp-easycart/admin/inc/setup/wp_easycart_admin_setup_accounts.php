<?php
/**
 * WP EasyCart Admin — Settings › Accounts as a Store setup page ( 6.0.7, Matt: "repeat this process for the accounts settings
 * mockup", then "Go ahead with recommendations"; mockup and D1–D8 https://claude.ai/artifact/WT8feo9MbTU6KevijqZRhv ).
 *
 * Every account choice drawn in one place, each beside what customers see: how customers get an account ( guest checkout and when
 * new customers choose a password, D1: declared on Settings › Checkout, Store setup › Checkout shows one line ), the create account
 * form ( its parts as chips beside a form that follows them, email confirmation with the accounts still waiting and Send the email
 * again, D3; the store's own alert, declared on Settings › Email, D2 ), My Account ( a menu that follows the switches; the print
 * receipt button, declared on Settings › Documents, D2 ), sign-in protection ( reCAPTCHA in three steps, the switch only after the
 * keys pass, D4; Checkout protection and the email lookup limits beside it ), members-only pages ( Limit Access: the first pages
 * with their problems, D5 ), customer roles ( read only, with counts, D6 ) and store accounts and WordPress ( WordPress User Sync only
 * for stores without it, D7; WordPress's personal data tools ). Each setting keeps its declaration ( search, sanitizing, history
 * labels ); this page writes through it ( save_field(), source setup-accounts ) and the frame draws it again in place. What no card
 * shows is drawn under Fine-tune by the settings engine.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_accounts' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_accounts extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'account';

		/** Settings this page draws that another page declares ( key => that page ). */
		const ELSEWHERE = array(
			'ec_option_allow_guest'           => 'checkout',
			'ec_option_subscription_password_after_purchase' => 'checkout',
			'ec_option_send_signup_email'     => 'email-setup',
			'ec_option_account_print_receipt' => 'documents',
		);

		/** The create account form's parts ( D8: each a chip ). */
		const PARTS = array(
			'ec_option_require_account_address',
			'ec_option_enable_user_notes',
			'ec_option_show_subscriber_feature',
			'ec_option_require_account_terms',
		);

		/** Every setting of the declared page a card draws; its others go under Fine-tune. */
		const DRAWN = array(
			'ec_option_require_account_terms',
			'ec_option_require_account_address',
			'ec_option_require_email_validation',
			'ec_option_enable_user_notes',
			'ec_option_show_subscriber_feature',
			'ec_option_show_account_subscriptions_link',
			'ec_option_recaptcha_site_key',
			'ec_option_recaptcha_secret_key',
			'ec_option_enable_recaptcha',
			'ec_option_enable_recaptcha_cart',
			'ec_option_page_access_paused',
		);

		/** Most pending accounts sent the confirmation again in one go. */
		const RESEND_MAX = 200;

		/** What this request already read: counts, roles, the limited pages ( forget() after a change ). */
		private static $cache = array();

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = array();
		}

		public function slug() {
			return 'accounts';
		}

		public function title() {
			return __( 'Accounts', 'wp-easycart' );
		}

		public function stage() {
			return 'how_buy';
		}

		public function order() {
			return 15;
		}

		public function icon() {
			return 'users';
		}

		/** No sidebar entry of its own: the settings list already has Accounts. */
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
			return __( 'How customers sign up and sign in, and what they can do from My Account.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function borrowed_keys() {
			return self::ELSEWHERE;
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

		/** The customer roles list. */
		public static function roles_url() {
			return admin_url( 'admin.php?page=wp-easycart-users&subpage=user-roles' );
		}

		/** The customers list. */
		public static function customers_url() {
			return admin_url( 'admin.php?page=wp-easycart-users&subpage=accounts' );
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( self::roles_url() ) . '">' . esc_html__( 'Customer roles', 'wp-easycart' ) . '</a>';
			echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( self::customers_url() ) . '">' . esc_html__( 'Customers', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/** What no card draws: the settings engine's own rows. */
		public function fine_tune() {
			$keys = array();
			$page = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
			if ( $page ) {
				foreach ( (array) $page['sections'] as $section ) {
					foreach ( (array) $section['fields'] as $key => $field ) {
						if ( ! in_array( $key, self::DRAWN, true ) && 'html' !== $field['type'] ) {
							$keys[] = $key;
						}
					}
				}
			}
			return array(
				'page'  => self::PAGE,
				'keys'  => $keys,
				'empty' => '',
			);
		}

		public function all_settings() {
			$out = array(
				array(
					'label' => __( 'Customers', 'wp-easycart' ),
					'url'   => self::customers_url(),
					'desc'  => __( 'Every account: orders, addresses, role and notes.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Customer roles', 'wp-easycart' ),
					'url'   => self::roles_url(),
					'desc'  => __( 'Add, rename or remove the groups customers belong to.', 'wp-easycart' ),
				),
			);
			if ( class_exists( 'wp_easycart_admin_page_access' ) ) {
				$out[] = array(
					'label' => __( 'Limit Access', 'wp-easycart' ),
					'url'   => wp_easycart_admin_page_access::screen_url(),
					'desc'  => __( 'Every page kept for members, and who can open each.', 'wp-easycart' ),
				);
			}
			$out[] = array(
				'label' => __( 'Checkout protection', 'wp-easycart' ),
				'url'   => $this->settings_url( 'checkout-protection' ),
				'desc'  => __( 'Card testing defence and the human check at checkout.', 'wp-easycart' ),
			);
			return $out;
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			/* Store details' and Products' cards, fields, chips and switches are this page's too. */
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_accounts_v2_js', $base . 'js/setup-accounts-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_accounts_v2_js',
				'ecac_vars',
				array(
					'done' => self::done_message(),
					'i18n' => array(
						'saved'    => __( 'Saved.', 'wp-easycart' ),
						'done'     => __( 'Done. Undo is under Recent changes.', 'wp-easycart' ),
						'loading'  => __( 'Loading the reCAPTCHA box…', 'wp-easycart' ),
						'checking' => __( 'Checking with Google…', 'wp-easycart' ),
						'expired'  => __( 'The box expired. Tick it again.', 'wp-easycart' ),
						'no_load'  => __( 'Google’s reCAPTCHA script could not load. Check your connection or any script blocker, then try again.', 'wp-easycart' ),
						'error'    => __( 'Something went wrong. Reload the page and try again.', 'wp-easycart' ),
						'unsaved'  => __( 'Save your keys first: the test uses the saved keys.', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- What the store is set to ---- */

		/** The declared pages' helpers ( loaded with each page ). */
		private static function declaration() {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( self::PAGE );
			}
		}

		/** The declared page a setting belongs to. */
		public static function page_of( $key ) {
			return isset( self::ELSEWHERE[ $key ] ) ? self::ELSEWHERE[ $key ] : self::PAGE;
		}

		/** Every setting this page writes ( key => its page ). */
		public static function keys() {
			$out = array_fill_keys( self::DRAWN, self::PAGE );
			return array_merge( $out, self::ELSEWHERE );
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			static $fields = array();
			if ( ! array_key_exists( $key, $fields ) ) {
				$field          = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( self::page_of( $key ), $key ) : null;
				$fields[ $key ] = $field ? array_merge( $field, array( 'key' => $key ) ) : null;
			}
			return $fields[ $key ];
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

		/** Whether the store sells a subscription. */
		private static function sells_subscriptions() {
			return class_exists( 'wp_easycart_admin_setup_payments' ) && method_exists( 'wp_easycart_admin_setup_payments', 'has_subscription_products' ) && wp_easycart_admin_setup_payments::has_subscription_products();
		}

		/** Whether customers can manage subscriptions and cards here: Stripe bills every subscription. */
		private static function stripe_ready() {
			return class_exists( 'wp_easycart_subscription_gateway' ) && wp_easycart_subscription_gateway::ready();
		}

		/**
		 * Accounts in the store ( staff left out ): how many, made in the last 30 days, waiting for their email confirmation and the
		 * oldest of those in days.
		 *
		 * @return array
		 */
		public static function counts() {
			if ( isset( self::$cache['counts'] ) ) {
				return self::$cache['counts'];
			}
			global $wpdb;
			$row    = $wpdb->get_row( "SELECT COUNT( user_id ) AS total, SUM( CASE WHEN date_created >= DATE_SUB( NOW(), INTERVAL 30 DAY ) THEN 1 ELSE 0 END ) AS recent, SUM( CASE WHEN user_level = 'pending' THEN 1 ELSE 0 END ) AS pending, MIN( CASE WHEN user_level = 'pending' THEN date_created ELSE NULL END ) AS oldest, NOW() AS now_at FROM ec_user WHERE user_level <> 'admin'" );
			$counts = array(
				'total'   => $row ? (int) $row->total : 0,
				'recent'  => $row ? (int) $row->recent : 0,
				'pending' => $row ? (int) $row->pending : 0,
				'oldest'  => ( $row && $row->oldest ) ? max( 0, (int) floor( ( strtotime( $row->now_at ) - strtotime( $row->oldest ) ) / DAY_IN_SECONDS ) ) : 0,
			);
			self::$cache['counts'] = $counts;
			return $counts;
		}

		/**
		 * The store's customer roles ( staff left out ) with how many accounts each holds, in the order they were made.
		 *
		 * @return array[] label, count, first ( new accounts start here )
		 */
		public static function roles() {
			if ( isset( self::$cache['roles'] ) ) {
				return self::$cache['roles'];
			}
			global $wpdb;
			$labels = $wpdb->get_col( "SELECT role_label FROM ec_role WHERE role_label <> 'admin' ORDER BY role_id ASC" );
			$counts = array();
			foreach ( (array) $wpdb->get_results( 'SELECT user_level, COUNT( user_id ) AS n FROM ec_user GROUP BY user_level' ) as $row ) {
				$name            = strtolower( trim( (string) $row->user_level ) );
				$counts[ $name ] = ( isset( $counts[ $name ] ) ? $counts[ $name ] : 0 ) + (int) $row->n;
			}
			$roles = array();
			foreach ( (array) $labels as $label ) {
				$name    = strtolower( trim( (string) $label ) );
				$roles[] = array(
					'label' => (string) $label,
					'count' => isset( $counts[ $name ] ) ? $counts[ $name ] : 0,
					'first' => 'shopper' === $name,
				);
			}
			self::$cache['roles'] = $roles;
			return $roles;
		}

		/**
		 * What always needs an account: downloads and subscriptions on the store ( the first few by name ) and the limited pages.
		 *
		 * @return array items ( name, kind ), more, total
		 */
		public static function need_account() {
			if ( isset( self::$cache['need'] ) ) {
				return self::$cache['need'];
			}
			global $wpdb;
			$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
			$where  = 'activate_in_store = 1 AND ( is_download = 1 OR is_subscription_item = 1 )' . $drafts;
			$total  = (int) $wpdb->get_var( 'SELECT COUNT( product_id ) FROM ec_product WHERE ' . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
			$rows   = $total ? $wpdb->get_results( 'SELECT title, is_download, is_subscription_item FROM ec_product WHERE ' . $where . ' ORDER BY is_subscription_item DESC, product_id DESC LIMIT 4' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
			$items  = array();
			foreach ( (array) $rows as $row ) {
				$items[] = array(
					'name' => wp_strip_all_tags( (string) $row->title ),
					'kind' => $row->is_subscription_item ? __( 'subscription', 'wp-easycart' ) : __( 'download', 'wp-easycart' ),
				);
			}
			$pages = self::limited();
			if ( $pages['total'] > 0 && count( $items ) < 4 ) {
				foreach ( array_slice( $pages['rows'], 0, 4 - count( $items ) ) as $page ) {
					$items[] = array(
						'name' => $page['title'],
						'kind' => __( 'members only', 'wp-easycart' ),
					);
				}
			}
			$all  = $total + $pages['total'];
			$need = array(
				'items'    => $items,
				'more'     => max( 0, $all - count( $items ) ),
				'total'    => $all,
				'products' => $total,
			);
			self::$cache['need'] = $need;
			return $need;
		}

		/**
		 * The limited pages ( Limit Access, D5 ): the first few with who can open each and their state, how many there are and how
		 * many have a problem.
		 *
		 * @return array rows ( id, title, who, status ), total, problems
		 */
		public static function limited() {
			if ( isset( self::$cache['limited'] ) ) {
				return self::$cache['limited'];
			}
			$limited = array(
				'rows'     => array(),
				'total'    => 0,
				'problems' => 0,
			);
			if ( ! class_exists( 'wp_easycart_page_access' ) ) {
				return $limited;
			}
			$ids              = wp_easycart_page_access::limited_post_ids();
			$limited['total'] = count( $ids );
			foreach ( $ids as $i => $id ) {
				$rule   = wp_easycart_page_access::rule( $id );
				$status = wp_easycart_page_access::status( $id, $rule );
				if ( 'problem' === $status ) {
					++$limited['problems'];
				}
				if ( $i < 5 || 'problem' === $status ) {
					$title             = get_the_title( $id );
					$limited['rows'][] = array(
						'id'     => (int) $id,
						'title'  => '' !== trim( (string) $title ) ? wp_strip_all_tags( $title ) : __( '( no title )', 'wp-easycart' ),
						'who'    => wp_easycart_page_access::who_text( $rule ),
						'status' => $status,
					);
				}
				if ( $i > 200 ) {
					break;
				}
			}
			usort(
				$limited['rows'],
				function ( $a, $b ) {
					return ( 'problem' === $b['status'] ) - ( 'problem' === $a['status'] );
				}
			);
			$limited['rows'] = array_slice( $limited['rows'], 0, 5 );
			self::$cache['limited'] = $limited;
			return $limited;
		}

		/** reCAPTCHA where it stands: off | missing | untested | changed | on, with the test row's words. */
		public static function captcha() {
			$status  = class_exists( 'wp_easycart_admin_recaptcha' ) ? wp_easycart_admin_recaptcha::status() : array(
				'state'    => 'missing',
				'text'     => '',
				'can_test' => false,
				'site_key' => '',
			);
			$on      = (bool) get_option( 'ec_option_enable_recaptcha' );
			$passed  = in_array( $status['state'], array( 'tested', 'existing' ), true );
			$current = $on && $passed ? 'on' : ( 'changed' === $status['state'] ? 'changed' : $status['state'] );
			return array_merge(
				$status,
				array(
					'now'    => $current,
					'passed' => $passed,
					'secret' => '' !== trim( (string) get_option( 'ec_option_recaptcha_secret_key' ) ),
				)
			);
		}

		/** The terms page as checkout links it ( '' url = none ). */
		private static function terms_page() {
			$pages = class_exists( 'wp_easycart_checkout_policies' ) ? wp_easycart_checkout_policies::pages() : array();
			return isset( $pages['terms'] ) ? $pages['terms'] : array(
				'url'     => '',
				'status'  => '',
				'post_id' => 0,
			);
		}

		/** A product for the example: the first download, else the first subscription ( '' none ). */
		private static function example() {
			foreach ( self::need_account()['items'] as $item ) {
				if ( __( 'members only', 'wp-easycart' ) !== $item['kind'] ) {
					return $item;
				}
			}
			return array(
				'name' => '',
				'kind' => '',
			);
		}

		/* ---- Overview, Worth a look ---- */

		public function summary() {
			if ( ! $this->has_page() ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => null,
				);
			}
			self::declaration();
			$counts = self::counts();
			$need   = self::need_account();
			if ( self::on( 'ec_option_allow_guest' ) ) {
				$sentence = $need['total'] > 0
					/* translators: %s: number of products and pages */
					? sprintf( _n( 'Customers can buy as guests; %s thing you sell needs an account.', 'Customers can buy as guests; %s things you sell need an account.', $need['total'], 'wp-easycart' ), number_format_i18n( $need['total'] ) )
					: __( 'Customers can buy as guests.', 'wp-easycart' );
			} else {
				$sentence = __( 'Every order makes an account.', 'wp-easycart' );
			}
			$lines = array();
			if ( $counts['total'] > 0 ) {
				/* translators: 1: number of accounts, 2: number made in the last 30 days */
				$lines[] = sprintf( _n( '%1$s customer has an account, %2$s joined in the last 30 days.', '%1$s customers have an account, %2$s joined in the last 30 days.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ), number_format_i18n( $counts['recent'] ) );
			}
			$bad = false;
			foreach ( $this->worth() as $item ) {
				$bad = $bad || 'bad' === $item['tone'];
			}
			return array(
				'status'   => $bad ? 'attention' : 'ready',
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
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_accounts_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-accounts-fix-' . $fix );
		}

		/** This page with a setting pointed out. */
		private function point_url( $key ) {
			return add_query_arg( 'highlight', rawurlencode( $key ), $this->url() );
		}

		public function worth() {
			if ( ! $this->has_page() ) {
				return array();
			}
			self::declaration();
			$items   = array();
			$limited = self::limited();
			if ( $limited['total'] > 0 && self::on( 'ec_option_page_access_paused' ) ) {
				$items[] = array(
					'id'        => 'accounts_access_paused',
					'signature' => (string) $limited['total'],
					'tone'      => 'bad',
					'title'     => __( 'Every members-only page is open to everyone', 'wp-easycart' ),
					/* translators: %s: number of pages */
					'text'      => sprintf( _n( 'Limit Access is paused, so your %s limited page shows to anyone.', 'Limit Access is paused, so your %s limited pages show to anyone.', $limited['total'], 'wp-easycart' ), number_format_i18n( $limited['total'] ) ),
					'fix_label' => __( 'Resume the rules', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'resume' ),
				);
			}
			if ( $limited['problems'] > 0 && class_exists( 'wp_easycart_admin_page_access' ) ) {
				$items[] = array(
					'id'        => 'accounts_access_problems',
					'signature' => (string) $limited['problems'],
					'tone'      => 'bad',
					/* translators: %s: number of pages */
					'title'     => sprintf( _n( '%s members-only page has a problem', '%s members-only pages have a problem', $limited['problems'], 'wp-easycart' ), number_format_i18n( $limited['problems'] ) ),
					'text'      => __( 'A page sends visitors somewhere they can’t go, or isn’t published. Each one says what to change.', 'wp-easycart' ),
					'fix_label' => __( 'See the problems', 'wp-easycart' ),
					'fix_url'   => wp_easycart_admin_page_access::screen_url( array( 'status' => 'problem' ) ),
				);
			}
			$counts = self::counts();
			if ( $counts['pending'] > 0 && self::on( 'ec_option_require_email_validation' ) ) {
				$items[] = array(
					'id'        => 'accounts_unconfirmed',
					'signature' => (string) $counts['pending'],
					'tone'      => 'warn',
					/* translators: %s: number of accounts */
					'title'     => sprintf( _n( '%s account never confirmed its email', '%s accounts never confirmed their email', $counts['pending'], 'wp-easycart' ), number_format_i18n( $counts['pending'] ) ),
					'text'      => $counts['oldest'] > 0
						/* translators: %s: number of days */
						? sprintf( _n( 'They can’t sign in or buy until they click the link. The oldest is %s day old.', 'They can’t sign in or buy until they click the link. The oldest is %s days old.', $counts['oldest'], 'wp-easycart' ), number_format_i18n( $counts['oldest'] ) )
						: __( 'They can’t sign in or buy until they click the link.', 'wp-easycart' ),
					'fix_label' => __( 'Send the email again', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'resend' ),
				);
			}
			if ( self::sells_subscriptions() && self::stripe_ready() && ! self::on( 'ec_option_show_account_subscriptions_link' ) ) {
				$items[] = array(
					'id'        => 'accounts_manage_off',
					'signature' => '0',
					'tone'      => 'warn',
					'title'     => __( 'Subscribers can’t manage their subscription', 'wp-easycart' ),
					'text'      => __( 'Changing plan, updating a card and cancelling all mean an email to you.', 'wp-easycart' ),
					'fix_label' => __( 'Let them manage it', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'manage' ),
				);
			}
			$captcha = self::captcha();
			if ( 'changed' === $captcha['now'] ) {
				$items[] = array(
					'id'        => 'accounts_captcha_changed',
					'signature' => md5( (string) $captcha['site_key'] ),
					'tone'      => 'bad',
					'title'     => __( 'reCAPTCHA is off: your keys changed', 'wp-easycart' ),
					'text'      => __( 'Sign in and Create account have no human check until the new keys pass a test.', 'wp-easycart' ),
					'fix_label' => __( 'Test them', 'wp-easycart' ),
					'fix_url'   => $this->point_url( 'ec_option_enable_recaptcha' ),
				);
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A card's heading: icon, title, one line, and an action beside it. */
		private function card_head( $id, $icon, $title, $line, $action = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head' . ( '' !== $action ? ' ecsd2-head-flat' : '' ) . '"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the action is escaped by its caller.
		}

		/**
		 * A labelled switch that writes one setting.
		 *
		 * @param string $key      Option.
		 * @param string $label    Words.
		 * @param string $tip      One line under it ( '' none ).
		 * @param string $disabled Why it can't change now ( '' it can ).
		 */
		private function switch_row( $key, $label, $tip = '', $disabled = '' ) {
			$on = self::on( $key );
			$id = 'ac_sw_' . $key;
			echo '<div class="ecpr-sw' . ( '' !== $disabled ? ' is-locked' : '' ) . '" data-ac-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . ( '' !== $disabled ? ' is-disabled' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ac-switch="' . esc_attr( $key ) . '" aria-describedby="' . esc_attr( $id . '_tip' ) . '"' . checked( $on, true, false ) . disabled( '' !== $disabled, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( '' !== $disabled ? $disabled : $tip ) . '</span>';
			echo '</span></div>';
		}

		/** A chip that adds or removes one part ( aria-pressed ). */
		private function chip( $key, $label ) {
			$on = self::on( $key );
			echo '<button type="button" class="ecpr-chip' . ( $on ? ' is-on' : '' ) . '" id="ac_chip_' . esc_attr( $key ) . '" data-ac-chip="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"><span class="ecpr-chip-mark" aria-hidden="true"></span>' . esc_html( $label ) . '</button>';
		}

		/**
		 * A row of choice buttons for one setting ( Store details' look ).
		 *
		 * @param string $key     Option.
		 * @param array  $options value => words.
		 * @param string $current The value now.
		 * @param string $label   The group's name ( an id of a heading ).
		 */
		private function seg( $key, $options, $current, $label ) {
			echo '<div class="ecsd2-seg" role="group" aria-labelledby="' . esc_attr( $label ) . '">';
			$i = 0;
			foreach ( $options as $value => $text ) {
				$on = (string) $value === (string) $current;
				++$i;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-ac-set="' . esc_attr( $key ) . '" data-ac-value="' . esc_attr( (string) $value ) . '" id="ac_' . esc_attr( $key . '_' . $i ) . '">' . esc_html( $text ) . '</button>';
			}
			echo '</div>';
		}

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/* ---- The page ---- */

		public function render_page() {
			self::declaration();
			echo '<div class="ecsd2 ecpr ecac">';
			$this->print_how();
			$this->print_form();
			$this->print_my_account();
			echo '<div class="ecsd2-grid">';
			$this->print_protection();
			$this->print_members();
			echo '</div><div class="ecsd2-grid">';
			$this->print_roles();
			$this->print_wordpress();
			echo '</div></div>';
		}

		/** 1 How customers get an account ( D1 ): guest checkout, what always needs an account, when a password is chosen; the steps. */
		private function print_how() {
			$guest   = self::on( 'ec_option_allow_guest' ) ? '1' : '0';
			$after   = self::on( 'ec_option_subscription_password_after_purchase' ) ? '1' : '0';
			$need    = self::need_account();
			$example = self::example();
			$thing   = '' !== $example['name'] ? $example['name'] : __( 'a download', 'wp-easycart' );
			$steps   = array(
				'0' => array( array( __( 'Email', 'wp-easycart' ), '' ), array( __( 'Choose a password', 'wp-easycart' ), 'key' ), array( __( 'Address', 'wp-easycart' ), '' ), array( __( 'Pay', 'wp-easycart' ), '' ), array( __( 'Gets what they bought', 'wp-easycart' ), 'done' ) ),
				'1' => array( array( __( 'Email', 'wp-easycart' ), '' ), array( __( 'Address', 'wp-easycart' ), '' ), array( __( 'Pay', 'wp-easycart' ), '' ), array( __( 'Choose a password, on the thank-you page', 'wp-easycart' ), 'key' ), array( __( 'Gets what they bought', 'wp-easycart' ), 'done' ) ),
			);
			?>
			<section class="ecsd2-card" id="ac_how" aria-labelledby="ac_how_title" data-ac-key="ec_option_allow_guest">
				<?php $this->card_head( 'ac_how', 'user-plus', __( 'How customers get an account', 'wp-easycart' ), __( 'Checkout asks for an account only when the order needs one, unless you ask for it every time.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="ac_guest_q"><?php esc_html_e( 'Can customers buy without an account?', 'wp-easycart' ); ?></span>
							<?php
							$this->seg(
								'ec_option_allow_guest',
								array(
									'1' => __( 'Yes, as guests', 'wp-easycart' ),
									'0' => __( 'No, every order makes an account', 'wp-easycart' ),
								),
								$guest,
								'ac_guest_q'
							);
							?>
						</div>
						<?php if ( $need['total'] > 0 ) : ?>
							<div class="ecac-need">
								<b><?php esc_html_e( 'These always need an account, whatever you pick', 'wp-easycart' ); ?></b>
								<ul class="ecac-tags">
									<?php foreach ( $need['items'] as $item ) : ?>
										<li><?php echo esc_html( $item['name'] . ' · ' . $item['kind'] ); ?></li>
									<?php endforeach; ?>
									<?php if ( $need['more'] > 0 ) : ?>
										<?php /* translators: %s: number of products and pages */ ?>
										<li class="is-more"><?php echo esc_html( sprintf( __( 'and %s more', 'wp-easycart' ), number_format_i18n( $need['more'] ) ) ); ?></li>
									<?php endif; ?>
								</ul>
								<span class="ecpr-note"><?php esc_html_e( 'The customer needs somewhere to come back to: their file, their subscription, their page.', 'wp-easycart' ); ?></span>
							</div>
						<?php endif; ?>
						<div class="ecpr-group" data-ac-key="ec_option_subscription_password_after_purchase">
							<span class="ecsd2-label" id="ac_pw_q"><?php esc_html_e( 'When do new customers choose a password?', 'wp-easycart' ); ?></span>
							<?php
							$this->seg(
								'ec_option_subscription_password_after_purchase',
								array(
									'0' => __( 'Before paying', 'wp-easycart' ),
									'1' => __( 'After paying', 'wp-easycart' ),
								),
								$after,
								'ac_pw_q'
							);
							?>
							<p class="ecpr-note" data-ac-when="ec_option_subscription_password_after_purchase=0"<?php echo '0' === $after ? '' : ' hidden'; ?>><?php esc_html_e( 'They choose it with their email, so the account is ready before they pay.', 'wp-easycart' ); ?></p>
							<p class="ecpr-note" data-ac-when="ec_option_subscription_password_after_purchase=1"<?php echo '1' === $after ? '' : ' hidden'; ?>><?php esc_html_e( 'Quicker: nothing stands between them and paying. The thank-you page asks for a password; one they skip can be set later with Forgot your password.', 'wp-easycart' ); ?></p>
						</div>
					</div>
					<div class="ecac-col ecac-show" aria-label="<?php esc_attr_e( 'What a new customer does', 'wp-easycart' ); ?>">
						<?php /* translators: %s: a product's name */ ?>
						<span class="ecac-show-title"><?php echo esc_html( sprintf( __( 'A new customer buys %s', 'wp-easycart' ), $thing ) ); ?></span>
						<?php foreach ( $steps as $value => $list ) : ?>
							<ol class="ecac-flow" data-ac-when="ec_option_subscription_password_after_purchase=<?php echo esc_attr( $value ); ?>"<?php echo (string) $value === $after ? '' : ' hidden'; ?>>
								<?php foreach ( $list as $step ) : ?>
									<li class="<?php echo esc_attr( '' !== $step[1] ? 'is-' . $step[1] : '' ); ?>"><?php echo esc_html( $step[0] ); ?></li>
								<?php endforeach; ?>
							</ol>
						<?php endforeach; ?>
						<p class="ecpr-note" data-ac-when="ec_option_allow_guest=1"<?php echo '1' === $guest ? '' : ' hidden'; ?>><?php esc_html_e( 'A guest buying anything else skips the account: Email › Address › Pay. Guests find their orders later with Find your order ( order number and email ).', 'wp-easycart' ); ?></p>
						<p class="ecpr-note" data-ac-when="ec_option_allow_guest=0"<?php echo '0' === $guest ? '' : ' hidden'; ?>><?php esc_html_e( 'Every order goes this way.', 'wp-easycart' ); ?></p>
						<p class="ecpr-note"><?php esc_html_e( 'Signing in with a code sent by email, instead of a password, isn’t in WP EasyCart yet.', 'wp-easycart' ); ?></p>
					</div>
				</div>
			</section>
			<?php
		}

		/** 2 The create account form ( D8 ): a form that follows its parts, the parts as chips, email confirmation and the store's alert ( D2, D3 ). */
		private function print_form() {
			$counts   = self::counts();
			$confirm  = self::on( 'ec_option_require_email_validation' );
			$terms    = self::terms_page();
			$captcha  = self::captcha();
			$language = admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' );
			$parts    = array(
				'ec_option_require_account_address' => __( 'Billing address', 'wp-easycart' ),
				'ec_option_enable_user_notes'       => __( 'Notes box', 'wp-easycart' ),
				'ec_option_show_subscriber_feature' => __( 'Newsletter box', 'wp-easycart' ),
				'ec_option_require_account_terms'   => __( 'Terms box', 'wp-easycart' ),
			);
			$words    = function_exists( 'wp_easycart_language' ) ? wp_strip_all_tags( (string) wp_easycart_language()->get_text( 'account_register', 'account_register_agree_terms' ) ) : '';
			?>
			<section class="ecsd2-card" id="ac_form" aria-labelledby="ac_form_title" data-ac-key="ec_option_require_account_terms">
				<?php $this->card_head( 'ac_form', 'file-text', __( 'Create account form', 'wp-easycart' ), __( 'Click a part to add or remove it. The form beside changes as you go; checkout’s Create account follows it.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col ecac-show ecac-form" aria-hidden="true">
						<span class="ecac-form-title"><?php esc_html_e( 'Create an account', 'wp-easycart' ); ?></span>
						<span class="ecac-two"><span class="ecac-field"><i><?php esc_html_e( 'First name', 'wp-easycart' ); ?></i><span></span></span><span class="ecac-field"><i><?php esc_html_e( 'Last name', 'wp-easycart' ); ?></i><span></span></span></span>
						<span class="ecac-field"><i><?php esc_html_e( 'Email', 'wp-easycart' ); ?></i><span></span></span>
						<span class="ecac-field"><i><?php esc_html_e( 'Password', 'wp-easycart' ); ?></i><span class="is-pw"><?php esc_html_e( 'Show', 'wp-easycart' ); ?></span></span>
						<span class="ecac-field" data-ac-part="ec_option_require_account_address"<?php echo self::on( 'ec_option_require_account_address' ) ? '' : ' hidden'; ?>><i><?php esc_html_e( 'Billing address', 'wp-easycart' ); ?></i><span></span><span class="ecac-three"><span></span><span></span><span></span></span></span>
						<span class="ecac-field" data-ac-part="ec_option_enable_user_notes"<?php echo self::on( 'ec_option_enable_user_notes' ) ? '' : ' hidden'; ?>><i><?php esc_html_e( 'Notes for the store', 'wp-easycart' ); ?></i><span class="is-tall"></span></span>
						<span class="ecac-tick" data-ac-part="ec_option_show_subscriber_feature"<?php echo self::on( 'ec_option_show_subscriber_feature' ) ? '' : ' hidden'; ?>><span class="ecac-box"></span><?php esc_html_e( 'Send me news and offers', 'wp-easycart' ); ?></span>
						<span class="ecac-tick" data-ac-part="ec_option_require_account_terms"<?php echo self::on( 'ec_option_require_account_terms' ) ? '' : ' hidden'; ?>><span class="ecac-box"></span><?php echo esc_html( '' !== $words ? $words : __( 'I agree to the terms', 'wp-easycart' ) ); ?></span>
						<?php if ( 'on' === $captcha['now'] ) : ?>
							<span class="ecac-robot"><span class="ecac-box"></span><?php esc_html_e( 'I’m not a robot', 'wp-easycart' ); ?></span>
						<?php endif; ?>
						<span class="ecac-demo-btn"><?php esc_html_e( 'Create account', 'wp-easycart' ); ?></span>
					</div>
					<div class="ecac-col">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="ac_parts_label"><?php esc_html_e( 'What the form asks for', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="ac_parts_label">
								<span class="ecac-always"><?php esc_html_e( 'Name, email and password · always', 'wp-easycart' ); ?></span>
								<?php
								foreach ( $parts as $key => $label ) {
									$this->chip( $key, $label );
								}
								?>
							</div>
							<p class="ecpr-note" data-ac-when="ec_option_require_account_terms=1"<?php echo self::on( 'ec_option_require_account_terms' ) ? '' : ' hidden'; ?>>
								<?php esc_html_e( 'The terms box’s words come from your store’s wording ( Account, Register, Agree Terms Text ).', 'wp-easycart' ); ?>
								<a class="ecsd2-link" href="<?php echo esc_url( $language ); ?>"><?php esc_html_e( 'Change the words', 'wp-easycart' ); ?></a>
								<?php if ( '' === $terms['url'] ) : ?>
									<br /><?php esc_html_e( 'Your store has no terms page yet.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ) . '#ecsu_step_policies' ); ?>"><?php esc_html_e( 'Draft one', 'wp-easycart' ); ?></a>
								<?php endif; ?>
							</p>
						</div>
						<div class="ecpr-group">
							<?php
							$waiting = $confirm && $counts['pending'] > 0
								/* translators: %s: number of accounts */
								? ' ' . sprintf( _n( '%s is waiting now.', '%s are waiting now.', $counts['pending'], 'wp-easycart' ), number_format_i18n( $counts['pending'] ) )
								: '';
							$this->switch_row(
								'ec_option_require_email_validation',
								__( 'New accounts confirm their email first', 'wp-easycart' ),
								$confirm ? __( 'They get a link and can’t sign in or buy until they click it.', 'wp-easycart' ) . $waiting : __( 'Accounts work as soon as they’re made.', 'wp-easycart' )
							);
							$this->switch_row( 'ec_option_send_signup_email', __( 'Email me when someone makes an account', 'wp-easycart' ), __( 'Sent to your store’s notification addresses. Kept with the other emails in Emails & documents.', 'wp-easycart' ) );
							?>
						</div>
					</div>
				</div>
			</section>
			<?php
		}

		/** 3 My Account: a menu that follows the switches; the print receipt button ( D2 ); the pages that appear by themselves. */
		private function print_my_account() {
			$manage    = self::on( 'ec_option_show_account_subscriptions_link' );
			$print     = self::on( 'ec_option_account_print_receipt' );
			$stripe    = self::stripe_ready();
			$downloads = class_exists( 'wp_easycart_account_lists' ) && method_exists( 'wp_easycart_account_lists', 'store_sells_downloads' ) ? wp_easycart_account_lists::store_sells_downloads() : false;
			$menu      = array(
				array( __( 'Dashboard', 'wp-easycart' ), 'is-current', '' ),
				array( __( 'Orders', 'wp-easycart' ), '', '' ),
			);
			if ( $downloads ) {
				$menu[] = array( __( 'Downloads', 'wp-easycart' ), '', '' );
			}
			$menu[] = array( __( 'Subscriptions', 'wp-easycart' ), '', 'ec_option_show_account_subscriptions_link' );
			if ( $stripe ) {
				$menu[] = array( __( 'Payment methods', 'wp-easycart' ), '', 'ec_option_show_account_subscriptions_link' );
			}
			foreach ( array( __( 'Billing address', 'wp-easycart' ), __( 'Shipping address', 'wp-easycart' ), __( 'Basic information', 'wp-easycart' ), __( 'Change password', 'wp-easycart' ) ) as $item ) {
				$menu[] = array( $item, '', '' );
			}
			$menu[] = array( __( 'Sign out', 'wp-easycart' ), 'is-out', '' );
			$notes  = $this->settings_url( 'documents' );
			$notes  = '' !== $notes ? $notes . '#ecst-sec-buyer-notes' : '';
			if ( $stripe ) {
				$tip = self::sells_subscriptions() ? __( 'Adds Subscriptions and Payment methods: change plan, update the card or cancel.', 'wp-easycart' ) : __( 'Adds Subscriptions and Payment methods once you sell a subscription.', 'wp-easycart' );
			} else {
				$tip = __( 'Adds Subscriptions to the menu. Subscriptions are billed through Stripe, so connect Stripe to sell them.', 'wp-easycart' );
			}
			?>
			<section class="ecsd2-card" id="ac_my" aria-labelledby="ac_my_title" data-ac-key="ec_option_show_account_subscriptions_link">
				<?php $this->card_head( 'ac_my', 'layout', __( 'My Account', 'wp-easycart' ), __( 'What a signed-in customer sees. Pages appear by themselves when there is something to show.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col ecac-show ecac-my" aria-hidden="true">
						<span class="ecac-menu">
							<?php foreach ( $menu as $item ) : ?>
								<span class="<?php echo esc_attr( $item[1] ); ?>"<?php echo '' !== $item[2] ? ' data-ac-part="' . esc_attr( $item[2] ) . '"' . ( self::on( $item[2] ) ? '' : ' hidden' ) : ''; ?>><?php echo esc_html( $item[0] ); ?></span>
							<?php endforeach; ?>
						</span>
						<span class="ecac-my-main">
							<b><?php esc_html_e( 'Welcome back, Jordan', 'wp-easycart' ); ?></b>
							<span class="ecac-order">
								<span class="ecac-order-top"><b><?php esc_html_e( 'Order #1042', 'wp-easycart' ); ?></b><?php echo self::pill( 'on', __( 'Shipped', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?></span>
								<span class="ecac-order-btns"><span><?php esc_html_e( 'View order', 'wp-easycart' ); ?></span><span data-ac-part="ec_option_account_print_receipt"<?php echo $print ? '' : ' hidden'; ?>><?php esc_html_e( 'Print receipt', 'wp-easycart' ); ?></span></span>
							</span>
							<span class="ecac-order" data-ac-part="ec_option_show_account_subscriptions_link"<?php echo $manage ? '' : ' hidden'; ?>>
								<span class="ecac-order-top"><b><?php esc_html_e( 'Monthly plan', 'wp-easycart' ); ?></b><span class="ecac-order-btns"><span><?php esc_html_e( 'Manage', 'wp-easycart' ); ?></span></span></span>
							</span>
						</span>
					</div>
					<div class="ecac-col">
						<div class="ecpr-group">
							<?php
							$this->switch_row( 'ec_option_show_account_subscriptions_link', __( 'Customers manage their subscriptions and saved cards', 'wp-easycart' ), $tip );
							$this->switch_row( 'ec_option_account_print_receipt', __( 'Print receipt button', 'wp-easycart' ), __( 'On each order, for customers who need a paper copy.', 'wp-easycart' ) );
							?>
						</div>
						<div class="ecac-need">
							<b><?php esc_html_e( 'Shown by themselves', 'wp-easycart' ); ?></b>
							<span><strong><?php esc_html_e( 'Downloads', 'wp-easycart' ); ?></strong> · <?php echo $downloads ? esc_html__( 'you sell a download', 'wp-easycart' ) : esc_html__( 'once you sell a download, or the customer has one', 'wp-easycart' ); ?></span>
							<span><strong><?php esc_html_e( 'Pages you can open', 'wp-easycart' ); ?></strong> · <?php esc_html_e( 'for customers a members-only page lets in', 'wp-easycart' ); ?></span>
							<span><strong><?php esc_html_e( 'Find your order', 'wp-easycart' ); ?></strong> · <?php esc_html_e( 'for guests, under the sign-in form', 'wp-easycart' ); ?></span>
						</div>
						<?php if ( '' !== $notes ) : ?>
							<a class="ecsd2-link" href="<?php echo esc_url( $notes ); ?>"><?php esc_html_e( 'Notes customers see on every order ( Notes for buyers )', 'wp-easycart' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</section>
			<?php
		}

		/** 4 Sign-in protection ( D4 ): which check guards which form; reCAPTCHA in three steps, the switch only after the keys pass. */
		private function print_protection() {
			$captcha = self::captcha();
			$words   = array(
				'on'       => array( 'on', __( 'On', 'wp-easycart' ) ),
				'changed'  => array( 'bad', __( 'Off for now', 'wp-easycart' ) ),
				'untested' => array( 'warn', __( 'Keys not tested', 'wp-easycart' ) ),
				'tested'   => array( 'warn', __( 'Ready to switch on', 'wp-easycart' ) ),
				'existing' => array( 'warn', __( 'Ready to switch on', 'wp-easycart' ) ),
				'missing'  => array( 'off', __( 'Off', 'wp-easycart' ) ),
			);
			$chip    = isset( $words[ $captcha['now'] ] ) ? $words[ $captcha['now'] ] : $words['missing'];
			$open    = in_array( $captcha['now'], array( 'untested', 'changed', 'tested', 'existing' ), true );
			$guard   = class_exists( 'wp_easycart_checkout_guard' ) ? wp_easycart_checkout_guard::settings() : array( 'level' => 'standard' );
			$levels  = array(
				'off'      => array( 'off', __( 'Off', 'wp-easycart' ) ),
				'standard' => array( 'on', __( 'On · Standard', 'wp-easycart' ) ),
				'strict'   => array( 'on', __( 'On · Strict', 'wp-easycart' ) ),
			);
			$level   = isset( $levels[ $guard['level'] ] ) ? $levels[ $guard['level'] ] : array( 'on', __( 'On', 'wp-easycart' ) );
			?>
			<section class="ecsd2-card" id="ac_protect" aria-labelledby="ac_protect_title" data-ac-key="ec_option_enable_recaptcha">
				<?php $this->card_head( 'ac_protect', 'shield', __( 'Sign-in protection', 'wp-easycart' ), __( 'Which check guards which form.', 'wp-easycart' ) ); ?>
				<ul class="ecac-list">
					<li class="ecac-captcha">
						<span class="ecac-list-text"><b><?php esc_html_e( 'Sign in, Create account, Forgotten password', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Google reCAPTCHA v2', 'wp-easycart' ); ?></span></span>
						<?php echo self::pill( $chip[0], $chip[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?>
						<details class="ecac-steps-wrap" id="ac_captcha_setup" data-ac-keep<?php echo $open ? ' open' : ''; ?>>
							<summary class="ecv2-btn ecv2-btn-sm"><?php echo 'on' === $captcha['now'] ? esc_html__( 'Change keys', 'wp-easycart' ) : esc_html__( 'Set it up', 'wp-easycart' ); ?></summary>
							<ol class="ecac-steps">
								<li class="<?php echo $captcha['can_test'] ? 'is-done' : 'is-now'; ?>">
									<b><?php esc_html_e( 'Add your keys', 'wp-easycart' ); ?></b>
									<span class="ecpr-note"><?php esc_html_e( 'A v2 “I’m not a robot” key from Google’s reCAPTCHA console, listing this site’s domain.', 'wp-easycart' ); ?></span>
									<span class="ecsd2-two">
										<label class="ecsd2-field" data-ac-key="ec_option_recaptcha_site_key"><span class="ecsd2-label"><?php esc_html_e( 'Site key', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" id="ac_recaptcha_site" value="<?php echo esc_attr( $captcha['site_key'] ); ?>" placeholder="6Lc…" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" /></label>
										<?php echo self::secret_field( 'ac_recaptcha_secret', ! empty( $captcha['secret'] ), __( 'Secret key', 'wp-easycart' ), ' data-ac-key="ec_option_recaptcha_secret_key"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- secret_field() escapes. ?>
									</span>
									<span><button type="button" class="ecv2-btn ecv2-btn-sm<?php echo $captcha['can_test'] ? '' : ' ecv2-btn-primary'; ?>" id="ac_recaptcha_save" data-ac-do="keys"><?php esc_html_e( 'Save keys', 'wp-easycart' ); ?></button></span>
								</li>
								<li class="<?php echo $captcha['passed'] ? 'is-done' : ( $captcha['can_test'] ? 'is-now' : '' ); ?>">
									<b><?php esc_html_e( 'Tick the box to test', 'wp-easycart' ); ?></b>
									<span class="ecpr-note" id="ac_recaptcha_status"><?php echo esc_html( $captcha['text'] ); ?></span>
									<span id="ac_recaptcha_test" data-site-key="<?php echo esc_attr( $captcha['site_key'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-ecv2-recaptcha' ) ); ?>">
										<button type="button" class="ecv2-btn ecv2-btn-sm<?php echo $captcha['can_test'] && ! $captcha['passed'] ? ' ecv2-btn-primary' : ''; ?>" id="ac_recaptcha_run"<?php disabled( ! $captcha['can_test'] ); ?>><?php echo $captcha['passed'] ? esc_html__( 'Test again', 'wp-easycart' ) : esc_html__( 'Test the keys', 'wp-easycart' ); ?></button>
										<span class="ecac-captcha-box" id="ac_recaptcha_box" hidden></span>
										<span class="ecpr-note" id="ac_recaptcha_result" role="status" aria-live="polite" hidden></span>
									</span>
								</li>
								<li class="<?php echo 'on' === $captcha['now'] ? 'is-done' : ( $captcha['passed'] ? 'is-now' : '' ); ?>">
									<b><?php esc_html_e( 'Switch it on', 'wp-easycart' ); ?></b>
									<?php
									$why = $captcha['passed'] ? '' : __( 'It switches on once your keys pass the test, so keys that don’t work never lock customers out.', 'wp-easycart' );
									$this->switch_row( 'ec_option_enable_recaptcha', __( 'Sign in, Create account, Forgotten password', 'wp-easycart' ), __( 'Customers tick “I’m not a robot” on these forms.', 'wp-easycart' ), get_option( 'ec_option_enable_recaptcha' ) ? '' : $why );
									$this->switch_row( 'ec_option_enable_recaptcha_cart', __( 'Checkout’s sign-in and details forms too', 'wp-easycart' ), __( 'Asked once more at checkout.', 'wp-easycart' ), 'on' === $captcha['now'] ? '' : __( 'Once reCAPTCHA is on.', 'wp-easycart' ) );
									?>
								</li>
							</ol>
						</details>
					</li>
					<li>
						<span class="ecac-list-text"><b><?php esc_html_e( 'Payments', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Checkout protection stops card testing', 'wp-easycart' ); ?></span></span>
						<?php echo self::pill( $level[0], $level[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?>
						<a class="ecsd2-link" href="<?php echo esc_url( $this->settings_url( 'checkout-protection' ) ); ?>"><?php esc_html_e( 'Open', 'wp-easycart' ); ?></a>
					</li>
					<li>
						<span class="ecac-list-text"><b><?php esc_html_e( '“Is there an account for this email?”', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Checkout answers a few new emails a visit, so nobody can list your customers.', 'wp-easycart' ); ?></span></span>
						<?php echo self::pill( 'off', __( 'Automatic', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?>
					</li>
				</ul>
			</section>
			<?php
		}

		/** 5 Members-only pages ( D5 ): the first limited pages with who can open each, problems first; the pause switch. */
		private function print_members() {
			$limited = self::limited();
			$paused  = self::on( 'ec_option_page_access_paused' );
			$screen  = class_exists( 'wp_easycart_admin_page_access' ) ? wp_easycart_admin_page_access::screen_url() : '';
			$states  = array(
				'on'      => array( 'on', __( 'On', 'wp-easycart' ) ),
				'off'     => array( 'off', __( 'Off', 'wp-easycart' ) ),
				'problem' => array( 'bad', __( 'Problem', 'wp-easycart' ) ),
			);
			$action  = '' !== $screen ? '<a class="ecv2-btn ecv2-btn-sm ecsd2-head-btn" href="' . esc_url( add_query_arg( 'add', '1', $screen ) ) . '">' . esc_html__( 'Limit a page', 'wp-easycart' ) . '</a>' : '';
			?>
			<section class="ecsd2-card" id="ac_members" aria-labelledby="ac_members_title" data-ac-key="ec_option_page_access_paused">
				<?php $this->card_head( 'ac_members', 'lock', __( 'Members-only pages', 'wp-easycart' ), __( 'Pages only some customers can open ( Limit Access ).', 'wp-easycart' ), $action ); ?>
				<?php if ( $paused && $limited['total'] > 0 ) : ?>
					<p class="ecpr-note is-warn"><?php esc_html_e( 'Paused: every page below opens to everyone.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
				<?php if ( $limited['rows'] ) : ?>
					<ul class="ecac-list">
						<?php foreach ( $limited['rows'] as $row ) : ?>
							<?php $state = $paused ? array( 'warn', __( 'Open to everyone', 'wp-easycart' ) ) : $states[ $row['status'] ]; ?>
							<li>
								<span class="ecac-list-text"><b><?php echo esc_html( $row['title'] ); ?></b><span><?php echo esc_html( $row['who'] ); ?></span></span>
								<?php echo self::pill( $state[0], $state[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( $limited['total'] > count( $limited['rows'] ) ) : ?>
						<?php /* translators: %s: number of pages */ ?>
						<p class="ecpr-note"><?php echo esc_html( sprintf( _n( 'And %s more page.', 'And %s more pages.', $limited['total'] - count( $limited['rows'] ), 'wp-easycart' ), number_format_i18n( $limited['total'] - count( $limited['rows'] ) ) ) ); ?></p>
					<?php endif; ?>
					<?php $this->switch_row( 'ec_option_page_access_paused', __( 'Pause every rule', 'wp-easycart' ), __( 'For troubleshooting: every limited page opens to everyone. Your rules are kept.', 'wp-easycart' ) ); ?>
				<?php else : ?>
					<p class="ecpr-note"><?php esc_html_e( 'No page is limited yet. Keep a page, a post or a course for customers who bought something, have a role, or are signed in.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $screen ) : ?>
					<a class="ecsd2-link" href="<?php echo esc_url( $screen ); ?>"><?php esc_html_e( 'See every limited page ( Users › Limit Access )', 'wp-easycart' ); ?></a>
				<?php endif; ?>
			</section>
			<?php
		}

		/** 6 Customer roles ( D6 ): read only, with counts; what a role can change. */
		private function print_roles() {
			$roles  = self::roles();
			$counts = self::counts();
			$pro    = class_exists( 'wp_easycart_admin_pro_gate' ) && method_exists( 'wp_easycart_admin_pro_gate', 'is_enabled' ) ? wp_easycart_admin_pro_gate::is_enabled() : false;
			$chip   = $pro ? '' : '<span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>';
			$action = '<a class="ecv2-btn ecv2-btn-sm ecsd2-head-btn" href="' . esc_url( self::roles_url() ) . '">' . esc_html__( 'Edit roles', 'wp-easycart' ) . '</a>';
			?>
			<section class="ecsd2-card" id="ac_roles" aria-labelledby="ac_roles_title">
				<?php $this->card_head( 'ac_roles', 'users', __( 'Customer roles', 'wp-easycart' ), __( 'Groups of customers you treat differently.', 'wp-easycart' ), $action ); ?>
				<ul class="ecac-list ecac-roles">
					<?php foreach ( $roles as $role ) : ?>
						<li>
							<span class="ecac-list-text"><b><?php echo esc_html( ucwords( $role['label'] ) ); ?></b><?php echo $role['first'] ? '<span>' . esc_html__( 'New accounts start here', 'wp-easycart' ) . '</span>' : ''; ?></span>
							<span class="ecac-num"><?php echo esc_html( number_format_i18n( $role['count'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
					<?php if ( $counts['pending'] > 0 ) : ?>
						<li>
							<span class="ecac-list-text"><b><?php esc_html_e( 'Waiting for email confirmation', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Not a role: they join Shopper once they click the link', 'wp-easycart' ); ?></span></span>
							<span class="ecac-num"><?php echo esc_html( number_format_i18n( $counts['pending'] ) ); ?></span>
						</li>
					<?php endif; ?>
				</ul>
				<div class="ecpr-group">
					<span class="ecsd2-label"><?php esc_html_e( 'A role can change', 'wp-easycart' ); ?></span>
					<ul class="ecac-tags">
						<li><?php esc_html_e( 'Prices for the role', 'wp-easycart' ); ?><?php echo $chip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></li>
						<li><?php esc_html_e( 'Who can shop', 'wp-easycart' ); ?></li>
						<li><?php esc_html_e( 'Members-only pages', 'wp-easycart' ); ?></li>
						<li><?php esc_html_e( 'Offers for the role', 'wp-easycart' ); ?><?php echo $chip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></li>
					</ul>
				</div>
			</section>
			<?php
		}

		/** 7 Store accounts and WordPress ( D7 ): WordPress User Sync for stores without it; WordPress's personal data tools. */
		private function print_wordpress() {
			$active = class_exists( 'wp_easycart_admin_extensions' ) && method_exists( 'wp_easycart_admin_extensions', 'is_active' ) ? wp_easycart_admin_extensions::is_active( 'usersync' ) : false;
			$url    = class_exists( 'wp_easycart_admin_extensions' ) && method_exists( 'wp_easycart_admin_extensions', 'url' ) ? wp_easycart_admin_extensions::url() . '#ecext-usersync' : admin_url( 'admin.php?page=wp-easycart-extensions' );
			?>
			<section class="ecsd2-card" id="ac_wp" aria-labelledby="ac_wp_title">
				<?php $this->card_head( 'ac_wp', 'globe', __( 'Store accounts and WordPress', 'wp-easycart' ), __( 'Customers sign in to your store, not to WordPress: their account holds orders, addresses and subscriptions.', 'wp-easycart' ) ); ?>
				<?php if ( $active ) : ?>
					<p class="ecpr-note"><?php esc_html_e( 'WordPress User Sync is on: customers sign in once for your store and your WordPress site.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_extensions' ) && method_exists( 'wp_easycart_admin_extensions', 'url' ) ? wp_easycart_admin_extensions::url( 'usersync' ) : $url ); ?>"><?php esc_html_e( 'Its settings', 'wp-easycart' ); ?></a></p>
				<?php else : ?>
					<ul class="ecac-list">
						<li>
							<span class="ecac-list-text"><b><?php esc_html_e( 'WordPress User Sync', 'wp-easycart' ); ?> <span class="ecpr-plan"><?php echo esc_html( $this->plan_words( 'premium' ) ); ?></span></b><span><?php esc_html_e( 'One sign-in for both, when customers also use your WordPress site ( a forum, courses ).', 'wp-easycart' ); ?></span></span>
							<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'See the extension', 'wp-easycart' ); ?></a>
						</li>
					</ul>
				<?php endif; ?>
				<p class="ecpr-note">
					<?php esc_html_e( 'A customer asks for their data, or to be forgotten? WordPress’s Export Personal Data and Erase Personal Data include their store account and orders.', 'wp-easycart' ); ?>
					<?php if ( current_user_can( 'export_others_personal_data' ) ) : ?>
						<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Tools › Export Personal Data', 'wp-easycart' ); ?></a>
					<?php endif; ?>
				</p>
			</section>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_accounts', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_accounts_fix', array( __CLASS__, 'fix' ) );
		}

		/**
		 * Sends the confirmation email again to accounts still waiting ( D3 ), oldest first, at most RESEND_MAX.
		 *
		 * @return int How many were sent.
		 */
		public static function resend_confirmations() {
			global $wpdb;
			if ( ! function_exists( 'wp_easycart_send_activation_email' ) ) {
				return 0;
			}
			$emails = $wpdb->get_col( $wpdb->prepare( "SELECT email FROM ec_user WHERE user_level = 'pending' AND email <> '' ORDER BY date_created ASC LIMIT %d", self::RESEND_MAX ) );
			$sent   = 0;
			foreach ( (array) $emails as $email ) {
				if ( ! is_email( $email ) ) {
					continue;
				}
				wp_easycart_send_activation_email( $email );
				/** Fires after the store sent a pending account its confirmation email again ( Settings › Accounts ). */
				do_action( 'wpeasycart_activation_email_resent', $email );
				++$sent;
			}
			return $sent;
		}

		/**
		 * One change from a card.
		 *
		 * @param string $do      What to do.
		 * @param string $value   Its value.
		 * @param string $message What the answer says ( changed in place ).
		 * @return string|WP_Error
		 */
		private static function apply( $do, $value, &$message ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() ( AJAX ) or check_admin_referer() ( fix ) runs first.
			switch ( $do ) {
				case 'set':
					$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$keys = self::keys();
					if ( ! isset( $keys[ $key ] ) || in_array( $key, array( 'ec_option_recaptcha_site_key', 'ec_option_recaptcha_secret_key' ), true ) ) {
						return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					}
					if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
						wp_easycart_admin_settings_registry::page( $keys[ $key ] );
					}
					return self::save_field( $keys[ $key ], $key, $value );
				case 'keys':
					$site   = isset( $_POST['site'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['site'] ) ) ) : '';
					$secret = self::secret_posted( 'secret' );
					if ( '' === $site ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'Enter the site key.', 'wp-easycart' ) );
					}
					if ( '' === $secret && '' === trim( (string) get_option( 'ec_option_recaptcha_secret_key' ) ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'Enter the secret key.', 'wp-easycart' ) );
					}
					$done = self::save_field( self::PAGE, 'ec_option_recaptcha_site_key', $site );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					if ( '' !== $secret ) {
						$done = self::save_field( self::PAGE, 'ec_option_recaptcha_secret_key', $secret );
						if ( is_wp_error( $done ) ) {
							return $done;
						}
					}
					$message = __( 'Keys saved. Now tick the box to test them.', 'wp-easycart' );
					return '';
				case 'resend':
					$sent = self::resend_confirmations();
					/* translators: %s: number of customers */
					$message = $sent ? sprintf( _n( 'Sent to %s customer.', 'Sent to %s customers.', $sent, 'wp-easycart' ), number_format_i18n( $sent ) ) : __( 'No account is waiting.', 'wp-easycart' );
					return '';
				case 'resume':
					$message = __( 'Limit Access rules are back on.', 'wp-easycart' );
					return self::save_field( self::PAGE, 'ec_option_page_access_paused', '0' );
				case 'manage':
					$message = __( 'Customers can manage their subscriptions now.', 'wp-easycart' );
					return self::save_field( self::PAGE, 'ec_option_show_account_subscriptions_link', '1' );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
		}

		/** AJAX ecv2_setup_accounts. */
		public static function ajax() {
			ecv2_setup_guard();
			self::declaration();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$message = __( 'Saved.', 'wp-easycart' );
			$done    = self::apply( $do, $value, $message );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-accounts' );
			}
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
			check_admin_referer( 'wp-easycart-setup-accounts-fix-' . $fix );
			self::declaration();
			$message = '';
			$done    = in_array( $fix, array( 'resend', 'resume', 'manage' ), true ) ? self::apply( $fix, '', $message ) : new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-accounts' );
			}
			if ( ! is_wp_error( $done ) && '' !== $message ) {
				set_transient( 'wpec_setup_accounts_done_' . get_current_user_id(), $message, 120 );
			}
			wp_safe_redirect( add_query_arg( 'ac_done', is_wp_error( $done ) ? 'failed' : $fix, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}

		/** What a fix said, once ( the page's script shows it ). */
		public static function done_message() {
			$key     = 'wpec_setup_accounts_done_' . get_current_user_id();
			$message = (string) get_transient( $key );
			if ( '' !== $message ) {
				delete_transient( $key );
			}
			return $message;
		}
	}

	wp_easycart_admin_setup_accounts::init();

endif;
