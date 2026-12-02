<?php
/**
 * WP EasyCart Admin — Settings › Bookings as a setup page ( 6.0.8, bookings PR 4d; the bookings plan, D8, D12, D14, D22 ).
 *
 * Drawn in place of the declared page ( admin/template/settings/bookings.php keeps every setting and its sanitizing ): bookings at a
 * glance ( booking products, the next 7 days, requests waiting for the store, refunds the store owes ), how long a time is held at
 * checkout, the reminders, the time to pay once a request is accepted, the changes and cancellations policy ( in the words customers
 * read ), the EU exemption and the words shoppers read. New booking products start with these; each card can put its part on every
 * booking product the store has ( do=apply ). Worth a look names what stops bookings working: the store's clock, WP-Cron running late
 * ( reminders and holds ride on it, D14 ), requests waiting, refunds owed, a sessions product with nothing on sale, stays, rentals and
 * sessions that keep the EU right of withdrawal. Bookings are Pro: a Free store sees the page with its cards locked.
 *
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_bookings' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_bookings extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'bookings';

		/** Every setting a card draws. */
		const DRAWN = array(
			'ec_option_booking_hold_minutes',
			'ec_option_booking_remind',
			'ec_option_booking_remind_2',
			'ec_option_booking_pay_hours',
			'ec_option_booking_policy_cancel_online',
			'ec_option_booking_policy_cancel',
			'ec_option_booking_policy_credit',
			'ec_option_booking_policy_auto_refund',
			'ec_option_booking_policy_move',
			'ec_option_booking_policy_move_hours',
			'ec_option_booking_eu_exempt',
		);

		/** The hold time's choices ( D8: 5–60 minutes ). */
		const HOLDS = array( 5, 10, 15, 20, 30, 45, 60 );

		/** WP-Cron's 15-minute booking job ( reminders, requests that lapse ) and the hourly tidy ( WP EasyCart PRO schedules both ). */
		const CRON_MESSAGES = 'wp_easycart_booking_messages';
		const CRON_TIDY     = 'wp_easycart_booking_tidy';

		/** A job this many seconds past its time means WP-Cron runs late. */
		const CRON_LATE = 1800;

		/** WordPress's guide to running WP-Cron from the server's own scheduler. */
		const CRON_GUIDE = 'https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/';

		/** What this request read ( forget() after a change ). */
		private static $cache = null;

		/** Reads the store again on the next ask. */
		public static function forget() {
			self::$cache = null;
		}

		public function slug() {
			return 'bookings';
		}

		public function title() {
			return __( 'Bookings', 'wp-easycart' );
		}

		/** Not a setup step for every store: the overview leaves it out ( Store Status lists it once the store takes bookings ). */
		public function stage() {
			return 'more';
		}

		public function order() {
			return 60;
		}

		public function icon() {
			return 'calendar';
		}

		/** The settings list already has Bookings ( the declaration ). */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE ) && class_exists( 'wp_easycart_bookings' );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function nav_title() {
			return __( 'Bookings', 'wp-easycart' );
		}

		public function description() {
			return __( 'How long a time is held at checkout, and the reminders and policy booking products follow.', 'wp-easycart' );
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

		public function print_header_actions() {
			if ( ! self::switched() ) {
				return; /* the bookings switch: the page holds only Turn on bookings */
			}
			if ( class_exists( 'wp_easycart_admin_bookings' ) ) {
				echo '<a class="ecv2-btn" href="' . esc_url( wp_easycart_admin_bookings::url( 'calendar' ) ) . '">' . esc_html__( 'Open bookings', 'wp-easycart' ) . '</a>';
			}
			echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( self::add_product_url() ) . '">' . esc_html__( 'Add a booking product', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/** The page leads with its own lock card ( the Settings home still lists them ). */
		public function page_hides_worth() {
			return array( 'bookings-closed', 'bookings-update' );
		}

		public function all_settings() {
			$out = array();
			if ( ! self::switched() ) {
				return $out;
			}
			if ( class_exists( 'wp_easycart_admin_bookings' ) ) {
				$out[] = array(
					'label' => __( 'Bookings', 'wp-easycart' ),
					'url'   => wp_easycart_admin_bookings::url( 'calendar' ),
					'desc'  => __( 'The calendar, every booking, staff and resources.', 'wp-easycart' ),
				);
			}
			$out[] = array(
				'label' => __( 'Schedule & locations', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=schedule' ),
				'desc'  => __( 'The store’s hours: booking products use them unless they have their own.', 'wp-easycart' ),
			);
			$out[] = array(
				'label' => __( 'Booking emails', 'wp-easycart' ),
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=documents' ) . '#ecst-sec-booking_email',
				'desc'  => __( 'What the reminder, changed, cancelled and request emails say.', 'wp-easycart' ),
			);
			return $out;
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_marketing_v2_css', $base . 'css/setup-marketing-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_bookings_v2_css', $base . 'css/setup-bookings-v2.css', array( 'wp_easycart_admin_setup_marketing_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_bookings_v2_js', $base . 'js/setup-bookings-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_bookings_v2_js',
				'ecbs_text',
				array(
					'failed'         => __( 'That didn’t work. Try again.', 'wp-easycart' ),
					'confirm'        => __( 'Put this on every booking product? Each product’s own setting for it is replaced.', 'wp-easycart' ),
					'confirm_follow' => __( 'Use these on the products with their own? Their own setting is replaced, and they follow these from now on.', 'wp-easycart' ),
					'keep'           => __( 'Keep at least one step, or switch off online cancellation.', 'wp-easycart' ),
					'yes'            => __( 'Yes, do it', 'wp-easycart' ),
					'no'             => __( 'Cancel', 'wp-easycart' ),
				)
			);
		}

		/* ---- Addresses ---- */

		/** Add product, as the product builder opens it. */
		private static function add_product_url() {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=add-new' );
		}

		/** A product's editor, at its Booking section. */
		private static function product_url( $product_id ) {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $product_id . '&section=behavior' );
		}

		/** An order's screen. */
		private static function order_url( $order_id ) {
			return admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&ec_admin_form_action=edit&order_id=' . (int) $order_id );
		}

		/** The Bookings list, filtered. */
		private static function list_url( $args = array() ) {
			return class_exists( 'wp_easycart_admin_bookings' ) ? wp_easycart_admin_bookings::url( 'list', $args ) : admin_url( 'admin.php?page=wp-easycart-bookings' );
		}

		/** A fix's address ( admin-post, its own nonce ). */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_bookings_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-bookings-fix-' . $fix );
		}

		/* ---- What the store is set to ---- */

		/** The declaration ( loads its helper functions ). */
		private static function declaration() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			$field = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( self::PAGE, $key ) : null;
			return $field ? array_merge( $field, array( 'key' => $key ) ) : null;
		}

		/** A setting's value as the declaration reads it. */
		private static function val( $key ) {
			$field = self::field( $key );
			return $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( $key );
		}

		/** A switch is on. */
		private static function on( $key ) {
			return (bool) (int) self::val( $key );
		}

		/** A select's choices ( value => words ). */
		private static function choices( $key ) {
			$field = self::field( $key );
			$out   = array();
			foreach ( $field ? (array) wp_easycart_admin_settings_registry::options( $field ) : array() as $value => $words ) {
				$out[ (string) $value ] = is_array( $words ) ? ( isset( $words['label'] ) ? (string) $words['label'] : '' ) : (string) $words;
			}
			return $out;
		}

		/**
		 * Whether new bookings can be taken: on ( the engine ), license ( WP EasyCart PRO is there, its license isn't ), update ( an
		 * older WP EasyCart PRO ), pro ( no WP EasyCart PRO ).
		 *
		 * @return string
		 */
		public static function engine_state() {
			if ( class_exists( 'wp_easycart_booking_engine' ) ) {
				return wp_easycart_booking_engine::enabled() ? 'on' : 'license';
			}
			$gate = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate( array( 'min_version' => '6.0.8' ) ) : array( 'state' => 'upsell' );
			return ( 'update' === $gate['state'] || 'enabled' === $gate['state'] ) ? 'update' : 'pro';
		}

		/**
		 * Whether WP-Cron runs the booking jobs on time ( D14 ).
		 *
		 * @return array state ( off: no engine | ok | late | missing ), late ( minutes ), disabled ( DISABLE_WP_CRON ), next ( UTC seconds ).
		 */
		public static function cron_state() {
			$out = array(
				'state'    => 'off',
				'late'     => 0,
				'disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'next'     => 0,
			);
			if ( 'on' !== self::engine_state() ) {
				return $out;
			}
			$next        = (int) wp_next_scheduled( self::CRON_MESSAGES );
			$out['next'] = $next;
			if ( ! $next ) {
				$out['state'] = 'missing';
			} elseif ( $next < time() - self::CRON_LATE ) {
				$out['state'] = 'late';
				$out['late']  = (int) floor( ( time() - $next ) / MINUTE_IN_SECONDS );
			} else {
				$out['state'] = 'ok';
			}
			return $out;
		}

		/**
		 * Everything the cards and checks read, once a request.
		 *
		 * @return array
		 */
		private static function facts() {
			global $wpdb;
			if ( null !== self::$cache ) {
				return self::$cache;
			}
			$facts = array(
				'ready'      => class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready(),
				'engine'     => self::engine_state(),
				'products'   => array(),
				'on_sale'    => 0,
				'models'     => array_fill_keys( class_exists( 'wp_easycart_bookings' ) ? wp_easycart_bookings::MODELS : array(), 0 ),
				'request'    => 0,
				'eu_missing' => array(),
				'no_dates'   => array(),
				'upcoming'   => 0,
				'today'      => 0,
				'requests'   => 0,
				'oldest'     => '',
				'refunds'    => array(),
				'refund_sum' => 0.0,
				'follow'     => array( /* 6.0.9 ( D5 ): booking products that follow these settings, by part */
					'policy' => 0,
					'remind' => 0,
				),
			);
			if ( ! $facts['ready'] ) {
				self::$cache = $facts;
				return $facts;
			}
			$sessions = array();
			foreach ( wp_easycart_bookings::products() as $row ) {
				$settings            = wp_easycart_bookings::settings( $row );
				$facts['products'][] = array(
					'id'     => (int) $row->product_id,
					'title'  => (string) $row->title,
					'model'  => $settings['model'],
					'active' => (bool) $row->activate_in_store,
				);
				++$facts['models'][ $settings['model'] ];
				if ( $row->activate_in_store ) {
					++$facts['on_sale'];
					if ( 'sessions' === $settings['model'] ) {
						$sessions[ (int) $row->product_id ] = (string) $row->title;
					}
				}
				if ( 'request' === $settings['confirm'] ) {
					++$facts['request'];
				}
				foreach ( array_keys( $facts['follow'] ) as $part ) {
					if ( ! empty( $settings['follow'][ $part ] ) ) {
						++$facts['follow'][ $part ];
					}
				}
				if ( in_array( $settings['model'], wp_easycart_bookings::EU_EXEMPT_MODELS, true ) && ! (int) $row->no_withdrawal ) {
					$facts['eu_missing'][ (int) $row->product_id ] = (string) $row->title;
				}
			}
			$now   = gmdate( 'Y-m-d H:i:s' );
			$week  = gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS );
			$today = wp_easycart_bookings::to_utc( new DateTimeImmutable( 'tomorrow', wp_timezone() ) );
			if ( $sessions ) {
				$ids  = implode( ',', array_map( 'intval', array_keys( $sessions ) ) );
				$with = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT product_id FROM ec_booking_session WHERE product_id IN ( {$ids} ) AND status = 'on_sale' AND starts_at > %s AND starts_at < %s", $now, gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are integers.
				foreach ( $sessions as $id => $title ) {
					if ( ! in_array( (string) $id, array_map( 'strval', $with ), true ) ) {
						$facts['no_dates'][ $id ] = $title;
					}
				}
			}
			$facts['upcoming'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_booking WHERE status IN ( 'booked', 'requested' ) AND starts_at >= %s AND starts_at < %s", $now, $week ) );
			$facts['today']    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_booking WHERE status IN ( 'booked', 'requested' ) AND starts_at >= %s AND starts_at < %s", $now, $today ) );
			$waiting           = $wpdb->get_row( "SELECT COUNT(*) AS n, MIN( created_at ) AS oldest FROM ec_booking WHERE status = 'requested' AND hold_expires_at IS NULL" );
			$facts['requests'] = $waiting ? (int) $waiting->n : 0;
			$facts['oldest']   = $waiting && $waiting->oldest ? (string) $waiting->oldest : '';
			$orders            = (array) $wpdb->get_col( "SELECT DISTINCT order_id FROM ec_booking WHERE status = 'cancelled' AND order_id > 0 AND details LIKE '%\"refund_due\"%' AND details NOT LIKE '%\"refund_settled\"%' ORDER BY order_id LIMIT 50" );
			if ( $orders && class_exists( 'wp_easycart_booking_policy' ) ) {
				foreach ( $orders as $order_id ) {
					$due = wp_easycart_booking_policy::refund_due( (int) $order_id );
					if ( $due['amount'] > 0 ) {
						$facts['refunds'][ (int) $order_id ] = (float) $due['amount'];
						$facts['refund_sum']                += (float) $due['amount'];
					}
				}
			}
			self::$cache = $facts;
			return $facts;
		}

		/** Whether this request draws the page ( or redraws it: ecv2_setup_parts ). */
		private static function on_page() {
			if ( class_exists( 'wp_easycart_admin_setup' ) && 'bookings' === wp_easycart_admin_setup::current_area() ) {
				return true;
			}
			return wp_doing_ajax() && isset( $_REQUEST['area'] ) && 'bookings' === sanitize_key( wp_unslash( $_REQUEST['area'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which page is being drawn again.
		}

		/** Minutes in words. */
		private static function minutes_text( $minutes ) {
			/* translators: %s: number of minutes */
			return sprintf( _n( '%s minute', '%s minutes', (int) $minutes, 'wp-easycart' ), number_format_i18n( (int) $minutes ) );
		}

		/** Hours before, in words ( 24 = 1 day ). */
		private static function hours_text( $hours ) {
			$hours = (int) $hours;
			if ( $hours >= 24 && 0 === $hours % 24 ) {
				/* translators: %s: number of days */
				return sprintf( _n( '%s day', '%s days', (int) ( $hours / 24 ), 'wp-easycart' ), number_format_i18n( $hours / 24 ) );
			}
			/* translators: %s: number of hours */
			return sprintf( _n( '%s hour', '%s hours', $hours, 'wp-easycart' ), number_format_i18n( $hours ) );
		}

		/** The store's default policy ( what a new product starts with ). */
		private static function store_policy() {
			$defaults = wp_easycart_bookings::defaults( 'appointment' );
			return $defaults['policy'];
		}

		/* ---- Overview, Worth a look ---- */

		public function summary() {
			$out = array(
				'status'   => 'off',
				'sentence' => '',
				'lines'    => array(),
				'action'   => null,
			);
			if ( ! $this->has_page() ) {
				return $out;
			}
			$facts = self::facts();
			$count = count( $facts['products'] );
			if ( ! $facts['ready'] ) {
				$out['sentence'] = self::on_page() ? __( 'Bookings need the 6.0.8 database update. Reload this page to run it.', 'wp-easycart' ) : '';
				return $out;
			}
			if ( ! self::switched() ) {
				$out['sentence'] = self::on_page() ? __( 'Bookings are off, so they stay out of your menus.', 'wp-easycart' ) : '';
				return $out; /* the bookings switch: nothing for Store Status or the overview */
			}
			if ( 'on' !== $facts['engine'] ) {
				if ( ! $count && ! self::on_page() ) {
					return $out; /* a store that never took bookings: nothing for Store Status */
				}
				$out['status'] = $count ? 'attention' : 'off';
				if ( 'license' === $facts['engine'] ) {
					$out['sentence'] = __( 'New bookings are closed: the Pro license has ended. Bookings already made keep working.', 'wp-easycart' );
				} elseif ( 'update' === $facts['engine'] ) {
					$out['sentence'] = __( 'Update WP EasyCart PRO to take bookings.', 'wp-easycart' );
				} else {
					$out['sentence'] = __( 'Bookings are part of the Pro plan: appointments, classes, rentals, stays and events with their own calendar.', 'wp-easycart' );
				}
				return $out;
			}
			if ( ! $count ) {
				$out['sentence'] = __( 'No booking products yet. Make one in Add product: an appointment, a class, a rental, a stay or event tickets.', 'wp-easycart' );
				return $out;
			}
			$bad             = array_filter(
				$this->worth(),
				function ( $item ) {
					return 'info' !== $item['tone'];
				}
			);
			$out['status']   = $bad ? 'attention' : 'ready';
			$out['sentence'] = sprintf(
				/* translators: 1: booking products on sale, 2: bookings in the next 7 days */
				__( '%1$s on sale, %2$s in the next 7 days.', 'wp-easycart' ),
				/* translators: %s: number of products */
				sprintf( _n( '%s booking product', '%s booking products', $facts['on_sale'], 'wp-easycart' ), number_format_i18n( $facts['on_sale'] ) ),
				/* translators: %s: number of bookings */
				sprintf( _n( '%s booking', '%s bookings', $facts['upcoming'], 'wp-easycart' ), number_format_i18n( $facts['upcoming'] ) )
			);
			$remind       = (int) self::val( 'ec_option_booking_remind' );
			$out['lines'] = array(
				sprintf(
					/* translators: 1: hold time, such as 15 minutes, 2: reminder, such as an email 1 day before */
					__( 'Times are held for %1$s at checkout; %2$s.', 'wp-easycart' ),
					self::minutes_text( wp_easycart_bookings::hold_minutes() ),
					$remind > 0 ? sprintf(
						/* translators: %s: such as 1 day */
						__( 'new products remind customers %s before', 'wp-easycart' ),
						self::hours_text( $remind )
					) : __( 'new products send no reminder', 'wp-easycart' )
				),
			);
			return $out;
		}

		public function worth() {
			if ( ! $this->has_page() || ! self::switched() ) {
				return array();
			}
			$facts = self::facts();
			$items = array();
			if ( ! $facts['ready'] || ! $facts['products'] ) {
				return $items;
			}
			if ( 'license' === $facts['engine'] && $facts['on_sale'] ) {
				$items[] = array(
					'id'        => 'bookings-closed',
					'signature' => 'license',
					'tone'      => 'bad',
					'title'     => __( 'New bookings are closed', 'wp-easycart' ),
					'text'      => __( 'The Pro license has ended, so shoppers can’t book. Bookings already made keep working.', 'wp-easycart' ),
					'fix_label' => __( 'Renew', 'wp-easycart' ),
					'fix_url'   => ( class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'renew_url' ) ) ? wp_easycart_admin_edition::renew_url() : admin_url( 'admin.php?page=wp-easycart-registration' ),
				);
			} elseif ( 'update' === $facts['engine'] && $facts['on_sale'] ) {
				$items[] = array(
					'id'        => 'bookings-update',
					'signature' => 'update',
					'tone'      => 'bad',
					'title'     => __( 'Update WP EasyCart PRO to take bookings', 'wp-easycart' ),
					'text'      => __( 'Your booking products need WP EasyCart PRO 6.0.8 or newer.', 'wp-easycart' ),
					'fix_label' => __( 'Go to Plugins', 'wp-easycart' ),
					'fix_url'   => admin_url( 'plugins.php' ),
				);
			}
			if ( 'on' !== $facts['engine'] ) {
				return $items;
			}
			$clock = ( class_exists( 'wp_easycart_store_clock' ) && method_exists( 'wp_easycart_store_clock', 'problem' ) ) ? wp_easycart_store_clock::problem() : null;
			if ( $clock ) {
				$items[] = array(
					'id'        => 'bookings-clock',
					'signature' => isset( $clock['code'] ) ? (string) $clock['code'] . ( isset( $clock['zone'] ) ? ':' . $clock['zone'] : '' ) : 'clock',
					'tone'      => 'bad',
					'title'     => __( 'Booking times use the wrong clock', 'wp-easycart' ),
					'text'      => isset( $clock['text'] ) ? (string) $clock['text'] : __( 'WordPress isn’t set to your store’s time zone, so times are offered in another one.', 'wp-easycart' ),
					'fix_label' => __( 'Set the time zone', 'wp-easycart' ),
					'fix_url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=initial-setup&highlight=timezone_string' ),
				);
			}
			$cron = self::cron_state();
			if ( in_array( $cron['state'], array( 'late', 'missing' ), true ) ) {
				$items[] = array(
					'id'        => 'bookings-cron',
					'signature' => $cron['state'],
					'tone'      => 'warn',
					'title'     => __( 'Reminders may go out late', 'wp-easycart' ),
					'text'      => 'late' === $cron['state'] ? sprintf(
						/* translators: %s: such as 45 minutes */
						__( 'WordPress’s scheduler is %s behind: it only runs when someone visits the site. Reminders and requests that lapse wait for it.', 'wp-easycart' ),
						self::minutes_text( $cron['late'] )
					) : __( 'The reminder job isn’t scheduled. It is set up again on the next admin page; if this stays, WordPress’s scheduler may be off.', 'wp-easycart' ),
					'fix_label' => __( 'How to run it on time', 'wp-easycart' ),
					'fix_url'   => self::CRON_GUIDE,
				);
			}
			if ( $facts['requests'] ) {
				$items[] = array(
					'id'        => 'bookings-requests',
					'signature' => (string) $facts['oldest'],
					'tone'      => 'warn',
					/* translators: %s: number of requests */
					'title'     => sprintf( _n( '%s booking request waits for you', '%s booking requests wait for you', $facts['requests'], 'wp-easycart' ), number_format_i18n( $facts['requests'] ) ),
					'text'      => __( 'The places are held until you accept or decline. Customers pay once you accept.', 'wp-easycart' ),
					'fix_label' => __( 'See the requests', 'wp-easycart' ),
					'fix_url'   => self::list_url( array( 'status' => 'requested' ) ),
				);
			}
			if ( $facts['refunds'] ) {
				$first   = (int) key( $facts['refunds'] );
				$items[] = array(
					'id'        => 'bookings-refunds',
					'signature' => implode( ',', array_keys( $facts['refunds'] ) ),
					'tone'      => 'warn',
					/* translators: %s: amount of money */
					'title'     => sprintf( __( 'Cancelled bookings wait for %s in refunds', 'wp-easycart' ), $this->money( $facts['refund_sum'] ) ),
					/* translators: %s: number of orders */
					'text'      => sprintf( _n( '%s order shows Booking refund due. Refund it there, or say you refunded it another way.', '%s orders show Booking refund due. Refund each there, or say you refunded it another way.', count( $facts['refunds'] ), 'wp-easycart' ), number_format_i18n( count( $facts['refunds'] ) ) ),
					'fix_label' => __( 'Open the order', 'wp-easycart' ),
					'fix_url'   => self::order_url( $first ),
				);
			}
			if ( $facts['no_dates'] ) {
				$items[] = array(
					'id'        => 'bookings-no-dates',
					'signature' => implode( ',', array_keys( $facts['no_dates'] ) ),
					'tone'      => 'warn',
					/* translators: %s: product names */
					'title'     => sprintf( __( 'Nothing to book in the next 30 days: %s', 'wp-easycart' ), $this->join( array_slice( array_values( $facts['no_dates'] ), 0, 3 ) ) ),
					'text'      => __( 'A class or event shows no dates until it has sessions on sale. Add dates or a timetable in its Booking section.', 'wp-easycart' ),
					'fix_label' => __( 'Add dates', 'wp-easycart' ),
					'fix_url'   => self::product_url( (int) key( $facts['no_dates'] ) ),
				);
			}
			if ( $facts['eu_missing'] && class_exists( 'wp_easycart_withdrawals' ) && wp_easycart_withdrawals::enabled() ) {
				$items[] = array(
					'id'        => 'bookings-eu',
					'signature' => implode( ',', array_keys( $facts['eu_missing'] ) ),
					'tone'      => 'info',
					/* translators: %s: number of products */
					'title'     => sprintf( _n( '%s stay, rental or class keeps the EU right of withdrawal', '%s stays, rentals and classes keep the EU right of withdrawal', count( $facts['eu_missing'] ), 'wp-easycart' ), number_format_i18n( count( $facts['eu_missing'] ) ) ),
					'text'      => __( 'Booked for a set date, they may skip it ( Art. 16(l) ). Customers can withdraw from them within 14 days now.', 'wp-easycart' ),
					'fix_label' => __( 'Mark them exempt', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'exempt' ),
				);
			}
			return $items;
		}

		/* ---- Store Status ---- */

		/**
		 * Store Status rows ( D14 ): WP-Cron and the store's clock, once the store has booking products.
		 */
		public static function store_status_rows() {
			$area = new self();
			if ( ! $area->has_page() ) {
				return;
			}
			$facts = self::facts();
			if ( ! $facts['ready'] || ! $facts['products'] || 'on' !== $facts['engine'] ) {
				return;
			}
			$rows = array();
			$cron = self::cron_state();
			if ( 'ok' === $cron['state'] ) {
				$rows[] = array( 'success', $cron['disabled'] ? __( 'Booking reminders run on time from your server’s own scheduler.', 'wp-easycart' ) : __( 'Booking reminders run on time ( WordPress’s scheduler ).', 'wp-easycart' ), '', '' );
			} elseif ( 'late' === $cron['state'] ) {
				/* translators: %s: such as 45 minutes */
				$rows[] = array( 'warning', sprintf( __( 'WordPress’s scheduler is %s behind, so booking reminders go out late. Run it from your server’s scheduler.', 'wp-easycart' ), self::minutes_text( $cron['late'] ) ), self::CRON_GUIDE, __( 'How', 'wp-easycart' ) );
			} else {
				$rows[] = array( 'warning', __( 'The booking reminder job isn’t scheduled. Open any admin page to set it up again.', 'wp-easycart' ), self::CRON_GUIDE, __( 'How WP-Cron works', 'wp-easycart' ) );
			}
			$clock = ( class_exists( 'wp_easycart_store_clock' ) && method_exists( 'wp_easycart_store_clock', 'problem' ) ) ? wp_easycart_store_clock::problem() : null;
			if ( $clock ) {
				$rows[] = array( 'warning', __( 'Booking times use WordPress’s time zone, which isn’t your store’s.', 'wp-easycart' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=initial-setup&highlight=timezone_string' ), __( 'Set the time zone', 'wp-easycart' ) );
			}
			foreach ( $rows as $row ) {
				$icon = 'success' === $row[0] ? 'dashicons-yes' : 'dashicons-warning';
				echo '<div class="ec_status_' . esc_attr( $row[0] ) . '"><div class="dashicons-before ' . esc_attr( $icon ) . '"></div><span class="ec_status_label">' . esc_html( $row[1] );
				if ( '' !== $row[2] ) {
					echo ' <a href="' . esc_url( $row[2] ) . '">' . esc_html( $row[3] ) . '</a>';
				}
				echo '</span></div>';
			}
		}

		/* ---- Building blocks ---- */

		/** A card's heading: icon, title, one line, a state or action beside it. */
		private function card_head( $id, $icon, $title, $line, $side = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head' . ( '' !== $side ? ' ecsd2-head-flat' : '' ) . '"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $side . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the side is escaped by its caller.
		}

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/** A labelled switch that saves one setting ( setup-v2.js data-ecsu-set ). */
		private function switch_row( $key, $label, $tip, $locked ) {
			$on = self::on( $key );
			$id = 'bk_sw_' . $key;
			echo '<div class="ecpr-sw" data-bk-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . ( $locked ? ' is-disabled' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '" aria-describedby="' . esc_attr( $id . '_tip' ) . '"' . checked( $on, true, false ) . disabled( $locked, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( $tip ) . '</span></span></div>';
		}

		/** A select that saves one setting. */
		private function select_row( $key, $label, $locked, $help = '' ) {
			$current = (string) self::val( $key );
			$id      = 'bk_' . $key;
			echo '<label class="ecsd2-field" data-bk-key="' . esc_attr( $key ) . '"><span class="ecsd2-label">' . esc_html( $label ) . '</span>';
			echo '<select class="ecsd2-select" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '"' . disabled( $locked, true, false ) . '>';
			foreach ( self::choices( $key ) as $value => $words ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $words ) . '</option>';
			}
			echo '</select>';
			if ( '' !== $help ) {
				echo '<span class="ecsd2-help">' . esc_html( $help ) . '</span>';
			}
			echo '</label>';
		}

		/**
		 * "Use on every booking product" for one part, with how many products it would change. 6.0.9 ( D5 ): reminders and the policy
		 * say how many products follow them ( a change here reaches those at once ); the button makes the others follow too.
		 *
		 * @param string $part   A wp_easycart_bookings::DEFAULT_PARTS key.
		 * @param bool   $locked No changes.
		 */
		private function apply_button( $part, $locked ) {
			$facts = self::facts();
			$count = count( $facts['products'] );
			if ( ! $count ) {
				return;
			}
			$follow = ( defined( 'wp_easycart_bookings::FOLLOW_OF' ) && isset( wp_easycart_bookings::FOLLOW_OF[ $part ] ) ) ? wp_easycart_bookings::FOLLOW_OF[ $part ] : '';
			if ( '' === $follow ) {
				echo '<div class="ecbs-apply"><button type="button" class="ecv2-btn ecv2-btn-sm" data-bk-apply="' . esc_attr( $part ) . '"' . disabled( $locked, true, false ) . '>';
				/* translators: %s: number of booking products */
				echo esc_html( sprintf( _n( 'Use on your %s booking product', 'Use on all %s booking products', $count, 'wp-easycart' ), number_format_i18n( $count ) ) );
				echo '</button><span class="ecpr-tip">' . esc_html__( 'Otherwise only new booking products start with it.', 'wp-easycart' ) . '</span></div>';
				return;
			}
			$following = (int) $facts['follow'][ $follow ];
			$own       = max( 0, $count - $following );
			echo '<div class="ecbs-apply" data-bk-follow="' . esc_attr( $follow ) . '">';
			if ( ! $own ) {
				/* translators: %s: number of booking products */
				echo '<span class="ecbs-follow is-all"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' . esc_html( sprintf( _n( 'Your booking product follows these settings.', 'All %s booking products follow these settings.', $count, 'wp-easycart' ), number_format_i18n( $count ) ) ) . '</span>';
				echo '</div>';
				return;
			}
			echo '<span class="ecbs-follow">';
			if ( $following ) {
				/* translators: %s: number of booking products */
				echo esc_html( sprintf( _n( '%s booking product follows these settings.', '%s booking products follow these settings.', $following, 'wp-easycart' ), number_format_i18n( $following ) ) ) . ' ';
			}
			/* translators: %s: number of booking products */
			echo esc_html( sprintf( _n( '%s has its own.', '%s have their own.', $own, 'wp-easycart' ), number_format_i18n( $own ) ) );
			echo '</span><button type="button" class="ecv2-btn ecv2-btn-sm" data-bk-apply="' . esc_attr( $part ) . '"' . disabled( $locked, true, false ) . '>';
			/* translators: %s: number of booking products */
			echo esc_html( sprintf( _n( 'Use these on that product too', 'Use these on those %s too', $own, 'wp-easycart' ), number_format_i18n( $own ) ) );
			echo '</button><span class="ecpr-tip">' . esc_html__( 'A product that follows these changes with them. A product changed in its own Booking section keeps its own.', 'wp-easycart' ) . '</span></div>';
		}

		/* ---- The page ---- */

		public function render_page() {
			self::declaration();
			if ( ! self::switched() ) {
				echo '<div class="ecsd2 ecpr ecac ecmk ecbs">';
				$this->print_switch_off();
				echo '</div>';
				return;
			}
			$facts  = self::facts();
			$locked = 'on' !== $facts['engine'];
			echo '<div class="ecsd2 ecpr ecac ecmk ecbs">';
			if ( $locked ) {
				$this->print_lock( $facts['engine'] );
			}
			$this->print_glance( $facts );
			$this->print_holds( $locked );
			echo '<div class="ecsd2-grid">';
			$this->print_reminders( $locked );
			$this->print_requests( $facts, $locked );
			echo '</div>';
			$this->print_policy( $locked );
			echo '<div class="ecsd2-grid">';
			$this->print_withdrawal( $facts, $locked );
			$this->print_words();
			echo '</div>';
			if ( ! $locked ) {
				$this->print_cron();
			}
			$this->print_switch_on();
			echo '</div>';
		}

		/**
		 * The store takes bookings ( the bookings switch, 6.0.8: wp_easycart_bookings::enabled() ).
		 *
		 * @return bool
		 */
		private static function switched() {
			return class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::enabled();
		}

		/** Bookings are off: what they are, and Turn on bookings ( the only card ). */
		private function print_switch_off() {
			$models = array(
				array( 'clock', __( 'Appointments', 'wp-easycart' ), __( 'Haircuts, lessons, consultations, tables', 'wp-easycart' ) ),
				array( 'refresh', __( 'Rentals', 'wp-easycart' ), __( 'Bikes, boats, equipment, rooms by the hour', 'wp-easycart' ) ),
				array( 'home', __( 'Stays', 'wp-easycart' ), __( 'Rooms, cabins, campsites, boarding', 'wp-easycart' ) ),
				array( 'users', __( 'Classes and events', 'wp-easycart' ), __( 'Sessions with places, tours, tickets', 'wp-easycart' ) ),
			);
			echo '<section class="ecsd2-card ecbs-switch is-off" id="bk_switch" aria-labelledby="bk_switch_title">';
			$this->card_head( 'bk_switch', 'calendar', __( 'Bookings are off', 'wp-easycart' ), __( 'Most stores never take bookings, so they stay out of your menus until you turn them on.', 'wp-easycart' ) );
			echo '<ul class="ecbs-switch-models">';
			foreach ( $models as $model ) {
				$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $model[0] ) : '';
				echo '<li><span class="ecbs-switch-ic" aria-hidden="true">' . $svg . '</span><b>' . esc_html( $model[1] ) . '</b><span>' . esc_html( $model[2] ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			}
			echo '</ul>';
			echo '<div class="ecbs-switch-act">';
			if ( class_exists( 'wp_easycart_admin_features' ) && wp_easycart_admin_features::can() ) {
				echo wp_easycart_admin_features::switch_button( 'bookings', true, 'settings', __( 'Turn on bookings', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
				if ( class_exists( 'wp_easycart_admin_edition' ) && 'free' === wp_easycart_admin_edition::tier() ) {
					echo '<span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>';
				}
				echo '<span class="ecbs-switch-note">' . esc_html__( 'Adds Bookings to the menu, the Booking and Class pass product types, Reports › Bookings and the booking emails.', 'wp-easycart' ) . '</span>';
			} else {
				echo '<span class="ecbs-switch-note">' . esc_html__( 'Ask a store manager to turn on bookings.', 'wp-easycart' ) . '</span>';
			}
			echo '</div></section>';
		}

		/** Bookings are on: Turn off while the store does not use them, else why they stay on. */
		private function print_switch_on() {
			$why  = wp_easycart_bookings::in_use() ? wp_easycart_bookings::in_use_text() : '';
			$side = self::pill( 'on', __( 'On', 'wp-easycart' ) );
			echo '<section class="ecsd2-card is-quiet ecbs-switch is-on" id="bk_switch" aria-labelledby="bk_switch_title">';
			$this->card_head( 'bk_switch', 'calendar', __( 'Bookings in your admin', 'wp-easycart' ), '' !== $why ? $why : __( 'Turn bookings off to take them out of your menus. Nothing is deleted, and turning them on again brings everything back.', 'wp-easycart' ), $side );
			if ( '' === $why && class_exists( 'wp_easycart_admin_features' ) && wp_easycart_admin_features::can() ) {
				echo '<div class="ecbs-switch-act">' . wp_easycart_admin_features::switch_button( 'bookings', false, 'settings', __( 'Turn off bookings', 'wp-easycart' ), '', 'ecv2-btn' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			}
			echo '</section>';
		}

		/** The plain view at &view=all is the declared page itself. */

		/** Bookings closed: why, and the way back ( trial first on a Free store ). */
		private function print_lock( $state ) {
			$words = array(
				'license' => array( __( 'New bookings are closed', 'wp-easycart' ), __( 'The Pro license has ended. Bookings already made keep working: you can see, move and cancel them. These settings come back with a license.', 'wp-easycart' ) ),
				'update'  => array( __( 'Update WP EasyCart PRO', 'wp-easycart' ), __( 'Bookings need WP EasyCart PRO 6.0.8 or newer.', 'wp-easycart' ) ),
				'pro'     => array( __( 'Bookings are part of Pro', 'wp-easycart' ), __( 'Appointments, classes, rentals, stays and event tickets, each with a calendar shoppers book from, reminders and a policy.', 'wp-easycart' ) ),
			);
			$state = isset( $words[ $state ] ) ? $state : 'pro';
			echo '<section class="ecsd2-card ecbs-lock" id="bk_lock" aria-labelledby="bk_lock_title">';
			$this->card_head( 'bk_lock', 'lock', $words[ $state ][0], $words[ $state ][1] );
			echo '<div class="ecmk-lock">';
			if ( 'update' === $state ) {
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'wp-easycart' ) . '</a>';
			} elseif ( 'license' === $state ) {
				$renew = ( class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'renew_url' ) ) ? wp_easycart_admin_edition::renew_url() : admin_url( 'admin.php?page=wp-easycart-registration' );
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $renew ) . '" target="_blank" rel="noopener">' . esc_html__( 'Renew', 'wp-easycart' ) . '</a>';
			} else {
				$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'bookings', '' ) : '';
				echo '<span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>';
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
			}
			echo '</div></section>';
		}

		/** At a glance: booking products, the next 7 days, requests and refunds waiting. */
		private function print_glance( $facts ) {
			$count = count( $facts['products'] );
			$names = array(
				'appointment' => __( 'appointments', 'wp-easycart' ),
				'rental'      => __( 'rentals', 'wp-easycart' ),
				'stay'        => __( 'stays', 'wp-easycart' ),
				'sessions'    => __( 'sessions', 'wp-easycart' ),
			);
			$kinds = array();
			foreach ( $facts['models'] as $model => $n ) {
				if ( $n ) {
					$kinds[] = number_format_i18n( $n ) . ' ' . ( isset( $names[ $model ] ) ? $names[ $model ] : $model );
				}
			}
			echo '<section class="ecsd2-card" id="bk_glance" aria-labelledby="bk_glance_title">';
			$state = '';
			if ( $count ) {
				$state = 'on' === $facts['engine'] ? self::pill( 'on', __( 'Taking bookings', 'wp-easycart' ) ) : self::pill( 'bad', __( 'New bookings closed', 'wp-easycart' ) );
			}
			$this->card_head( 'bk_glance', 'calendar', __( 'At a glance', 'wp-easycart' ), $kinds ? $this->join( $kinds ) : __( 'No booking products yet.', 'wp-easycart' ), $state );
			echo '<ul class="ecmk-figs ecbs-figs">';
			$figs = array(
				array( number_format_i18n( $facts['on_sale'] ), __( 'booking products on sale', 'wp-easycart' ), '', false ),
				array( number_format_i18n( $facts['today'] ), __( 'bookings today', 'wp-easycart' ), self::list_url(), false ),
				array( number_format_i18n( $facts['upcoming'] ), __( 'in the next 7 days', 'wp-easycart' ), self::list_url(), false ),
				array( number_format_i18n( $facts['requests'] ), __( 'requests waiting', 'wp-easycart' ), $facts['requests'] ? self::list_url( array( 'status' => 'requested' ) ) : '', $facts['requests'] > 0 ),
				array( $this->money( $facts['refund_sum'] ), __( 'refunds owed', 'wp-easycart' ), $facts['refunds'] ? self::order_url( (int) key( $facts['refunds'] ) ) : '', (bool) $facts['refunds'] ),
			);
			foreach ( $figs as $fig ) {
				echo '<li' . ( $fig[3] ? ' class="is-warn"' : '' ) . '>';
				if ( '' !== $fig[2] ) {
					echo '<a href="' . esc_url( $fig[2] ) . '"><b>' . esc_html( $fig[0] ) . '</b><span>' . esc_html( $fig[1] ) . '</span></a>';
				} else {
					echo '<b>' . esc_html( $fig[0] ) . '</b><span>' . esc_html( $fig[1] ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
			if ( ! $count ) {
				echo '<div class="ecmk-links"><a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( self::add_product_url() ) . '">' . esc_html__( 'Add a booking product', 'wp-easycart' ) . '</a></div>';
			}
			echo '</section>';
		}

		/** Holding a time at checkout ( D8 ). */
		private function print_holds( $locked ) {
			$current = wp_easycart_bookings::hold_minutes();
			$choices = self::HOLDS;
			if ( ! in_array( $current, $choices, true ) ) {
				$choices[] = $current;
				sort( $choices );
			}
			$until = wp_date( (string) get_option( 'time_format', 'g:i a' ), time() + $current * MINUTE_IN_SECONDS );
			$hold  = class_exists( 'wp_easycart_booking_cart' ) ? wp_strip_all_tags( wp_easycart_booking_cart::text( 'held_until', array( 'time' => $until ) ) ) : '';
			echo '<section class="ecsd2-card" id="bk_holds" aria-labelledby="bk_holds_title" data-ecsu-key="ec_option_booking_hold_minutes">';
			$this->card_head( 'bk_holds', 'timer', __( 'Holding a time at checkout', 'wp-easycart' ), __( 'A time added to the cart is kept for the shopper while they check out, so it can’t be sold twice.', 'wp-easycart' ), self::pill( 'on', self::minutes_text( $current ) ) );
			echo '<div class="ecac-split"><div class="ecac-col">';
			echo '<span class="ecsd2-label" id="bk_hold_label">' . esc_html__( 'Hold a time for', 'wp-easycart' ) . '</span>';
			echo '<div class="ecsd2-seg" role="group" aria-labelledby="bk_hold_label">';
			foreach ( $choices as $minutes ) {
				$on = (int) $minutes === $current;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-ecsu-set="ec_option_booking_hold_minutes" data-ecsu-value="' . esc_attr( (string) $minutes ) . '" id="bk_hold_' . esc_attr( (string) $minutes ) . '"' . disabled( $locked, true, false ) . '>' . esc_html( self::minutes_text( $minutes ) ) . '</button>';
			}
			echo '</div><span class="ecpr-tip">' . esc_html__( 'Kept going while the checkout page is open, never more than 60 minutes in all. 15 minutes is usual.', 'wp-easycart' ) . '</span>';
			echo '</div><div class="ecac-show ecmk-show"><span class="ecac-show-title">' . esc_html__( 'What shoppers see in the cart', 'wp-easycart' ) . '</span>';
			echo '<div class="ecbs-cartline"><span class="ecbs-thumb" aria-hidden="true"></span><span><b>' . esc_html__( 'Yoga class', 'wp-easycart' ) . ' <em class="ecpr-example-tag">' . esc_html__( 'Example', 'wp-easycart' ) . '</em></b><span>' . esc_html( wp_date( wp_easycart_bookings::day_format(), time() + 2 * DAY_IN_SECONDS ) ) . '</span>';
			if ( '' !== $hold ) {
				echo '<span class="ecbs-held">' . esc_html( $hold ) . '</span>';
			}
			echo '</span></div></div></div></section>';
		}

		/** Reminders ( D14 ). */
		private function print_reminders( $locked ) {
			$first  = (int) self::val( 'ec_option_booking_remind' );
			$second = (int) self::val( 'ec_option_booking_remind_2' );
			$state  = $first || $second ? self::pill( 'on', __( 'On', 'wp-easycart' ) ) : self::pill( 'off', __( 'None', 'wp-easycart' ) );
			echo '<section class="ecsd2-card" id="bk_reminders" aria-labelledby="bk_reminders_title" data-ecsu-key="ec_option_booking_remind ec_option_booking_remind_2">';
			$this->card_head( 'bk_reminders', 'bell', __( 'Reminders', 'wp-easycart' ), __( 'Emails before the time. The largest cut in no-shows comes from these.', 'wp-easycart' ), $state );
			$this->select_row( 'ec_option_booking_remind', __( 'Reminder email', 'wp-easycart' ), $locked );
			$this->select_row( 'ec_option_booking_remind_2', __( 'A second reminder', 'wp-easycart' ), $locked );
			$this->apply_button( 'reminders', $locked );
			echo '</section>';
		}

		/** Request to book ( D7 ). */
		private function print_requests( $facts, $locked ) {
			echo '<section class="ecsd2-card" id="bk_requests" aria-labelledby="bk_requests_title" data-ecsu-key="ec_option_booking_pay_hours">';
			/* translators: %s: number of products */
			$line = $facts['request'] ? sprintf( _n( '%s product asks you to accept each booking.', '%s products ask you to accept each booking.', $facts['request'], 'wp-easycart' ), number_format_i18n( $facts['request'] ) ) : __( 'For products you confirm yourself: the customer pays once you accept.', 'wp-easycart' );
			$this->card_head( 'bk_requests', 'check-circle', __( 'Request to book', 'wp-easycart' ), $line, $facts['requests'] ? self::pill( 'warn', sprintf( /* translators: %s: number of requests */ __( '%s waiting', 'wp-easycart' ), number_format_i18n( $facts['requests'] ) ) ) : '' );
			$this->select_row( 'ec_option_booking_pay_hours', __( 'Time to pay once you accept', 'wp-easycart' ), $locked, __( 'After that the places go back on sale.', 'wp-easycart' ) );
			$this->apply_button( 'requests', $locked );
			echo '</section>';
		}

		/** Changes and cancellations ( D6 ): the policy new products start with, in the words customers read. */
		private function print_policy( $locked ) {
			$online = self::on( 'ec_option_booking_policy_cancel_online' );
			$tiers  = wp_easycart_bookings::parse_tiers( (string) self::val( 'ec_option_booking_policy_cancel' ) );
			$tiers  = null !== $tiers ? $tiers : array(
				array(
					'hours'  => 24,
					'refund' => 100,
				),
			);
			$words  = class_exists( 'wp_easycart_booking_policy' ) ? wp_strip_all_tags( wp_easycart_booking_policy::text( self::store_policy() ) ) : '';
			echo '<section class="ecsd2-card" id="bk_policy" aria-labelledby="bk_policy_title" data-ecsu-key="ec_option_booking_policy_cancel_online ec_option_booking_policy_cancel ec_option_booking_policy_credit ec_option_booking_policy_auto_refund ec_option_booking_policy_move ec_option_booking_policy_move_hours">';
			$this->card_head( 'bk_policy', 'refresh', __( 'Changes and cancellations', 'wp-easycart' ), __( 'What customers may do in My Account. A booking keeps the policy it was sold with.', 'wp-easycart' ) );
			echo '<div class="ecac-split"><div class="ecac-col">';
			$this->switch_row( 'ec_option_booking_policy_cancel_online', __( 'Customers can cancel online', 'wp-easycart' ), __( 'Off: only you cancel a booking.', 'wp-easycart' ), $locked );
			echo '<div class="ecbs-tiers" data-ecsu-part="ec_option_booking_policy_cancel_online"' . ( $online ? '' : ' hidden' ) . '>';
			echo '<span class="ecsd2-label" id="bk_tiers_label">' . esc_html__( 'What a cancellation gives back', 'wp-easycart' ) . '</span>';
			echo '<ol class="ecbs-tier-list" id="bk_tiers" aria-labelledby="bk_tiers_label">';
			foreach ( $tiers as $i => $tier ) {
				self::tier_row( $i, $tier, $locked );
			}
			echo '</ol>';
			echo '<div class="ecbs-tier-tools"><button type="button" class="ecv2-btn ecv2-btn-sm" data-bk-tier-add' . disabled( $locked, true, false ) . '>+ ' . esc_html__( 'Add a step', 'wp-easycart' ) . '</button><span class="ecpr-tip">' . esc_html__( 'After the last step a booking can’t be cancelled online. 0 hours: until the time itself.', 'wp-easycart' ) . '</span></div>';
			$this->switch_row( 'ec_option_booking_policy_credit', __( 'Give store credit, not money', 'wp-easycart' ), __( 'A cancellation in time gets a gift card for what comes back.', 'wp-easycart' ), $locked );
			$this->switch_row( 'ec_option_booking_policy_auto_refund', __( 'Refund automatically', 'wp-easycart' ), __( 'Through Stripe, Square or PayPal as soon as the customer cancels. Off: the refund waits for you on the order.', 'wp-easycart' ), $locked );
			echo '</div>';
			$this->switch_row( 'ec_option_booking_policy_move', __( 'Customers can move a booking', 'wp-easycart' ), __( 'To another time at the same price, keeping the order and the payment.', 'wp-easycart' ), $locked );
			echo '<div data-ecsu-part="ec_option_booking_policy_move"' . ( self::on( 'ec_option_booking_policy_move' ) ? '' : ' hidden' ) . '>';
			$this->select_row( 'ec_option_booking_policy_move_hours', __( 'Until', 'wp-easycart' ), $locked );
			echo '</div>';
			$this->apply_button( 'policy', $locked );
			echo '</div><div class="ecac-show ecmk-show"><span class="ecac-show-title">' . esc_html__( 'What customers read beside Place order', 'wp-easycart' ) . '</span>';
			echo '<p class="ecbs-policy-words" id="bk_policy_words">' . esc_html( $words ) . '</p>';
			echo '<span class="ecpr-tip">' . esc_html__( 'On each booking’s cart line, the confirmation page and the receipt.', 'wp-easycart' ) . '</span>';
			echo '</div></div></section>';
		}

		/**
		 * One cancellation step's row.
		 *
		 * @param int   $i      Position.
		 * @param array $tier   hours, refund.
		 * @param bool  $locked No changes.
		 */
		private static function tier_row( $i, $tier, $locked ) {
			$id = 'bk_tier_' . (int) $i;
			echo '<li class="ecbs-tier">';
			echo '<label class="ecbs-tier-field"><span class="screen-reader-text">' . esc_html__( 'Hours before', 'wp-easycart' ) . '</span><input type="number" class="ecsd2-input ecbs-num" id="' . esc_attr( $id . '_h' ) . '" min="0" max="8760" step="1" value="' . esc_attr( (string) (int) $tier['hours'] ) . '" data-bk-tier="hours"' . disabled( $locked, true, false ) . ' /><span>' . esc_html__( 'hours before or more', 'wp-easycart' ) . '</span></label>';
			echo '<span class="ecbs-arrow" aria-hidden="true">→</span>';
			echo '<label class="ecbs-tier-field"><span class="screen-reader-text">' . esc_html__( 'Refund ( % )', 'wp-easycart' ) . '</span><input type="number" class="ecsd2-input ecbs-num" id="' . esc_attr( $id . '_r' ) . '" min="0" max="100" step="5" value="' . esc_attr( (string) (int) $tier['refund'] ) . '" data-bk-tier="refund"' . disabled( $locked, true, false ) . ' /><span>' . esc_html__( '% back', 'wp-easycart' ) . '</span></label>';
			echo '<button type="button" class="ecbs-tier-remove" data-bk-tier-remove aria-label="' . esc_attr__( 'Remove this step', 'wp-easycart' ) . '"' . disabled( $locked, true, false ) . '>×</button>';
			echo '</li>';
		}

		/** The EU exemption ( D12 ). */
		private function print_withdrawal( $facts, $locked ) {
			$on      = self::on( 'ec_option_booking_eu_exempt' );
			$enabled = class_exists( 'wp_easycart_withdrawals' ) && wp_easycart_withdrawals::enabled();
			echo '<section class="ecsd2-card" id="bk_withdrawal" aria-labelledby="bk_withdrawal_title" data-ecsu-key="ec_option_booking_eu_exempt">';
			$this->card_head( 'bk_withdrawal', 'scale', __( 'EU right of withdrawal', 'wp-easycart' ), __( 'EU law lets leisure, stays, car hire and catering on a set date skip the 14 days ( Art. 16(l) ). A default, not legal advice.', 'wp-easycart' ), $enabled ? '' : self::pill( 'off', __( 'Withdrawal button off', 'wp-easycart' ) ) );
			$this->switch_row( 'ec_option_booking_eu_exempt', __( 'Mark new stays, rentals and sessions as exempt', 'wp-easycart' ), __( 'Appointments keep the right: a consultation is a service it still covers.', 'wp-easycart' ), $locked );
			if ( $facts['eu_missing'] ) {
				echo '<div class="ecbs-apply"><button type="button" class="ecv2-btn ecv2-btn-sm" data-bk-exempt' . disabled( $locked, true, false ) . '>';
				/* translators: %s: number of products */
				echo esc_html( sprintf( _n( 'Mark %s product exempt now', 'Mark %s products exempt now', count( $facts['eu_missing'] ), 'wp-easycart' ), number_format_i18n( count( $facts['eu_missing'] ) ) ) );
				echo '</button><span class="ecpr-tip">' . esc_html( $this->join( array_slice( array_values( $facts['eu_missing'] ), 0, 3 ) ) . ( count( $facts['eu_missing'] ) > 3 ? ' …' : '' ) ) . '</span></div>';
			}
			if ( ! $enabled ) {
				echo '<p class="ecpr-tip">' . esc_html__( 'Your EU withdrawal button is off, so nothing changes for shoppers until you switch it on in Settings › Checkout.', 'wp-easycart' ) . '</p>';
			}
			echo '</section>';
		}

		/** The words shoppers read ( D22 ). */
		private function print_words() {
			$keys  = array( 'book_button', 'reserve_button', 'book_place_button', 'tickets_button' );
			$chips = array();
			foreach ( $keys as $key ) {
				$chips[] = class_exists( 'wp_easycart_booking_cart' ) ? wp_strip_all_tags( wp_easycart_booking_cart::text( $key ) ) : '';
			}
			$url = add_query_arg( 'find', rawurlencode( 'booking' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' ) );
			echo '<section class="ecsd2-card" id="bk_words" aria-labelledby="bk_words_title">';
			$this->card_head( 'bk_words', 'message', __( 'Words shoppers read', 'wp-easycart' ), __( 'Each model has its own button words; every phrase and email is in your languages.', 'wp-easycart' ) );
			echo '<ul class="ecbs-words">';
			foreach ( array_filter( $chips ) as $chip ) {
				echo '<li><span class="ecbs-word">' . esc_html( $chip ) . '</span></li>';
			}
			echo '</ul>';
			echo '<p class="ecpr-tip">' . esc_html__( 'A product can have its own button words in its Booking section.', 'wp-easycart' ) . '</p>';
			echo '<div class="ecmk-links"><a class="ecv2-btn" href="' . esc_url( $url ) . '">' . esc_html__( 'Change the words', 'wp-easycart' ) . '</a></div>';
			echo '</section>';
		}

		/** WP-Cron ( D14 ): the reminder job on time. */
		private function print_cron() {
			$cron = self::cron_state();
			if ( 'ok' === $cron['state'] ) {
				$pill = self::pill( 'on', __( 'On time', 'wp-easycart' ) );
				$line = $cron['disabled'] ? __( 'Your server’s own scheduler runs the reminder job every 15 minutes.', 'wp-easycart' ) : __( 'WordPress runs the reminder job every 15 minutes, when the site has visitors.', 'wp-easycart' );
			} elseif ( 'late' === $cron['state'] ) {
				$pill = self::pill( 'warn', __( 'Late', 'wp-easycart' ) );
				/* translators: %s: such as 45 minutes */
				$line = sprintf( __( 'The reminder job is %s behind: WordPress’s scheduler only runs when someone visits.', 'wp-easycart' ), self::minutes_text( $cron['late'] ) );
			} else {
				$pill = self::pill( 'warn', __( 'Not scheduled', 'wp-easycart' ) );
				$line = __( 'The reminder job isn’t scheduled. Open any admin page to set it up again.', 'wp-easycart' );
			}
			echo '<section class="ecsd2-card" id="bk_cron" aria-labelledby="bk_cron_title">';
			$this->card_head( 'bk_cron', 'activity', __( 'Reminders on time', 'wp-easycart' ), $line, $pill );
			if ( 'ok' !== $cron['state'] ) {
				echo '<div class="ecmk-links"><a class="ecv2-btn" href="' . esc_url( self::CRON_GUIDE ) . '" target="_blank" rel="noopener">' . esc_html__( 'Run WP-Cron from your server', 'wp-easycart' ) . '</a></div>';
			}
			echo '</section>';
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_bookings', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_bookings_fix', array( __CLASS__, 'admin_fix' ) );
		}

		/**
		 * Mark every stay, rental and sessions product "No right of withdrawal ( EU )".
		 *
		 * @return int Products changed.
		 */
		public static function mark_exempt() {
			global $wpdb;
			$facts = self::facts();
			if ( ! $facts['eu_missing'] || (int) get_option( 'ec_option_db_new_version' ) < 124 ) {
				return 0;
			}
			$changed = 0;
			foreach ( array_keys( $facts['eu_missing'] ) as $product_id ) {
				if ( $wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET no_withdrawal = 1 WHERE product_id = %d AND no_withdrawal = 0', (int) $product_id ) ) ) {
					++$changed;
					if ( class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
						wp_easycart_product_writer::updated( (int) $product_id );
					} else {
						do_action( 'wpeasycart_product_updated', (int) $product_id );
					}
				}
			}
			if ( $changed && class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			self::forget();
			return $changed;
		}

		/** Worth a look's fixes ( admin-post ). */
		public static function admin_fix() {
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next, with the fix in the nonce.
			check_admin_referer( 'wp-easycart-setup-bookings-fix-' . $fix );
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) && ! current_user_can( 'wpec_manager' ) ) {
				wp_die( esc_html__( 'You can’t change these settings.', 'wp-easycart' ) );
			}
			$done = 0;
			if ( 'exempt' === $fix && 'on' === self::engine_state() ) {
				$done = self::mark_exempt();
			}
			wp_safe_redirect( add_query_arg( 'bk_done', $fix . ':' . $done, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}

		/** AJAX ecv2_setup_bookings: do=set ( a card's setting ) | tiers ( the cancellation steps ) | apply ( a part on every product ) | exempt. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			if ( 'on' !== self::engine_state() ) {
				wp_send_json_error( array( 'message' => __( 'Your plan doesn’t include that yet.', 'wp-easycart' ) ) );
			}
			self::declaration();
			if ( 'set' === $do || 'tiers' === $do ) {
				if ( 'tiers' === $do ) {
					$key   = 'ec_option_booking_policy_cancel';
					$raw   = isset( $_POST['tiers'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['tiers'] ) ), true ) : array();
					$parts = array();
					foreach ( is_array( $raw ) ? $raw : array() as $tier ) {
						if ( is_array( $tier ) && isset( $tier['hours'], $tier['refund'] ) && is_numeric( $tier['hours'] ) && is_numeric( $tier['refund'] ) ) {
							$parts[] = (int) $tier['hours'] . '=' . (int) $tier['refund'];
						}
					}
					if ( ! $parts ) {
						wp_send_json_error( array( 'message' => __( 'Keep at least one step, or switch off online cancellation.', 'wp-easycart' ) ) );
					}
					$value = implode( ',', $parts );
				} else {
					$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
				}
				if ( ! in_array( $key, self::DRAWN, true ) ) {
					wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
				}
				$done = self::save_field( self::PAGE, $key, $value );
				if ( class_exists( 'wp_easycart_settings_history' ) ) {
					wp_easycart_settings_history::commit( 'setup-bookings' );
				}
				self::forget();
				if ( is_wp_error( $done ) ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				$out = array( 'message' => __( 'Saved. New booking products start with it.', 'wp-easycart' ) );
				if ( 'ec_option_booking_hold_minutes' === $key || 'ec_option_booking_eu_exempt' === $key ) {
					$out['message'] = __( 'Saved.', 'wp-easycart' );
				}
				if ( is_string( $done ) && '' !== $done ) {
					$out['warning'] = $done;
				}
				wp_send_json_success( $out );
			}
			if ( 'apply' === $do ) {
				$part = isset( $_POST['part'] ) ? sanitize_key( wp_unslash( $_POST['part'] ) ) : '';
				if ( ! isset( wp_easycart_bookings::DEFAULT_PARTS[ $part ] ) ) {
					wp_send_json_error( array( 'message' => __( 'That can’t be changed here.', 'wp-easycart' ) ) );
				}
				$changed = wp_easycart_bookings::apply_store_defaults( array( $part ) );
				self::forget();
				wp_send_json_success(
					array(
						/* translators: %s: number of products */
						'message' => $changed ? sprintf( _n( 'Done: %s booking product changed.', 'Done: %s booking products changed.', $changed, 'wp-easycart' ), number_format_i18n( $changed ) ) : __( 'Every booking product already had it.', 'wp-easycart' ),
					)
				);
			}
			if ( 'exempt' === $do ) {
				$changed = self::mark_exempt();
				wp_send_json_success(
					array(
						/* translators: %s: number of products */
						'message' => sprintf( _n( 'Done: %s product marked exempt.', 'Done: %s products marked exempt.', $changed, 'wp-easycart' ), number_format_i18n( $changed ) ),
					)
				);
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_send_json_error( array( 'message' => __( 'That can’t be changed here.', 'wp-easycart' ) ) );
		}
	}

	wp_easycart_admin_setup_bookings::init();

endif;
