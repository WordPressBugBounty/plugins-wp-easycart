<?php
/**
 * Bookings ( 6.0.8, the bookings plan ).
 *
 * A booking is a time, some places and maybe a resource, and it always belongs to an order line ( D5 ). WP EasyCart keeps the booking
 * tables and shows bookings already made: their settings read back, their words on cart lines, orders, emails and My Account, the
 * .ics file and the privacy tools. Finding times, pricing, holding and changing bookings is WP EasyCart PRO's engine
 * ( wp_easycart_booking_engine ); a store without it keeps every booking it has ( D1, D2 ).
 *
 * Four models ( D3 ): appointment ( a set length at a time the customer picks ), rental ( a start and how long, in blocks ), stay
 * ( check-in and check-out dates ) and sessions ( dates and times the store sets ). Times are stored in UTC and shown in the store's
 * own time zone ( D11 ).
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_bookings' ) ) :

	/**
	 * The booking tables, read back.
	 */
	class wp_easycart_bookings {

		/** The EC_UPGRADE_DB that made the tables. */
		const DB = 143;

		/** The bookings switch ( 6.0.8 ): '1' once the store turns bookings on; never saved = off. */
		const OPTION_ENABLED = 'ec_option_bookings_enabled';

		/** What the store has that takes bookings, kept ( products, upcoming, until, at ). */
		const USAGE_OPTION = 'wp_easycart_bookings_usage';

		/** PR 9a: the second resource group ( ec_booking_product_resource.resource_group ). */
		const DB_GROUPS = 154;

		/** PR 6b: waitlists ( ec_booking_waitlist ). */
		const DB_WAITLIST = 155;

		/** PR 9b: an option every booking event writes, so a report about bookings knows to draw again. */
		const CHANGED_OPTION = 'wp_easycart_bookings_changed';

		/** The settings format written into ec_product.booking_settings. */
		const VERSION = 1;

		/** The four models. */
		const MODELS = array( 'appointment', 'rental', 'stay', 'sessions' );

		/** Every status a booking can have. */
		const STATUSES = array( 'held', 'requested', 'booked', 'cancelled', 'done', 'no_show', 'expired' );

		/** The statuses that take places ( a held one only until its hold ends ). */
		const COUNTED = array( 'held', 'requested', 'booked' );

		/** The longest a booking may run, in days: clash queries look this far back. */
		const MAX_DAYS = 60;

		/** PR 6a: the kinds of question a booking asks each guest ( WP EasyCart PRO cleans and checks them as checkout fields ). */
		const QUESTION_TYPES = array( 'text', 'textarea', 'select', 'radio', 'checkbox', 'checkboxes', 'number', 'date', 'email', 'phone' );

		/** The most questions a booking product asks. */
		const QUESTIONS_MAX = 20;

		/** The tables, as the 6.0.8 upgrade step makes them. */
		const TABLES = array( 'ec_booking', 'ec_booking_use', 'ec_booking_session', 'ec_booking_resource', 'ec_booking_product_resource', 'ec_booking_availability', 'ec_booking_attendee' );

		/*
		 * PR 4d: the store's defaults ( Settings › Bookings ). A booking product starts with them and keeps its own once saved; the
		 * hold time ( ec_option_booking_hold_minutes ) is read by WP EasyCart PRO's engine for every hold.
		 */

		/** How long a time is held while the shopper checks out, in minutes ( 5–60, D8 ). */
		const OPTION_HOLD = 'ec_option_booking_hold_minutes';

		/** The reminder email, hours before the time ( 0 = none ). */
		const OPTION_REMIND = 'ec_option_booking_remind';

		/** A second, nearer reminder, hours before ( 0 = none ). */
		const OPTION_REMIND_2 = 'ec_option_booking_remind_2';

		/** Hours a customer has to pay once a request is accepted. */
		const OPTION_PAY_HOURS = 'ec_option_booking_pay_hours';

		/** Whether customers may cancel a booking themselves ( '1' | '0' ). */
		const OPTION_CANCEL_ONLINE = 'ec_option_booking_policy_cancel_online';

		/** The cancellation tiers: "hours=refund percent" entries joined by commas ( "48=100,24=50" ). */
		const OPTION_CANCEL = 'ec_option_booking_policy_cancel';

		/** Whether customers may move a booking themselves ( '1' | '0' ). */
		const OPTION_MOVE = 'ec_option_booking_policy_move';

		/** How long before the time a customer may move it, in hours. */
		const OPTION_MOVE_HOURS = 'ec_option_booking_policy_move_hours';

		/** A cancellation gives store credit in place of money ( '1' | '0' ). */
		const OPTION_CREDIT = 'ec_option_booking_policy_credit';

		/** A cancellation is refunded at once through Stripe, Square or PayPal ( '1' | '0' ). */
		const OPTION_AUTO_REFUND = 'ec_option_booking_policy_auto_refund';

		/** New stay, rental and sessions products are marked "No right of withdrawal ( EU )" ( D12; '1' | '0' ). */
		const OPTION_EU_EXEMPT = 'ec_option_booking_eu_exempt';

		/** The models whose products default to the EU exemption ( Art. 16(l): leisure, accommodation, car hire on a set date ). */
		const EU_EXEMPT_MODELS = array( 'rental', 'stay', 'sessions' );

		/**
		 * 6.0.9 ( D5 of the booking editor plan ): the parts of a product's settings
		 * that can follow Settings › Bookings, and their keys ( policy's are inside settings['policy'], the rest at the top ). A product
		 * whose settings say follow[ part ] reads that part from the store's settings each time, so a change on Settings › Bookings
		 * reaches it; the no-show and late-cancel fees are always the product's own ( the store sets none ).
		 */
		const FOLLOW_PARTS = array(
			'policy' => array( 'cancel', 'credit', 'move_hours', 'auto_refund' ),
			'remind' => array( 'remind', 'remind_2' ),
		);

		/** Which follow part each DEFAULT_PARTS part is ( apply_store_defaults() makes those products follow the store ). */
		const FOLLOW_OF = array(
			'reminders' => 'remind',
			'policy'    => 'policy',
		);

		/**
		 * Rows read this request, by booking id.
		 *
		 * @var array
		 */
		private static $rows = array();

		/**
		 * Product rows read this request, by product id ( forget() clears them, so a save is read back ).
		 *
		 * @var array
		 */
		private static $products = array();

		/**
		 * The answer of enabled() this request.
		 *
		 * @var bool|null
		 */
		private static $enabled = null;

		/**
		 * The answer of usage() this request.
		 *
		 * @var array|null
		 */
		private static $usage = null;

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
			/* PR 4: every booking made, moved or cancelled writes a line on its order's timeline, whoever did it ( staff, the customer ). */
			add_action( 'wp_easycart_booking_created', array( __CLASS__, 'log_created' ), 5, 3 );
			add_action( 'wp_easycart_booking_changed', array( __CLASS__, 'log_changed' ), 5, 3 );
			add_action( 'wp_easycart_booking_cancelled', array( __CLASS__, 'log_cancelled' ), 5, 3 );
			add_action( 'wp_easycart_booking_approved', array( __CLASS__, 'log_approved' ), 5, 3 ); /* PR 4b */
			/* The bookings switch: a product or a booking changed, so what the store uses is read again. */
			foreach ( array( 'wpeasycart_product_added', 'wpeasycart_product_updated', 'wp_easycart_product_updated', 'wpeasycart_product_deleted', 'wpeasycart_product_duplicated', 'wpeasycart_product_restored', 'wpeasycart_product_activated', 'wpeasycart_product_deactivated', 'wp_easycart_import_finished', 'wp_easycart_booking_created', 'wp_easycart_booking_changed', 'wp_easycart_booking_cancelled', 'wp_easycart_booking_approved' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'forget_usage' ) );
			}
		}

		/**
		 * The tables exist ( the 6.0.8 step ran ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * PR 9a: a product's resource links say their group ( ec_booking_product_resource.resource_group, EC_UPGRADE_DB 154 ).
		 *
		 * @return bool
		 */
		public static function groups_ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB_GROUPS;
		}

		/**
		 * PR 6b: the waitlist table is there ( EC_UPGRADE_DB 155 ).
		 *
		 * @return bool
		 */
		public static function waitlist_ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB_WAITLIST;
		}

		/* ---------------------------------------------------------------- The bookings switch ( 6.0.8 ) */

		/**
		 * Whether the store takes bookings, so the admin shows them: the switch is on ( Settings › Bookings, the Settings home's More
		 * features, the product builder ), or the store has a booking product switched on or a booking still to come ( in_use() ). Most
		 * stores never take bookings, so Bookings in the menu, the Booking and Class pass product types, the builder's booking kinds,
		 * Reports › Bookings, the Booking emails, the admin search's booking screens, the AI assistants' booking tools and WP EasyCart
		 * PRO's booking jobs wait for it. Bookings already made always show where they belong ( their order, My Account ).
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function enabled() {
			if ( null === self::$enabled ) {
				$on = self::ready() && ( self::switched_on() || self::in_use() );
				/**
				 * The store takes bookings.
				 *
				 * @since 6.0.8
				 * @param bool $on The switch is on, or a booking product or a booking to come.
				 */
				self::$enabled = (bool) apply_filters( 'wp_easycart_bookings_enabled', $on );
			}
			return self::$enabled;
		}

		/**
		 * The switch itself is on.
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function switched_on() {
			return '1' === (string) get_option( self::OPTION_ENABLED, '0' );
		}

		/**
		 * The store uses bookings now, so they can't be turned off: a booking product or class pass is switched on, or a booking
		 * requested or booked has not ended.
		 *
		 * @since 6.0.8
		 * @param bool $fresh Read it again.
		 * @return bool
		 */
		public static function in_use( $fresh = false ) {
			$usage = self::usage( $fresh );
			/**
			 * The store uses bookings now.
			 *
			 * @since 6.0.8
			 * @param bool  $in_use A booking product switched on or a booking to come.
			 * @param array $usage  products, upcoming, until.
			 */
			return (bool) apply_filters( 'wp_easycart_bookings_in_use', $usage['products'] > 0 || $usage['upcoming'] > 0, $usage );
		}

		/**
		 * What takes bookings: switched-on booking products and class passes, and bookings requested or booked that have not ended
		 * ( until = the last one's end, UTC ). Kept in an option, so no query runs on every page: read again when a product or a booking
		 * changes ( forget_usage() ), a day after it was read, and once the last booking to come has ended.
		 *
		 * @since 6.0.8
		 * @param bool $fresh Read it again.
		 * @return array products, upcoming, until, at.
		 */
		public static function usage( $fresh = false ) {
			global $wpdb;
			$empty = array(
				'products' => 0,
				'upcoming' => 0,
				'until'    => 0,
				'at'       => 0,
			);
			if ( ! self::ready() ) {
				return $empty;
			}
			if ( ! $fresh && null !== self::$usage ) {
				return self::$usage;
			}
			$now  = time();
			$kept = $fresh ? null : get_option( self::USAGE_OPTION, null );
			if ( is_array( $kept ) && isset( $kept['products'], $kept['upcoming'], $kept['until'], $kept['at'] ) && (int) $kept['at'] > $now - DAY_IN_SECONDS && (int) $kept['at'] <= $now && ! ( (int) $kept['upcoming'] > 0 && (int) $kept['until'] <= $now ) ) {
				self::$usage = array_map( 'intval', array_intersect_key( $kept, $empty ) );
				return self::$usage;
			}
			$passes      = (int) get_option( 'ec_option_db_new_version' ) >= 153 ? ' OR is_booking_pass = 1' : '';
			$products    = (int) $wpdb->get_var( 'SELECT COUNT( product_id ) FROM ec_product WHERE activate_in_store = 1 AND ( is_booking_type = 1' . $passes . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed column list.
			$row         = $wpdb->get_row( "SELECT COUNT( booking_id ) AS upcoming, MAX( ends_at ) AS until FROM ec_booking WHERE status IN ( 'requested', 'booked' ) AND ends_at > UTC_TIMESTAMP()" );
			$upcoming    = $row ? (int) $row->upcoming : 0;
			$until       = $row && $upcoming && $row->until ? (int) strtotime( $row->until . ' UTC' ) : 0;
			self::$usage = array(
				'products' => $products,
				'upcoming' => $upcoming,
				'until'    => $until,
				'at'       => $now,
			);
			update_option( self::USAGE_OPTION, self::$usage, true );
			return self::$usage;
		}

		/**
		 * A product or a booking changed: usage() and enabled() read again.
		 *
		 * @since 6.0.8
		 */
		public static function forget_usage() {
			self::$usage   = null;
			self::$enabled = null;
			delete_option( self::USAGE_OPTION );
		}

		/**
		 * Turn bookings on or off. Off is refused while the store uses them ( in_use() ): customers could still book with no Bookings
		 * screen to see them.
		 *
		 * @since 6.0.8
		 * @param bool   $on     On.
		 * @param string $source Where ( settings, builder, home, … ).
		 * @return true|WP_Error
		 */
		public static function set_enabled( $on, $source = 'settings' ) {
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_bookings_not_ready', __( 'Bookings need the WP EasyCart database update first. Open Store Status to run it.', 'wp-easycart' ) );
			}
			if ( ! $on && self::in_use( true ) ) {
				return new WP_Error( 'wp_easycart_bookings_in_use', self::in_use_text() );
			}
			update_option( self::OPTION_ENABLED, $on ? '1' : '0', true );
			self::$enabled = null;
			/**
			 * Bookings were turned on or off.
			 *
			 * @since 6.0.8
			 * @param bool   $on     On.
			 * @param string $source Where.
			 */
			do_action( 'wp_easycart_bookings_switched', (bool) $on, (string) $source );
			return true;
		}

		/**
		 * Why bookings stay on, in words: "Bookings stay on while 2 booking products are switched on and 5 bookings are still to come."
		 *
		 * @since 6.0.8
		 * @return string '' when the store does not use them.
		 */
		public static function in_use_text() {
			$usage    = self::usage();
			/* translators: %s: how many booking products. */
			$products = sprintf( _n( '%s booking product is switched on', '%s booking products are switched on', $usage['products'], 'wp-easycart' ), number_format_i18n( $usage['products'] ) );
			/* translators: %s: how many bookings. */
			$upcoming = sprintf( _n( '%s booking is still to come', '%s bookings are still to come', $usage['upcoming'], 'wp-easycart' ), number_format_i18n( $usage['upcoming'] ) );
			if ( $usage['products'] > 0 && $usage['upcoming'] > 0 ) {
				/* translators: 1: "2 booking products are switched on", 2: "5 bookings are still to come". */
				return sprintf( __( 'Bookings stay on while %1$s and %2$s.', 'wp-easycart' ), $products, $upcoming );
			}
			if ( $usage['products'] > 0 || $usage['upcoming'] > 0 ) {
				/* translators: %s: "2 booking products are switched on" or "5 bookings are still to come". */
				return sprintf( __( 'Bookings stay on while %s.', 'wp-easycart' ), $usage['products'] > 0 ? $products : $upcoming );
			}
			return '';
		}

		/**
		 * Whether a product sells bookings.
		 *
		 * @param object|array|int $product A product row, ec_product, its array, or an id.
		 * @return bool
		 */
		public static function is_booking( $product ) {
			if ( is_numeric( $product ) ) {
				$product = self::product_row( (int) $product );
			}
			if ( is_array( $product ) ) {
				$product = (object) $product;
			}
			return is_object( $product ) && ! empty( $product->is_booking_type );
		}

		/**
		 * A product's row with the booking columns ( cached for the request ).
		 *
		 * @param int $product_id Product id.
		 * @return object|null
		 */
		public static function product_row( $product_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || ! self::ready() ) {
				return null;
			}
			if ( ! array_key_exists( $product_id, self::$products ) ) {
				self::$products[ $product_id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, model_number, price, is_booking_type, booking_settings, post_id FROM ec_product WHERE product_id = %d', $product_id ) );
			}
			return self::$products[ $product_id ];
		}

		/**
		 * The defaults a model starts with ( the product builder's kinds change some of them ).
		 *
		 * @param string $model A MODELS key.
		 * @return array
		 */
		public static function defaults( $model = 'appointment' ) {
			$model = in_array( $model, self::MODELS, true ) ? $model : 'appointment';
			$base  = array(
				'v'             => self::VERSION,
				'model'         => $model,
				'length'        => 60,
				'interval'      => 30,
				'unit'          => 'hour',
				'block'         => 1,
				'min_blocks'    => 1,
				'max_blocks'    => 8,
				'tiers'         => array(),
				'checkin'       => '15:00',
				'checkout'      => '11:00',
				'min_nights'    => 1,
				'max_nights'    => 30,
				'no_arrival'    => array(),
				'no_departure'  => array(),
				'prep_days'     => 0,
				'across_closed' => false,
				'places'        => 1,
				'per'           => 'booking',
				'people'        => array(),
				'people_min'    => 1,
				'people_max'    => 0,
				'max_per_order' => 0,
				'rules'         => array(),
				'fee'           => 0,
				'fee_label'     => '',
				'resources'     => 'none',
				'resources2'    => 'none', /* PR 9a: a second resource every booking also takes ( a guide and a boat ) */
				'group_names'   => array( /* PR 9a: what each group is called ( Guide, Boat ); '' = the store's words */
					1 => '',
					2 => '',
				),
				'hours'         => 'store',
				'location_id'   => 0,
				'notice'        => 120,
				'window'        => 60,
				'cutoff'        => 0,
				'buffer_before' => 0,
				'buffer_after'  => 0,
				'confirm'       => 'instant',
				'pay_hours'     => 24,
				'remind'        => 24, /* PR 4b ( D14 ): hours before the time for the reminder email, 0 = none */
				'remind_2'      => 0,  /* a second, nearer reminder ( 2 hours is usual ), 0 = none */
				'policy'        => array(
					'cancel'      => array(
						array(
							'hours'  => 24,
							'refund' => 100,
						),
					),
					'credit'      => false,
					'move_hours'  => 12,
					'auto_refund' => false,
					'no_show'     => array( /* PR 7: what a no-show costs ( percent of the booking's price or an amount; 0 = nothing ) */
						'type'  => 'percent',
						'value' => 0,
					),
					'late_cancel' => array( /* PR 7: what a cancellation after the last refund time costs, when staff cancel it as late */
						'type'  => 'percent',
						'value' => 0,
					),
				),
				'attendees'     => 'none',
				'button'        => '',
				'series'        => array(
					'mode' => 'dropin',
					'late' => 'full',
				),
				'timetable'     => array(),
				'horizon'       => 90,
				'virtual'       => false,
				'tickets'       => false, /* PR 5 ( D16 ): a ticket with a QR code per guest named, else one per booking, checked in at the door */
				'questions'     => array(), /* PR 6a: questions each guest answers in the picker ( key, type, label, options, required, help ) */
				'waiver'        => array( /* PR 6a: a waiver each guest signs by typing a name ( the name and the time are kept ) */
					'on'    => false,
					'title' => '',
					'text'  => '',
				),
				'deposit'       => array( /* PR 7 ( D17 ): part of the price at checkout, the rest by a due date */
					'on'         => false,
					'type'       => 'percent', /* percent | amount ( per booking ) */
					'value'      => 25,
					'due_days'   => 7,         /* the rest is due this many days before the start */
					'autocharge' => false,     /* Stripe: charge the card used at checkout on the due date */
					'let_go'     => false,     /* cancel the booking when the rest isn't paid by the due date */
				),
				'damage'        => array( /* PR 7: a refundable deposit charged with the booking, returned after it */
					'amount' => 0,
					'label'  => '',
				),
				'repeat'        => array( /* PR 8b: an appointment booked every week or every few weeks, a number of times, in one order */
					'on'    => false,
					'every' => array( 1, 2 ), /* the weeks between appointments a customer may choose */
					'max'   => 12,            /* the most times */
				),
				'members'       => array( /* PR 8 ( D18 ): members of chosen subscription plans book one place free or at their own price */
					'on'       => false,
					'products' => array(),   /* the subscription products whose active subscribers are members */
					'price'    => 'free',    /* free | percent ( off the usual price ) | amount ( their own price for one place ) */
					'value'    => 0,
					'limit'    => 0,         /* bookings a month at the member price, counted across the products of one subscription; 0 = no limit */
				),
				'waitlist'      => array( /* PR 6b: a full session or time takes a waitlist ( sessions, appointments, rentals by the hour ) */
					'on'         => false,
					'mode'       => 'next', /* next: the next in line gets the place held for them | all: everyone waiting is told, the first to book gets it */
					'hold_hours' => 4,      /* how long an offered place is held ( next ) */
					'stop_hours' => 2,      /* no offers this long before the start */
					'max'        => 0,      /* people waiting for one time at most; 0 = no limit */
				),
				'follow'        => array( /* 6.0.9 ( D5 ): a new product's refunds and reminders follow Settings › Bookings ( FOLLOW_PARTS ) */
					'policy' => true,
					'remind' => true,
				),
			);
			$base = self::with_store_defaults( $base );
			switch ( $model ) {
				case 'rental':
					$base['interval']     = 60;
					$base['buffer_after'] = 30;
					$base['per']          = 'block';
					$base['checkin']      = '09:00'; /* pick-up and return times for day and week rentals */
					$base['checkout']     = '17:00';
					break;
				case 'stay':
					$base['per']        = 'block';
					$base['min_nights'] = 2;
					$base['notice']     = 0;
					$base['window']     = 365;
					break;
				case 'sessions':
					$base['places'] = 10;
					$base['per']    = 'person';
					$base['notice'] = 0;
					$base['cutoff'] = 60;
					$base['tickets'] = true;
					break;
			}
			return $base;
		}

		/**
		 * PR 4d: the built-in defaults with the store's own from Settings › Bookings ( reminders, the time to pay, the policy ). Only
		 * what the store saved changes anything, so a store that never opened the page starts products as before.
		 *
		 * @param array $base The built-in defaults.
		 * @return array
		 */
		public static function with_store_defaults( $base ) {
			$int = function ( $option, $min, $max ) {
				$value = get_option( $option, null );
				return ( null !== $value && '' !== $value && is_numeric( $value ) ) ? max( $min, min( $max, (int) $value ) ) : null;
			};
			foreach ( array(
				'remind'    => array( self::OPTION_REMIND, 0, 168 ),
				'remind_2'  => array( self::OPTION_REMIND_2, 0, 48 ),
				'pay_hours' => array( self::OPTION_PAY_HOURS, 1, 720 ),
			) as $key => $spec ) {
				$value = $int( $spec[0], $spec[1], $spec[2] );
				if ( null !== $value ) {
					$base[ $key ] = $value;
				}
			}
			if ( '0' === (string) get_option( self::OPTION_CANCEL_ONLINE, '' ) ) {
				$base['policy']['cancel'] = array(); /* "can't be cancelled online" */
			} else {
				$tiers = self::parse_tiers( get_option( self::OPTION_CANCEL, '' ) );
				if ( null !== $tiers ) {
					$base['policy']['cancel'] = $tiers;
				}
			}
			$move = get_option( self::OPTION_MOVE, null );
			if ( null !== $move && '' !== $move ) {
				if ( '1' === (string) $move ) {
					$hours                        = $int( self::OPTION_MOVE_HOURS, 0, 24 * 365 );
					$base['policy']['move_hours'] = null !== $hours ? $hours : $base['policy']['move_hours'];
				} else {
					$base['policy']['move_hours'] = -1;
				}
			}
			foreach ( array(
				'credit'      => self::OPTION_CREDIT,
				'auto_refund' => self::OPTION_AUTO_REFUND,
			) as $key => $option ) {
				$value = get_option( $option, null );
				if ( null !== $value && '' !== $value ) {
					$base['policy'][ $key ] = '1' === (string) $value;
				}
			}
			/**
			 * The defaults a new booking product starts with, the store's own applied.
			 *
			 * @since 6.0.8
			 * @param array $base Defaults.
			 */
			return (array) apply_filters( 'wp_easycart_booking_store_defaults', $base );
		}

		/**
		 * Cancellation tiers from Settings › Bookings' "hours=refund" entries ( "48=100,24=50" ), most hours first.
		 *
		 * @param string $text Stored entries.
		 * @return array|null hours, refund; null when nothing usable is saved ( the built-in tier applies ).
		 */
		public static function parse_tiers( $text ) {
			$text = trim( (string) $text );
			if ( '' === $text ) {
				return null;
			}
			$tiers = array();
			foreach ( explode( ',', $text ) as $entry ) {
				$parts = explode( '=', $entry, 2 );
				if ( 2 !== count( $parts ) || ! is_numeric( trim( $parts[0] ) ) || ! is_numeric( trim( $parts[1] ) ) ) {
					continue;
				}
				$hours           = max( 0, min( 24 * 365, (int) trim( $parts[0] ) ) );
				$tiers[ $hours ] = array(
					'hours'  => $hours,
					'refund' => max( 0, min( 100, (int) trim( $parts[1] ) ) ),
				);
			}
			if ( ! $tiers ) {
				return null;
			}
			krsort( $tiers );
			return array_values( $tiers );
		}

		/**
		 * PR 4d ( D12 ): whether a new booking product of this model starts marked "No right of withdrawal ( EU )": stays, rentals and
		 * sessions do while Settings › Bookings says so ( on unless switched off ); appointments never ( a consultation is a service
		 * the right still covers ).
		 *
		 * @param string $model A MODELS key ( '' = any model the default covers ).
		 * @return bool
		 */
		public static function eu_exempt_default( $model = '' ) {
			if ( '0' === (string) get_option( self::OPTION_EU_EXEMPT, '1' ) ) {
				return false;
			}
			return '' === $model || in_array( $model, self::EU_EXEMPT_MODELS, true );
		}

		/** What apply_store_defaults() can put on every booking product: a part => the settings keys it writes. */
		const DEFAULT_PARTS = array(
			'reminders' => array( 'remind', 'remind_2' ),
			'requests'  => array( 'pay_hours' ),
			'policy'    => array( 'policy' ),
		);

		/**
		 * The store's booking products ( for Settings › Bookings ), at most 500.
		 *
		 * @return array Rows: product_id, title, booking_settings, activate_in_store, no_withdrawal ( 0 before the 6.0.4 step ).
		 */
		public static function products() {
			global $wpdb;
			if ( ! self::ready() ) {
				return array();
			}
			$withdrawal = (int) get_option( 'ec_option_db_new_version' ) >= 124 ? 'no_withdrawal' : '0 AS no_withdrawal';
			return (array) $wpdb->get_results( "SELECT product_id, title, booking_settings, activate_in_store, {$withdrawal} FROM ec_product WHERE is_booking_type = 1 ORDER BY product_id LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed column name or a fixed 0, no user input.
		}

		/**
		 * PR 4d: put the store's defaults ( Settings › Bookings ) on every booking product, for the parts given.
		 *
		 * @param array $parts DEFAULT_PARTS keys.
		 * @return int Products changed.
		 */
		public static function apply_store_defaults( $parts ) {
			global $wpdb;
			$keys = array();
			foreach ( (array) $parts as $part ) {
				if ( isset( self::DEFAULT_PARTS[ $part ] ) ) {
					$keys = array_merge( $keys, self::DEFAULT_PARTS[ $part ] );
				}
			}
			if ( ! $keys ) {
				return 0;
			}
			$changed = 0;
			foreach ( self::products() as $row ) {
				$settings = self::settings( $row );
				$defaults = self::defaults( $settings['model'] );
				$new      = $settings;
				foreach ( $keys as $key ) {
					$new[ $key ] = $defaults[ $key ];
				}
				foreach ( (array) $parts as $part ) {
					if ( isset( self::FOLLOW_OF[ $part ] ) ) {
						$new['follow'][ self::FOLLOW_OF[ $part ] ] = true; /* 6.0.9: from now on it follows the store's */
					}
				}
				$new = self::clean( $new, true );
				if ( $new === $settings ) {
					continue;
				}
				$done = $wpdb->update( 'ec_product', array( 'booking_settings' => wp_json_encode( $new ) ), array( 'product_id' => (int) $row->product_id ), array( '%s' ), array( '%d' ) );
				if ( false === $done ) {
					continue;
				}
				++$changed;
				unset( self::$products[ (int) $row->product_id ] );
				if ( class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
					wp_easycart_product_writer::updated( (int) $row->product_id );
				} else {
					do_action( 'wpeasycart_product_updated', (int) $row->product_id );
				}
			}
			if ( $changed && class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			/**
			 * The store's booking defaults were put on its booking products.
			 *
			 * @since 6.0.8
			 * @param array $parts   DEFAULT_PARTS keys.
			 * @param int   $changed Products changed.
			 */
			do_action( 'wp_easycart_booking_store_defaults_applied', (array) $parts, $changed );
			return $changed;
		}

		/**
		 * How long a time is held while the shopper checks out, in minutes ( D8: 15 unless the store chose 5–60 ). WP EasyCart PRO's
		 * engine reads the same option.
		 *
		 * @return int
		 */
		public static function hold_minutes() {
			$minutes = (int) get_option( self::OPTION_HOLD, 15 );
			return max( 5, min( 60, $minutes ? $minutes : 15 ) );
		}

		/**
		 * A product's booking settings as stored, cleaned and filled with its model's defaults; the parts it follows ( FOLLOW_PARTS )
		 * are the store's now.
		 *
		 * @param mixed $source A product row / ec_product / array, a JSON string, or an array of settings.
		 * @return array
		 */
		public static function settings( $source ) {
			$raw = $source;
			if ( is_object( $source ) ) {
				$raw = isset( $source->booking_settings ) ? $source->booking_settings : array();
			} elseif ( is_array( $source ) && isset( $source['booking_settings'] ) && ! isset( $source['model'] ) ) {
				$raw = $source['booking_settings'];
			}
			if ( is_string( $raw ) ) {
				$decoded = '' !== trim( $raw ) ? json_decode( $raw, true ) : array();
				$raw     = is_array( $decoded ) ? $decoded : array();
			}
			return self::clean( is_array( $raw ) ? $raw : array(), true );
		}

		/**
		 * Settings made safe: every key known, every value in range. Unknown keys are dropped.
		 *
		 * 6.0.9: follow ( FOLLOW_PARTS ) says which parts follow Settings › Bookings; those parts are the store's values. Settings stored
		 * before 6.0.9 have no follow: a part they hold is their own, a part they never saved follows. Settings as posted ( $stored false )
		 * that say a part follows but hold other values than the store's are the product's own: an editor that doesn't know follow
		 * ( WP EasyCart PRO 6.0.8 ) posts the flag back unchanged with what the merchant typed. One that does ( 6.0.9 ) posts
		 * follow.known and is taken at its word ( the store's settings may have changed since the page was drawn ).
		 *
		 * @param array $raw    Settings as posted or stored.
		 * @param bool  $stored Whether they were read from the product ( settings() ), not posted.
		 * @return array
		 */
		public static function clean( $raw, $stored = false ) {
			$model = ( isset( $raw['model'] ) && in_array( $raw['model'], self::MODELS, true ) ) ? $raw['model'] : 'appointment';
			$out   = self::defaults( $model );
			$store = $out;
			$ints  = array(
				'length'        => array( 5, 1440 * self::MAX_DAYS ),
				'interval'      => array( 5, 1440 ),
				'block'         => array( 1, 1000 ),
				'min_blocks'    => array( 1, 1000 ),
				'max_blocks'    => array( 1, 1000 ),
				'min_nights'    => array( 1, self::MAX_DAYS ),
				'max_nights'    => array( 1, self::MAX_DAYS ),
				'prep_days'     => array( 0, 30 ),
				'places'        => array( 1, 100000 ),
				'people_min'    => array( 0, 1000 ),
				'people_max'    => array( 0, 1000 ),
				'max_per_order' => array( 0, 1000 ),
				'location_id'   => array( 0, PHP_INT_MAX ),
				'notice'        => array( 0, 1440 * 365 ),
				'window'        => array( 1, 1095 ),
				'cutoff'        => array( 0, 1440 * 30 ),
				'buffer_before' => array( 0, 1440 ),
				'buffer_after'  => array( 0, 1440 * 7 ),
				'pay_hours'     => array( 1, 720 ),
				'remind'        => array( 0, 168 ),
				'remind_2'      => array( 0, 48 ),
				'horizon'       => array( 7, 730 ),
			);
			foreach ( $ints as $key => $range ) {
				if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
					$out[ $key ] = max( $range[0], min( $range[1], (int) $raw[ $key ] ) );
				}
			}
			$choices = array(
				'unit'      => array( 'minute', 'hour', 'day', 'week' ),
				'per'       => array( 'booking', 'person', 'block', 'person_block' ),
				'resources' => array( 'none', 'any', 'choose' ),
				'resources2' => array( 'none', 'any', 'choose' ),
				'hours'     => array( 'store', 'own' ),
				'confirm'   => array( 'instant', 'request' ),
				'attendees' => array( 'none', 'names', 'names_emails' ),
			);
			foreach ( $choices as $key => $allowed ) {
				if ( isset( $raw[ $key ] ) && in_array( $raw[ $key ], $allowed, true ) ) {
					$out[ $key ] = $raw[ $key ];
				}
			}
			foreach ( array( 'checkin', 'checkout' ) as $key ) {
				if ( isset( $raw[ $key ] ) && null !== self::minutes( $raw[ $key ] ) ) {
					$out[ $key ] = self::clock( self::minutes( $raw[ $key ] ) );
				}
			}
			foreach ( array( 'no_arrival', 'no_departure' ) as $key ) {
				if ( isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ) {
					$out[ $key ] = self::weekdays( $raw[ $key ] );
				}
			}
			foreach ( array( 'across_closed', 'virtual', 'tickets' ) as $key ) {
				if ( isset( $raw[ $key ] ) ) {
					$out[ $key ] = ! empty( $raw[ $key ] );
				}
			}
			if ( isset( $raw['fee'] ) && is_numeric( $raw['fee'] ) ) {
				$out['fee'] = max( 0, round( (float) $raw['fee'], 3 ) );
			}
			foreach ( array( 'fee_label', 'button' ) as $key ) {
				if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ) {
					$out[ $key ] = self::text( $raw[ $key ], 60 );
				}
			}
			if ( $out['max_blocks'] < $out['min_blocks'] ) {
				$out['max_blocks'] = $out['min_blocks'];
			}
			if ( $out['max_nights'] < $out['min_nights'] ) {
				$out['max_nights'] = $out['min_nights'];
			}
			if ( $out['people_max'] > 0 && $out['people_max'] < $out['people_min'] ) {
				$out['people_max'] = $out['people_min'];
			}
			$out['tiers']     = self::clean_tiers( isset( $raw['tiers'] ) ? $raw['tiers'] : array() );
			$out['people']    = self::clean_people( isset( $raw['people'] ) ? $raw['people'] : array() );
			$out['rules']     = self::clean_rules( isset( $raw['rules'] ) ? $raw['rules'] : array() );
			$out['policy']    = self::clean_policy( isset( $raw['policy'] ) ? $raw['policy'] : array(), $out['policy'] );
			$out['timetable'] = self::clean_timetable( isset( $raw['timetable'] ) ? $raw['timetable'] : array() );
			$out['questions'] = self::clean_questions( isset( $raw['questions'] ) ? $raw['questions'] : array() );
			if ( isset( $raw['waiver'] ) && is_array( $raw['waiver'] ) ) {
				$text          = isset( $raw['waiver']['text'] ) ? wp_kses_post( (string) $raw['waiver']['text'] ) : '';
				$text          = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 20000 ) : substr( $text, 0, 20000 );
				$out['waiver'] = array(
					'on'    => ! empty( $raw['waiver']['on'] ) && '' !== trim( wp_strip_all_tags( $text ) ),
					'title' => isset( $raw['waiver']['title'] ) ? self::text( $raw['waiver']['title'], 80 ) : '',
					'text'  => $text,
				);
			}
			$out['deposit'] = self::clean_deposit( isset( $raw['deposit'] ) ? $raw['deposit'] : array(), $out['deposit'] );
			if ( isset( $raw['damage'] ) && is_array( $raw['damage'] ) ) {
				$out['damage'] = array(
					'amount' => isset( $raw['damage']['amount'] ) && is_numeric( $raw['damage']['amount'] ) ? max( 0, min( 1000000, round( (float) $raw['damage']['amount'], 2 ) ) ) : 0,
					'label'  => isset( $raw['damage']['label'] ) ? self::text( $raw['damage']['label'], 60 ) : '',
				);
			}
			$out['members'] = self::clean_members( isset( $raw['members'] ) ? $raw['members'] : array(), $out['members'] );
			$out['repeat']  = self::clean_repeat( isset( $raw['repeat'] ) ? $raw['repeat'] : array(), $out['repeat'], $out['model'] );
			$out['waitlist'] = self::clean_waitlist( isset( $raw['waitlist'] ) ? $raw['waitlist'] : array(), $out['waitlist'], $out['model'], $out['unit'] );
			if ( isset( $raw['group_names'] ) && is_array( $raw['group_names'] ) ) {
				foreach ( array( 1, 2 ) as $group ) {
					$out['group_names'][ $group ] = isset( $raw['group_names'][ $group ] ) && is_scalar( $raw['group_names'][ $group ] ) ? self::text( $raw['group_names'][ $group ], 40 ) : '';
				}
			}
			if ( 'sessions' === $out['model'] ) {
				$out['resources2'] = 'none'; /* a session has its own guide or room */
			}
			if ( isset( $raw['series'] ) && is_array( $raw['series'] ) ) {
				if ( isset( $raw['series']['mode'] ) && in_array( $raw['series']['mode'], array( 'dropin', 'series', 'both' ), true ) ) {
					$out['series']['mode'] = $raw['series']['mode'];
				}
				if ( isset( $raw['series']['late'] ) && in_array( $raw['series']['late'], array( 'full', 'left', 'closed' ), true ) ) {
					$out['series']['late'] = $raw['series']['late'];
				}
			}
			$out = self::apply_follow( $out, $store, $raw, $stored );
			/**
			 * A product's booking settings, cleaned.
			 *
			 * @since 6.0.8
			 * @param array $out Settings.
			 * @param array $raw As stored or posted.
			 */
			return apply_filters( 'wp_easycart_booking_settings', $out, $raw );
		}

		/**
		 * 6.0.9 ( D5 ): which parts follow the store's settings, and those parts set to the store's values.
		 *
		 * @param array $out    Cleaned settings.
		 * @param array $store  The model's defaults ( the store's settings applied ).
		 * @param array $raw    As posted or stored.
		 * @param bool  $stored Read from the product, not posted.
		 * @return array
		 */
		private static function apply_follow( $out, $store, $raw, $stored ) {
			$follow = array();
			$known  = isset( $raw['follow'] ) && is_array( $raw['follow'] ) && ! empty( $raw['follow']['known'] ); /* WP EasyCart PRO 6.0.9's editor: it clears the flag itself when a value is changed */
			foreach ( array_keys( self::FOLLOW_PARTS ) as $part ) {
				if ( isset( $raw['follow'] ) && is_array( $raw['follow'] ) && array_key_exists( $part, $raw['follow'] ) ) {
					$on = ! empty( $raw['follow'][ $part ] );
				} elseif ( 'policy' === $part ) {
					$on = ! isset( $raw['policy'] ); /* stored before 6.0.9: a policy it saved is its own */
				} else {
					$on = ! isset( $raw['remind'] ) && ! isset( $raw['remind_2'] );
				}
				if ( $on && ! $stored && ! $known && self::part_values( $out, $part ) !== self::part_values( $store, $part ) ) {
					$on = false;
				}
				if ( $on ) {
					foreach ( self::FOLLOW_PARTS[ $part ] as $key ) {
						if ( 'policy' === $part ) {
							$out['policy'][ $key ] = $store['policy'][ $key ];
						} else {
							$out[ $key ] = $store[ $key ];
						}
					}
				}
				$follow[ $part ] = $on;
			}
			$out['follow'] = $follow;
			return $out;
		}

		/**
		 * One follow part's values, to compare with the store's.
		 *
		 * @param array  $settings Cleaned settings.
		 * @param string $part     A FOLLOW_PARTS key.
		 * @return array
		 */
		private static function part_values( $settings, $part ) {
			$out = array();
			foreach ( self::FOLLOW_PARTS[ $part ] as $key ) {
				if ( 'policy' === $part ) {
					$out[ $key ] = isset( $settings['policy'][ $key ] ) ? $settings['policy'][ $key ] : null;
				} else {
					$out[ $key ] = isset( $settings[ $key ] ) ? $settings[ $key ] : null;
				}
			}
			return $out;
		}

		/**
		 * 6.0.9: whether a part of a product's settings follows Settings › Bookings.
		 *
		 * @param array  $settings settings()'s answer.
		 * @param string $part     A FOLLOW_PARTS key ( policy | remind ).
		 * @return bool
		 */
		public static function follows( $settings, $part ) {
			return is_array( $settings ) && ! empty( $settings['follow'][ $part ] );
		}

		/**
		 * Duration tiers ( rentals ): each a number of blocks and the price for them.
		 *
		 * @param mixed $tiers Raw.
		 * @return array blocks, price; fewest blocks first, one per length.
		 */
		private static function clean_tiers( $tiers ) {
			$out = array();
			if ( ! is_array( $tiers ) ) {
				return $out;
			}
			foreach ( $tiers as $tier ) {
				if ( ! is_array( $tier ) || ! isset( $tier['blocks'], $tier['price'] ) || ! is_numeric( $tier['blocks'] ) || ! is_numeric( $tier['price'] ) ) {
					continue;
				}
				$blocks         = max( 1, min( 1000, (int) $tier['blocks'] ) );
				$out[ $blocks ] = array(
					'blocks' => $blocks,
					'price'  => max( 0, round( (float) $tier['price'], 3 ) ),
					'label'  => isset( $tier['label'] ) ? self::text( $tier['label'], 40 ) : '',
				);
			}
			ksort( $out );
			return array_values( $out );
		}

		/**
		 * People types ( or ticket types ): who is coming, each with its own price and the places each one takes.
		 *
		 * @param mixed $people Raw.
		 * @return array key, name, price ( null = the product's ), places ( 0 = counted on the list only ), min, max, limit ( its own
		 *               places inside the total, 0 = none ), sale_from / sale_to ( Y-m-d, '' = always ), note.
		 */
		private static function clean_people( $people ) {
			$out = array();
			if ( ! is_array( $people ) ) {
				return $out;
			}
			foreach ( $people as $type ) {
				if ( ! is_array( $type ) || ! isset( $type['name'] ) || '' === trim( (string) $type['name'] ) ) {
					continue;
				}
				$key = isset( $type['key'] ) ? sanitize_key( $type['key'] ) : '';
				$key = '' !== $key ? $key : sanitize_key( sanitize_title( $type['name'] ) );
				$key = '' !== $key ? $key : 'type' . ( count( $out ) + 1 );
				while ( isset( $out[ $key ] ) ) {
					$key .= '_2';
				}
				$out[ $key ] = array(
					'key'       => $key,
					'name'      => self::text( $type['name'], 60 ),
					'price'     => ( isset( $type['price'] ) && is_numeric( $type['price'] ) ) ? max( 0, round( (float) $type['price'], 3 ) ) : null,
					'places'    => ( isset( $type['places'] ) && is_numeric( $type['places'] ) ) ? max( 0, min( 100, (int) $type['places'] ) ) : 1,
					'min'       => ( isset( $type['min'] ) && is_numeric( $type['min'] ) ) ? max( 0, min( 1000, (int) $type['min'] ) ) : 0,
					'max'       => ( isset( $type['max'] ) && is_numeric( $type['max'] ) ) ? max( 0, min( 1000, (int) $type['max'] ) ) : 0,
					'limit'     => ( isset( $type['limit'] ) && is_numeric( $type['limit'] ) ) ? max( 0, (int) $type['limit'] ) : 0,
					'sale_from' => isset( $type['sale_from'] ) ? self::date_key( $type['sale_from'] ) : '',
					'sale_to'   => isset( $type['sale_to'] ) ? self::date_key( $type['sale_to'] ) : '',
					'note'      => isset( $type['note'] ) ? self::text( $type['note'], 120 ) : '',
				);
			}
			return array_values( $out );
		}

		/**
		 * Price rules: applied in the order listed, each shown as its own line.
		 *
		 * @param mixed $rules Raw.
		 * @return array kind ( date | weekday | time | length | ahead | group ), from / to ( Y-m-d, HH:MM or a number ), days ( 0 =
		 *               Sunday ), op ( add | sub | pct | set ), value, label.
		 */
		private static function clean_rules( $rules ) {
			$out = array();
			if ( ! is_array( $rules ) ) {
				return $out;
			}
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['kind'], $rule['op'], $rule['value'] ) || ! is_numeric( $rule['value'] ) ) {
					continue;
				}
				$kind = (string) $rule['kind'];
				$op   = (string) $rule['op'];
				if ( ! in_array( $kind, array( 'date', 'weekday', 'time', 'length', 'ahead', 'group' ), true ) || ! in_array( $op, array( 'add', 'sub', 'pct', 'set' ), true ) ) {
					continue;
				}
				$clean = array(
					'kind'  => $kind,
					'op'    => $op,
					'value' => round( (float) $rule['value'], 3 ),
					'from'  => '',
					'to'    => '',
					'days'  => array(),
					'label' => isset( $rule['label'] ) ? self::text( $rule['label'], 60 ) : '',
				);
				if ( 'date' === $kind ) {
					$clean['from'] = isset( $rule['from'] ) ? self::date_key( $rule['from'] ) : '';
					$clean['to']   = isset( $rule['to'] ) ? self::date_key( $rule['to'] ) : '';
					if ( '' === $clean['from'] && '' === $clean['to'] ) {
						continue;
					}
				} elseif ( 'weekday' === $kind ) {
					$clean['days'] = self::weekdays( isset( $rule['days'] ) ? (array) $rule['days'] : array() );
					if ( ! $clean['days'] ) {
						continue;
					}
				} elseif ( 'time' === $kind ) {
					$from = isset( $rule['from'] ) ? self::minutes( $rule['from'] ) : null;
					$to   = isset( $rule['to'] ) ? self::minutes( $rule['to'] ) : null;
					if ( null === $from || null === $to || $to <= $from ) {
						continue;
					}
					$clean['from'] = self::clock( $from );
					$clean['to']   = self::clock( $to );
				} else {
					$clean['from'] = isset( $rule['from'] ) && is_numeric( $rule['from'] ) ? max( 0, (int) $rule['from'] ) : 0;
					if ( $clean['from'] <= 0 ) {
						continue;
					}
				}
				if ( 'pct' === $op ) {
					$clean['value'] = max( -100, min( 1000, $clean['value'] ) );
				} elseif ( $clean['value'] < 0 ) {
					$clean['value'] = 0;
				}
				$out[] = $clean;
			}
			return array_slice( $out, 0, 50 );
		}

		/**
		 * Questions each guest answers ( PR 6a ): a key, a type of QUESTION_TYPES, the words, the choices ( a list or checkboxes needs one ),
		 * required, a hint. At most QUESTIONS_MAX; a key once only.
		 *
		 * @param mixed $questions Raw.
		 * @return array
		 */
		private static function clean_questions( $questions ) {
			$out = array();
			if ( ! is_array( $questions ) ) {
				return $out;
			}
			foreach ( $questions as $question ) {
				if ( count( $out ) >= self::QUESTIONS_MAX || ! is_array( $question ) || ! isset( $question['label'] ) || '' === trim( (string) $question['label'] ) ) {
					continue;
				}
				$type    = ( isset( $question['type'] ) && in_array( $question['type'], self::QUESTION_TYPES, true ) ) ? $question['type'] : 'text';
				$options = array();
				if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) && isset( $question['options'] ) ) {
					$list = is_array( $question['options'] ) ? $question['options'] : preg_split( '/[\r\n,]+/', (string) $question['options'] );
					foreach ( $list as $option ) {
						$option = self::text( ( is_array( $option ) && isset( $option['label'] ) ) ? $option['label'] : ( is_scalar( $option ) ? $option : '' ), 80 );
						if ( '' !== $option && ! in_array( $option, $options, true ) && count( $options ) < 30 ) {
							$options[] = $option;
						}
					}
					if ( ! $options ) {
						continue; /* a list with nothing to choose */
					}
				}
				$key = isset( $question['key'] ) ? sanitize_key( $question['key'] ) : '';
				$key = '' !== $key ? $key : 'q_' . substr( str_replace( '-', '_', sanitize_title( (string) $question['label'] ) ), 0, 30 );
				$key = 'q_' !== $key ? $key : 'q_' . ( count( $out ) + 1 );
				while ( isset( $out[ $key ] ) ) {
					$key .= '_2';
				}
				$out[ $key ] = array(
					'key'      => $key,
					'type'     => $type,
					'label'    => self::text( $question['label'], 120 ),
					'options'  => $options,
					'required' => ! empty( $question['required'] ),
					'help'     => isset( $question['help'] ) ? self::text( $question['help'], 200 ) : '',
				);
			}
			return array_values( $out );
		}

		/**
		 * The cancellation policy: refund tiers ( most hours first ), store credit in place of money, the move cut-off.
		 *
		 * @param mixed $policy   Raw.
		 * @param array $defaults The model's.
		 * @return array
		 */
		private static function clean_policy( $policy, $defaults ) {
			if ( ! is_array( $policy ) ) {
				return $defaults;
			}
			$out = $defaults;
			if ( isset( $policy['cancel'] ) && is_array( $policy['cancel'] ) ) {
				$tiers = array();
				foreach ( $policy['cancel'] as $tier ) {
					if ( ! is_array( $tier ) || ! isset( $tier['hours'], $tier['refund'] ) || ! is_numeric( $tier['hours'] ) || ! is_numeric( $tier['refund'] ) ) {
						continue;
					}
					$hours           = max( 0, min( 24 * 365, (int) $tier['hours'] ) );
					$tiers[ $hours ] = array(
						'hours'  => $hours,
						'refund' => max( 0, min( 100, (int) $tier['refund'] ) ),
					);
				}
				krsort( $tiers );
				$out['cancel'] = array_values( $tiers );
			}
			if ( isset( $policy['credit'] ) ) {
				$out['credit'] = ! empty( $policy['credit'] );
			}
			if ( isset( $policy['auto_refund'] ) ) {
				$out['auto_refund'] = ! empty( $policy['auto_refund'] );
			}
			if ( isset( $policy['move_hours'] ) && is_numeric( $policy['move_hours'] ) ) {
				$out['move_hours'] = max( -1, min( 24 * 365, (int) $policy['move_hours'] ) );
			}
			foreach ( array( 'no_show', 'late_cancel' ) as $key ) {
				$out[ $key ] = self::clean_charge( isset( $policy[ $key ] ) ? $policy[ $key ] : null, isset( $out[ $key ] ) ? $out[ $key ] : null );
			}
			return $out;
		}

		/**
		 * A charge set as a percent of the booking's price or an amount ( PR 7: the deposit's part, a no-show or late-cancel fee ).
		 *
		 * @param mixed      $raw      Raw.
		 * @param array|null $defaults type, value.
		 * @return array type ( percent | amount ), value ( 0–100 for a percent ).
		 */
		private static function clean_charge( $raw, $defaults ) {
			$out = is_array( $defaults ) ? $defaults : array(
				'type'  => 'percent',
				'value' => 0,
			);
			if ( ! is_array( $raw ) ) {
				return $out;
			}
			if ( isset( $raw['type'] ) && in_array( $raw['type'], array( 'percent', 'amount' ), true ) ) {
				$out['type'] = $raw['type'];
			}
			if ( isset( $raw['value'] ) && is_numeric( $raw['value'] ) ) {
				$out['value'] = 'percent' === $out['type'] ? max( 0, min( 100, round( (float) $raw['value'], 2 ) ) ) : max( 0, min( 1000000, round( (float) $raw['value'], 2 ) ) );
			}
			return $out;
		}

		/**
		 * The deposit settings ( PR 7 ).
		 *
		 * @param mixed $raw      Raw.
		 * @param array $defaults defaults()'s.
		 * @return array on, type, value, due_days, autocharge, let_go.
		 */
		private static function clean_deposit( $raw, $defaults ) {
			if ( ! is_array( $raw ) ) {
				return $defaults;
			}
			$out = array_merge( $defaults, self::clean_charge( $raw, array( 'type' => $defaults['type'], 'value' => $defaults['value'] ) ) );
			foreach ( array( 'on', 'autocharge', 'let_go' ) as $key ) {
				if ( isset( $raw[ $key ] ) ) {
					$out[ $key ] = ! empty( $raw[ $key ] ) && 'false' !== $raw[ $key ];
				}
			}
			if ( isset( $raw['due_days'] ) && is_numeric( $raw['due_days'] ) ) {
				$out['due_days'] = max( 0, min( 365, (int) $raw['due_days'] ) );
			}
			if ( $out['value'] <= 0 || ( 'percent' === $out['type'] && $out['value'] >= 100 ) ) {
				$out['on'] = false; /* nothing now, or everything now: not a deposit */
			}
			return $out;
		}

		/**
		 * A waitlist ( PR 6b ): next or all, an offer held 1–72 hours, offers stop 0–168 hours before the start, at most 0–1000 people
		 * waiting for one time. Only for sessions, appointments and rentals by the minute or hour ( a stay or a day rental has no one
		 * time to wait for ).
		 *
		 * @param mixed  $raw      Raw.
		 * @param array  $defaults defaults()'s.
		 * @param string $model    The model.
		 * @param string $unit     A rental's unit.
		 * @return array on, mode, hold_hours, stop_hours, max.
		 */
		private static function clean_waitlist( $raw, $defaults, $model, $unit ) {
			$out = $defaults;
			if ( is_array( $raw ) ) {
				$out['on']   = isset( $raw['on'] ) && ! empty( $raw['on'] ) && 'false' !== $raw['on'];
				$out['mode'] = ( isset( $raw['mode'] ) && 'all' === $raw['mode'] ) ? 'all' : 'next';
				foreach ( array(
					'hold_hours' => array( 1, 72 ),
					'stop_hours' => array( 0, 168 ),
					'max'        => array( 0, 1000 ),
				) as $key => $range ) {
					if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
						$out[ $key ] = max( $range[0], min( $range[1], (int) $raw[ $key ] ) );
					}
				}
			}
			if ( ! self::takes_waitlist( $model, $unit ) ) {
				$out['on'] = false;
			}
			return $out;
		}

		/**
		 * PR 6b: a model whose bookings are for one time a shopper can wait for.
		 *
		 * @param string $model The model.
		 * @param string $unit  A rental's unit.
		 * @return bool
		 */
		public static function takes_waitlist( $model, $unit = '' ) {
			return in_array( $model, array( 'sessions', 'appointment' ), true ) || ( 'rental' === $model && ! in_array( $unit, array( 'day', 'week' ), true ) );
		}

		/**
		 * Repeating appointments ( PR 8b ): weeks between them 1–4, at most 2–52 times; only for appointments.
		 *
		 * @param mixed  $raw      Raw.
		 * @param array  $defaults defaults()'s.
		 * @param string $model    The model.
		 * @return array on, every ( int[] ), max.
		 */
		private static function clean_repeat( $raw, $defaults, $model ) {
			$out = $defaults;
			if ( is_array( $raw ) ) {
				if ( isset( $raw['every'] ) && is_array( $raw['every'] ) ) {
					$every = array_values( array_unique( array_intersect( array_map( 'intval', $raw['every'] ), array( 1, 2, 3, 4 ) ) ) );
					sort( $every );
					$out['every'] = $every ? $every : array( 1 );
				}
				if ( isset( $raw['max'] ) && is_numeric( $raw['max'] ) ) {
					$out['max'] = max( 2, min( 52, (int) $raw['max'] ) );
				}
				$out['on'] = isset( $raw['on'] ) && ! empty( $raw['on'] ) && 'false' !== $raw['on'];
			}
			if ( 'appointment' !== $model ) {
				$out['on'] = false;
			}
			return $out;
		}

		/**
		 * Where a booking sits in its repeating series, in words: "Every week · 2 of 6" ( '' for a booking on its own ).
		 *
		 * @param object $booking Booking.
		 * @return string Plain text.
		 */
		public static function series_text( $booking ) {
			$details = is_object( $booking ) && ! empty( $booking->details ) ? json_decode( (string) $booking->details, true ) : array();
			$repeat  = is_array( $details ) && isset( $details['repeat'] ) && is_array( $details['repeat'] ) ? $details['repeat'] : null;
			if ( ! $repeat || empty( $repeat['count'] ) || (int) $repeat['count'] < 2 || ! class_exists( 'wp_easycart_booking_cart' ) ) {
				return '';
			}
			$every = (int) $repeat['every'] > 1 ? wp_easycart_booking_cart::text( 'repeat_every_weeks', array( 'weeks' => (int) $repeat['every'] ) ) : wp_easycart_booking_cart::text( 'repeat_every_week' );
			$text  = wp_easycart_booking_cart::text(
				'repeat_position',
				array(
					'every' => wp_strip_all_tags( html_entity_decode( $every, ENT_QUOTES, 'UTF-8' ) ),
					'index' => (int) $repeat['index'],
					'count' => (int) $repeat['count'],
				)
			);
			return wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The bookings of a series after this one that are still coming ( requested or booked ), soonest first.
		 *
		 * @param object $booking Booking.
		 * @return object[]
		 */
		public static function series_later( $booking ) {
			global $wpdb;
			if ( ! is_object( $booking ) || '' === (string) $booking->series_key ) {
				return array();
			}
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_booking WHERE series_key = %s AND booking_id <> %d AND starts_at > %s AND status IN ( 'requested', 'booked' ) AND order_id = %d ORDER BY starts_at", (string) $booking->series_key, (int) $booking->booking_id, (string) $booking->starts_at, (int) $booking->order_id ) );
		}

		/**
		 * Members' prices ( PR 8 ): on only with a subscription product chosen.
		 *
		 * @param mixed $raw      Raw.
		 * @param array $defaults defaults()'s.
		 * @return array on, products, price ( free | percent | amount ), value, limit.
		 */
		private static function clean_members( $raw, $defaults ) {
			if ( ! is_array( $raw ) ) {
				return $defaults;
			}
			$out = $defaults;
			if ( isset( $raw['products'] ) && is_array( $raw['products'] ) ) {
				$out['products'] = array_values( array_unique( array_filter( array_map( 'intval', array_slice( $raw['products'], 0, 100 ) ) ) ) );
			}
			if ( isset( $raw['price'] ) && in_array( $raw['price'], array( 'free', 'percent', 'amount' ), true ) ) {
				$out['price'] = $raw['price'];
			}
			if ( isset( $raw['value'] ) && is_numeric( $raw['value'] ) ) {
				$out['value'] = 'percent' === $out['price'] ? max( 0, min( 100, round( (float) $raw['value'], 2 ) ) ) : max( 0, min( 1000000, round( (float) $raw['value'], 2 ) ) );
			}
			if ( isset( $raw['limit'] ) && is_numeric( $raw['limit'] ) ) {
				$out['limit'] = max( 0, min( 1000, (int) $raw['limit'] ) );
			}
			if ( 'free' === $out['price'] ) {
				$out['value'] = 0;
			}
			$out['on'] = isset( $raw['on'] ) && ! empty( $raw['on'] ) && 'false' !== $raw['on'] && ! empty( $out['products'] );
			return $out;
		}

		/**
		 * What a percent-or-amount charge comes to on a price ( PR 7 ).
		 *
		 * @param array $charge clean_charge()'s.
		 * @param float $price  The booking's price.
		 * @return float Rounded to the currency, never more than the price for a percent.
		 */
		public static function charge_amount( $charge, $price ) {
			$decimals = isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) && method_exists( $GLOBALS['currency'], 'get_decimal_length' ) ? (int) $GLOBALS['currency']->get_decimal_length() : 2;
			if ( ! is_array( $charge ) || empty( $charge['value'] ) ) {
				return 0.0;
			}
			if ( 'percent' === $charge['type'] ) {
				return round( max( 0, (float) $price ) * (float) $charge['value'] / 100, $decimals );
			}
			return round( (float) $charge['value'], $decimals );
		}

		/**
		 * A repeating timetable ( sessions ): weekdays, a start time, places and a resource for each line.
		 *
		 * @param mixed $lines Raw.
		 * @return array days, time ( HH:MM ), length ( minutes, 0 = the product's ), places ( 0 = the product's ), resource_id.
		 */
		private static function clean_timetable( $lines ) {
			$out = array();
			if ( ! is_array( $lines ) ) {
				return $out;
			}
			foreach ( $lines as $line ) {
				if ( ! is_array( $line ) || ! isset( $line['time'] ) ) {
					continue;
				}
				$time = self::minutes( $line['time'] );
				$days = self::weekdays( isset( $line['days'] ) ? (array) $line['days'] : array() );
				if ( null === $time || ! $days ) {
					continue;
				}
				$out[] = array(
					'days'        => $days,
					'time'        => self::clock( $time ),
					'length'      => isset( $line['length'] ) && is_numeric( $line['length'] ) ? max( 0, min( 1440, (int) $line['length'] ) ) : 0,
					'places'      => isset( $line['places'] ) && is_numeric( $line['places'] ) ? max( 0, (int) $line['places'] ) : 0,
					'resource_id' => isset( $line['resource_id'] ) ? max( 0, (int) $line['resource_id'] ) : 0,
				);
			}
			return array_slice( $out, 0, 50 );
		}

		/**
		 * Weekday numbers ( 0 = Sunday … 6 ), each once, in order.
		 *
		 * @param array $days Raw.
		 * @return int[]
		 */
		public static function weekdays( $days ) {
			$out = array();
			foreach ( (array) $days as $day ) {
				if ( is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 ) {
					$out[ (int) $day ] = (int) $day;
				}
			}
			ksort( $out );
			return array_values( $out );
		}

		/**
		 * Minutes after midnight for "17:30", "5:30 pm" or "5pm", else null ( the store hours' reading ).
		 *
		 * @param mixed $value Time.
		 * @return int|null
		 */
		public static function minutes( $value ) {
			if ( class_exists( 'wp_easycart_store_hours' ) ) {
				return wp_easycart_store_hours::minutes( (string) $value );
			}
			if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?$/', trim( (string) $value ), $m ) ) {
				return null;
			}
			$min = isset( $m[2] ) ? (int) $m[2] : 0;
			return ( (int) $m[1] <= 24 && $min < 60 ) ? (int) $m[1] * 60 + $min : null;
		}

		/**
		 * "HH:MM" for minutes after midnight.
		 *
		 * @param int $minutes Minutes.
		 * @return string
		 */
		public static function clock( $minutes ) {
			$minutes = max( 0, min( 1440, (int) $minutes ) );
			return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
		}

		/**
		 * A date as Y-m-d, or ''.
		 *
		 * @param mixed $value Date.
		 * @return string
		 */
		public static function date_key( $value ) {
			$value = trim( (string) $value );
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return '';
			}
			return $value;
		}

		/**
		 * Plain, short text.
		 *
		 * @param mixed $value Text.
		 * @param int   $max   Characters.
		 * @return string
		 */
		private static function text( $value, $max ) {
			$value = trim( sanitize_text_field( (string) $value ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
		}

		/* ---------------------------------------------------------------- Rows */

		/**
		 * A booking.
		 *
		 * @param int  $booking_id Booking id.
		 * @param bool $fresh      Read again.
		 * @return object|null
		 */
		public static function get( $booking_id, $fresh = false ) {
			global $wpdb;
			$booking_id = (int) $booking_id;
			if ( $booking_id <= 0 || ! self::ready() ) {
				return null;
			}
			if ( $fresh || ! array_key_exists( $booking_id, self::$rows ) ) {
				self::$rows[ $booking_id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking WHERE booking_id = %d', $booking_id ) );
			}
			return self::$rows[ $booking_id ];
		}

		/**
		 * Forget the rows read this request.
		 *
		 * @param int $booking_id One booking, or 0 for all.
		 */
		public static function forget( $booking_id = 0 ) {
			if ( $booking_id ) {
				unset( self::$rows[ (int) $booking_id ] );
			} else {
				self::$rows     = array();
				self::$products = array();
			}
		}

		/**
		 * An order's bookings, in time order ( held and expired holds left out ).
		 *
		 * @param int $order_id Order id.
		 * @return object[]
		 */
		public static function for_order( $order_id ) {
			global $wpdb;
			if ( (int) $order_id <= 0 || ! self::ready() ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_booking WHERE order_id = %d AND status NOT IN ( 'held', 'expired' ) ORDER BY starts_at, booking_id", (int) $order_id ) );
			return self::remember( $rows );
		}

		/**
		 * An order line's bookings.
		 *
		 * @param int $orderdetail_id Order line id.
		 * @return object[]
		 */
		public static function for_orderdetail( $orderdetail_id ) {
			global $wpdb;
			if ( (int) $orderdetail_id <= 0 || ! self::ready() ) {
				return array();
			}
			return self::remember( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_booking WHERE orderdetail_id = %d AND status NOT IN ( 'held', 'expired' ) ORDER BY starts_at, booking_id", (int) $orderdetail_id ) ) );
		}

		/**
		 * The held booking of each cart line, by tempcart id.
		 *
		 * @param int[] $tempcart_ids Cart line ids.
		 * @return object[] tempcart_id => booking.
		 */
		public static function for_tempcart( $tempcart_ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $tempcart_ids ) ) );
			if ( ! $ids || ! self::ready() ) {
				return array();
			}
			$rows = $wpdb->get_results( 'SELECT * FROM ec_booking WHERE tempcart_id IN ( ' . implode( ',', $ids ) . " ) AND status IN ( 'held', 'requested', 'booked' ) ORDER BY booking_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
			$out  = array();
			foreach ( self::remember( $rows ) as $row ) {
				$out[ (int) $row->tempcart_id ] = $row;
			}
			return $out;
		}

		/**
		 * A customer's bookings ( My Account ): upcoming first, or past newest first.
		 *
		 * @param int    $user_id Account id.
		 * @param string $email   Email ( guests' bookings that later made an account ).
		 * @param string $when    upcoming | past.
		 * @param int    $limit   Rows.
		 * @param int    $offset  Rows to skip.
		 * @return object[]
		 */
		public static function for_customer( $user_id, $email = '', $when = 'upcoming', $limit = 20, $offset = 0 ) {
			global $wpdb;
			if ( ! self::ready() || ( (int) $user_id <= 0 && '' === $email ) ) {
				return array();
			}
			$now   = gmdate( 'Y-m-d H:i:s' );
			$who   = (int) $user_id > 0 ? $wpdb->prepare( 'user_id = %d', (int) $user_id ) : $wpdb->prepare( 'email = %s', $email );
			$where = 'past' === $when ? $wpdb->prepare( 'ends_at <= %s', $now ) : $wpdb->prepare( 'ends_at > %s', $now );
			$order = 'past' === $when ? 'starts_at DESC' : 'starts_at ASC';
			$rows  = $wpdb->get_results( 'SELECT * FROM ec_booking WHERE ' . $who . " AND status IN ( 'requested', 'booked', 'cancelled', 'done', 'no_show' ) AND " . $where . ' ORDER BY ' . $order . $wpdb->prepare( ' LIMIT %d OFFSET %d', max( 1, (int) $limit ), max( 0, (int) $offset ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each part prepared above.
			return self::remember( $rows );
		}

		/**
		 * Keep rows read.
		 *
		 * @param array $rows Rows.
		 * @return object[]
		 */
		private static function remember( $rows ) {
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				self::$rows[ (int) $row->booking_id ] = $row;
			}
			return $rows;
		}

		/**
		 * The resources a booking takes.
		 *
		 * @param int $booking_id Booking id.
		 * @return object[] use rows with the resource's name and kind.
		 */
		public static function uses( $booking_id ) {
			global $wpdb;
			if ( (int) $booking_id <= 0 || ! self::ready() ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT u.*, r.name, r.kind FROM ec_booking_use u LEFT JOIN ec_booking_resource r ON r.resource_id = u.resource_id WHERE u.booking_id = %d ORDER BY u.use_id', (int) $booking_id ) );
			return is_array( $rows ) ? $rows : array();
		}

		/**
		 * A booking's attendees.
		 *
		 * @param int $booking_id Booking id.
		 * @return object[]
		 */
		public static function attendees( $booking_id ) {
			global $wpdb;
			if ( (int) $booking_id <= 0 || ! self::ready() ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE booking_id = %d ORDER BY attendee_id', (int) $booking_id ) );
			return is_array( $rows ) ? $rows : array();
		}

		/**
		 * A booking's guests with their answers and waivers ( PR 6a ), for every place that shows them.
		 *
		 * @param object $booking Booking.
		 * @return array Each: id, name, type ( the people type's name ), answers ( key, label, text ), waiver_name, waiver_at ( UTC ),
		 *               signed ( the store's date and time in words ).
		 */
		public static function guests( $booking ) {
			if ( ! is_object( $booking ) ) {
				return array();
			}
			$types    = array();
			$settings = self::settings( self::product_row( (int) $booking->product_id ) );
			foreach ( $settings['people'] as $type ) {
				$types[ $type['key'] ] = $type['name'];
			}
			$out = array();
			foreach ( self::attendees( (int) $booking->booking_id ) as $row ) {
				if ( '_booking' === (string) $row->people_type && '' === (string) $row->answers && '' === (string) $row->waiver_name ) {
					continue; /* the booking's own ticket ( PR 5 ), not a guest */
				}
				$answers = array();
				$stored  = json_decode( (string) $row->answers, true );
				foreach ( is_array( $stored ) ? $stored : array() as $answer ) {
					if ( is_array( $answer ) && isset( $answer['label'], $answer['text'] ) && '' !== (string) $answer['text'] ) {
						$answers[] = array(
							'key'   => isset( $answer['key'] ) ? sanitize_key( $answer['key'] ) : '',
							'label' => (string) $answer['label'],
							'text'  => (string) $answer['text'],
						);
					}
				}
				$signed = $row->waiver_at ? self::local( $row->waiver_at ) : null;
				$out[]  = array(
					'id'          => (int) $row->attendee_id,
					'name'        => (string) $row->name,
					'type'        => isset( $types[ (string) $row->people_type ] ) ? wp_strip_all_tags( wp_easycart_language()->convert_text( $types[ (string) $row->people_type ] ) ) : '',
					'answers'     => $answers,
					'waiver_name' => (string) $row->waiver_name,
					'waiver_at'   => (string) $row->waiver_at,
					'signed'      => $signed ? wp_date( self::day_format( true ) . ', ' . (string) get_option( 'time_format', 'g:i a' ), $signed->getTimestamp() ) : '',
				);
			}
			return $out;
		}

		/**
		 * A guest's answers in a line: "Allergies: none · Wheelchair: no".
		 *
		 * @param array $answers guests()'s answers.
		 * @return string
		 */
		public static function answers_text( $answers ) {
			$parts = array();
			foreach ( (array) $answers as $answer ) {
				$parts[] = $answer['label'] . ': ' . $answer['text'];
			}
			return implode( ' · ', $parts );
		}

		/**
		 * One guest in a line: "Sam Ortiz ( Adult ): Allergies: none · Wheelchair: no".
		 *
		 * @param array $guest  guests()'s.
		 * @param bool  $waiver Add who signed the waiver ( the store's view ).
		 * @return string
		 */
		public static function guest_line( $guest, $waiver = false ) {
			$who  = '' !== $guest['name'] ? $guest['name'] : ( '' !== $guest['waiver_name'] ? $guest['waiver_name'] : __( 'Guest', 'wp-easycart' ) );
			$who .= '' !== $guest['type'] ? ' ( ' . $guest['type'] . ' )' : '';
			$line = $who . ( $guest['answers'] ? ': ' . self::answers_text( $guest['answers'] ) : '' );
			if ( $waiver && '' !== $guest['waiver_name'] ) {
				/* translators: 1: the name typed to sign, 2: when. */
				$line .= ' · ' . sprintf( __( 'Waiver signed by %1$s, %2$s', 'wp-easycart' ), $guest['waiver_name'], $guest['signed'] );
			}
			return $line;
		}

		/**
		 * Whether a booking's product asks for a waiver its guests have not all signed ( a booking staff made, or made before the waiver
		 * was added ).
		 *
		 * @param object $booking Booking.
		 * @return int Guests without a signature ( 0 = none missing, or no waiver ).
		 */
		public static function waivers_missing( $booking ) {
			$settings = self::settings( self::product_row( (int) $booking->product_id ) );
			if ( empty( $settings['waiver']['on'] ) ) {
				return 0;
			}
			$signed = 0;
			foreach ( self::guests( $booking ) as $guest ) {
				if ( '' !== $guest['waiver_name'] ) {
					++$signed;
				}
			}
			$people = array_sum( self::people( $booking ) );
			return max( 0, ( $people > 0 ? $people : max( 1, (int) $booking->places ) ) - $signed );
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * A stored UTC time in the store's zone.
		 *
		 * @param string $utc Y-m-d H:i:s ( UTC ).
		 * @return DateTimeImmutable|null
		 */
		public static function local( $utc ) {
			$utc = (string) $utc;
			if ( '' === $utc || 0 === strpos( $utc, '0000-00-00' ) ) {
				return null;
			}
			try {
				$time = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
			} catch ( Exception $e ) {
				return null;
			}
			return $time->setTimezone( wp_timezone() );
		}

		/**
		 * A time as stored ( UTC, Y-m-d H:i:s ).
		 *
		 * @param DateTimeInterface $time Any zone.
		 * @return string
		 */
		public static function to_utc( $time ) {
			$utc = new DateTimeZone( 'UTC' );
			if ( $time instanceof DateTimeImmutable ) {
				return $time->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			}
			$copy = clone $time;
			return $copy->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}

		/**
		 * The people on a booking, type key => count.
		 *
		 * @param object $booking Booking.
		 * @return int[]
		 */
		public static function people( $booking ) {
			$people = ( is_object( $booking ) && isset( $booking->people ) ) ? json_decode( (string) $booking->people, true ) : array();
			$out    = array();
			if ( is_array( $people ) ) {
				foreach ( $people as $key => $count ) {
					if ( (int) $count > 0 ) {
						$out[ sanitize_key( $key ) ] = (int) $count;
					}
				}
			}
			return $out;
		}

		/**
		 * "2 adults, 1 child", in the product's own names ( "2 × Adult" when a name won't take a plural ).
		 *
		 * @param object     $booking  Booking.
		 * @param array|null $settings The product's settings.
		 * @return string '' when nobody is named.
		 */
		public static function people_text( $booking, $settings = null ) {
			$people   = self::people( $booking );
			$settings = null === $settings ? self::settings( self::product_row( isset( $booking->product_id ) ? $booking->product_id : 0 ) ) : $settings;
			$names    = array();
			foreach ( $settings['people'] as $type ) {
				$names[ $type['key'] ] = $type['name'];
			}
			$parts = array();
			foreach ( $people as $key => $count ) {
				$name    = isset( $names[ $key ] ) ? $names[ $key ] : $key;
				$parts[] = sprintf( '%d × %s', $count, $name );
			}
			if ( ! $parts && ! empty( $booking->places ) && 'stay' !== $settings['model'] ) {
				/* translators: %d: places booked. */
				$parts[] = sprintf( _n( '%d place', '%d places', (int) $booking->places, 'wp-easycart' ), (int) $booking->places );
			}
			return implode( ', ', $parts );
		}

		/**
		 * When a booking is, in the store's words and zone: "Sat, Nov 21, 4:30 pm – 6:00 pm", "Fri, Nov 20 → Mon, Nov 23 · 3 nights".
		 *
		 * @param object     $booking  Booking ( starts_at, ends_at ).
		 * @param array|null $settings The product's settings.
		 * @return string
		 */
		public static function when_text( $booking, $settings = null ) {
			$start = self::local( isset( $booking->starts_at ) ? $booking->starts_at : '' );
			$end   = self::local( isset( $booking->ends_at ) ? $booking->ends_at : '' );
			if ( ! $start ) {
				return '';
			}
			$settings = null === $settings ? self::settings( self::product_row( isset( $booking->product_id ) ? $booking->product_id : 0 ) ) : $settings;
			$year     = ( $start->format( 'Y' ) !== wp_date( 'Y' ) || ( $end && $end->format( 'Y' ) !== $start->format( 'Y' ) ) );
			$day      = self::day_format( $year );
			$time     = (string) get_option( 'time_format', 'g:i a' );
			if ( 'stay' === $settings['model'] && $end ) {
				$nights = self::nights( $start, $end );
				/* translators: 1: check-in day, 2: check-out day, 3: nights. */
				$text = sprintf( _n( '%1$s → %2$s · %3$d night', '%1$s → %2$s · %3$d nights', $nights, 'wp-easycart' ), wp_date( $day, $start->getTimestamp() ), wp_date( $day, $end->getTimestamp() ), $nights );
			} elseif ( 'rental' === $settings['model'] && in_array( $settings['unit'], array( 'day', 'week' ), true ) && $end ) {
				$text = wp_date( $day, $start->getTimestamp() ) . ' – ' . wp_date( $day, $end->getTimestamp() );
			} elseif ( $end && $end->format( 'Y-m-d' ) !== $start->format( 'Y-m-d' ) ) {
				$text = wp_date( $day . ', ' . $time, $start->getTimestamp() ) . ' – ' . wp_date( $day . ', ' . $time, $end->getTimestamp() );
			} else {
				$text = wp_date( $day, $start->getTimestamp() ) . ', ' . wp_date( $time, $start->getTimestamp() ) . ( $end ? ' – ' . wp_date( $time, $end->getTimestamp() ) : '' );
			}
			/**
			 * When a booking is, in words.
			 *
			 * @since 6.0.8
			 * @param string $text     Words.
			 * @param object $booking  Booking.
			 * @param array  $settings The product's settings.
			 */
			return (string) apply_filters( 'wp_easycart_booking_when_text', $text, $booking, $settings );
		}

		/**
		 * The nights between a check-in and a check-out, by their dates in the store's zone.
		 *
		 * @param DateTimeImmutable $start Check-in.
		 * @param DateTimeImmutable $end   Check-out.
		 * @return int
		 */
		public static function nights( $start, $end ) {
			$a = new DateTimeImmutable( $start->format( 'Y-m-d' ), new DateTimeZone( 'UTC' ) );
			$b = new DateTimeImmutable( $end->format( 'Y-m-d' ), new DateTimeZone( 'UTC' ) );
			return max( 0, (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS ) );
		}

		/**
		 * A day's format with its weekday, in the order the store writes dates ( "Sat, Nov 21" or "Sat 21 Nov" ).
		 *
		 * @param bool $year With the year.
		 * @return string
		 */
		public static function day_format( $year = false ) {
			$format = class_exists( 'wp_easycart_dates' ) ? wp_easycart_dates::format( 'weekday' ) : 'D, M j';
			if ( ! $year ) {
				return $format;
			}
			$order = class_exists( 'wp_easycart_dates' ) ? wp_easycart_dates::order() : 'mdy';
			if ( 'ymd' === $order ) {
				return 'D ' . (string) get_option( 'date_format', 'Y-m-d' );
			}
			return $format . ( 'mdy' === $order ? ', Y' : ' Y' );
		}

		/**
		 * A status in words.
		 *
		 * @param string $status A STATUSES key.
		 * @return string
		 */
		public static function status_text( $status ) {
			$words = array(
				'held'      => __( 'Held', 'wp-easycart' ),
				'requested' => __( 'Requested', 'wp-easycart' ),
				'booked'    => __( 'Booked', 'wp-easycart' ),
				'cancelled' => __( 'Cancelled', 'wp-easycart' ),
				'done'      => __( 'Done', 'wp-easycart' ),
				'no_show'   => __( 'No-show', 'wp-easycart' ),
				'expired'   => __( 'Hold ended', 'wp-easycart' ),
			);
			return isset( $words[ $status ] ) ? $words[ $status ] : (string) $status;
		}

		/* ---------------------------------------------------------------- Calendar file */

		/**
		 * An .ics calendar of bookings: one event each, with the same UID every time it is sent and its SEQUENCE raised on every change,
		 * so a calendar updates the event instead of adding a second one.
		 *
		 * @param object[] $bookings Bookings.
		 * @param array    $args     method ( PUBLISH | CANCEL ), location ( text ).
		 * @return string
		 */
		public static function ics( $bookings, $args = array() ) {
			$method = ( isset( $args['method'] ) && 'CANCEL' === $args['method'] ) ? 'CANCEL' : 'PUBLISH';
			$host   = wp_parse_url( home_url(), PHP_URL_HOST );
			$host   = $host ? $host : 'wpeasycart';
			$lines  = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WP EasyCart//Bookings//EN', 'CALSCALE:GREGORIAN', 'METHOD:' . $method );
			foreach ( (array) $bookings as $booking ) {
				if ( ! is_object( $booking ) || empty( $booking->starts_at ) ) {
					continue;
				}
				$product  = self::product_row( (int) $booking->product_id );
				$settings = self::settings( $product );
				$title    = $product ? wp_strip_all_tags( (string) $product->title ) : __( 'Booking', 'wp-easycart' );
				$uid      = '' !== (string) $booking->ics_uid ? (string) $booking->ics_uid : 'booking-' . (int) $booking->booking_id . '@' . $host;
				$cancel   = ( 'CANCEL' === $method || 'cancelled' === $booking->status );
				$desc     = array_filter(
					array(
						self::people_text( $booking, $settings ),
						$booking->order_id ? sprintf( /* translators: %d: order number. */ __( 'Order %d', 'wp-easycart' ), (int) $booking->order_id ) : '',
					)
				);
				$lines[]  = 'BEGIN:VEVENT';
				$lines[]  = 'UID:' . self::ics_text( $uid );
				$lines[]  = 'SEQUENCE:' . (int) $booking->ics_sequence;
				$lines[]  = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
				$lines[]  = 'DTSTART:' . gmdate( 'Ymd\THis\Z', strtotime( $booking->starts_at . ' UTC' ) );
				if ( ! empty( $booking->ends_at ) ) {
					$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', strtotime( $booking->ends_at . ' UTC' ) );
				}
				$lines[] = 'SUMMARY:' . self::ics_text( $title );
				if ( $desc ) {
					$lines[] = 'DESCRIPTION:' . self::ics_text( implode( "\n", $desc ) );
				}
				if ( ! empty( $args['location'] ) ) {
					$lines[] = 'LOCATION:' . self::ics_text( (string) $args['location'] );
				}
				$lines[] = 'STATUS:' . ( $cancel ? 'CANCELLED' : ( 'requested' === $booking->status ? 'TENTATIVE' : 'CONFIRMED' ) );
				$lines[] = 'END:VEVENT';
			}
			$lines[] = 'END:VCALENDAR';
			$out     = '';
			foreach ( $lines as $line ) {
				$out .= self::ics_fold( $line ) . "\r\n";
			}
			/**
			 * An .ics file of bookings.
			 *
			 * @since 6.0.8
			 * @param string   $out      The file.
			 * @param object[] $bookings Bookings.
			 * @param array    $args     Arguments.
			 */
			return (string) apply_filters( 'wp_easycart_booking_ics', $out, $bookings, $args );
		}

		/**
		 * Text escaped for an .ics value ( RFC 5545 3.3.11 ).
		 *
		 * @param string $text Text.
		 * @return string
		 */
		private static function ics_text( $text ) {
			$text = str_replace( array( '\\', ';', ',', "\r\n", "\r", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), (string) $text );
			return $text;
		}

		/**
		 * A content line folded at 75 octets, never inside a UTF-8 character ( RFC 5545 3.1 ).
		 *
		 * @param string $line Line.
		 * @return string
		 */
		private static function ics_fold( $line ) {
			if ( strlen( $line ) <= 75 ) {
				return $line;
			}
			$out   = '';
			$chunk = '';
			$limit = 75;
			$chars = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );
			foreach ( (array) $chars as $char ) {
				if ( strlen( $chunk . $char ) > $limit ) {
					$out  .= $chunk . "\r\n ";
					$chunk = '';
					$limit = 74;
				}
				$chunk .= $char;
			}
			return $out . $chunk;
		}

		/* ---------------------------------------------------------------- Events */

		/**
		 * Tell outside tools a booking changed: wp_easycart_booking_created, _changed, _cancelled, _checked_in, _no_show
		 * ( $booking_id, $booking, $context ).
		 *
		 * @param string $event   created | changed | cancelled | checked_in | no_show.
		 * @param int    $booking_id Booking id.
		 * @param array  $context What changed and who did it.
		 */
		public static function fire( $event, $booking_id, $context = array() ) {
			if ( ! in_array( $event, array( 'created', 'changed', 'cancelled', 'checked_in', 'no_show', 'approved' ), true ) ) {
				return;
			}
			self::forget( $booking_id );
			$booking = self::get( $booking_id );
			if ( ! $booking ) {
				return;
			}
			update_option( self::CHANGED_OPTION, (string) microtime( true ), false ); /* PR 9b: Reports › Bookings draws again */
			$booking_id = (int) $booking_id;
			$context    = (array) $context;

			/*
			 * Each hook by its whole name ( PR 9d ), so the WP EasyCart API's and Zapier's contract checks find where it is fired.
			 * A booking was made ( booked, or requested where the store accepts each booking ), moved, cancelled, accepted, checked in
			 * or marked as a no-show: ( $booking_id, $booking, $context: source, by, previous for changes ).
			 */
			switch ( $event ) {
				case 'created':
					/**
					 * A booking was made: booked, or requested where the store accepts each booking.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_created', $booking_id, $booking, $context );
					break;
				case 'changed':
					/**
					 * A booking moved to another time.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_changed', $booking_id, $booking, $context );
					break;
				case 'cancelled':
					/**
					 * A booking was cancelled, declined or let go unpaid.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_cancelled', $booking_id, $booking, $context );
					break;
				case 'approved':
					/**
					 * The store accepted a requested booking.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_approved', $booking_id, $booking, $context );
					break;
				case 'checked_in':
					/**
					 * A ticket of a booking was checked in.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_checked_in', $booking_id, $booking, $context );
					break;
				case 'no_show':
					/**
					 * A booking was marked as a no-show.
					 *
					 * @since 6.0.8
					 */
					do_action( 'wp_easycart_booking_no_show', $booking_id, $booking, $context );
					break;
			}
		}

		/**
		 * Who did it, for the order's timeline: a person's name, "The customer", or '' ( WP EasyCart itself ).
		 *
		 * @param array  $context The event's context ( by, source ).
		 * @param object $booking Booking.
		 * @return string
		 */
		private static function who( $context, $booking ) {
			$source = isset( $context['source'] ) ? (string) $context['source'] : '';
			if ( in_array( $source, array( 'customer', 'account', 'storefront' ), true ) ) {
				return __( 'The customer', 'wp-easycart' );
			}
			$by = isset( $context['by'] ) ? (int) $context['by'] : 0;
			if ( $by > 0 && (int) $booking->user_id !== $by ) {
				$user = get_userdata( $by );
				if ( $user ) {
					return (string) $user->display_name;
				}
			}
			return '';
		}

		/**
		 * The timeline line for a booking made on an order ( a placed order's booking, or one staff made ).
		 *
		 * @param int    $booking_id Booking.
		 * @param object $booking    Booking.
		 * @param array  $context    source, by.
		 */
		public static function log_created( $booking_id, $booking, $context ) {
			if ( ! function_exists( 'wp_easycart_order_log' ) || empty( $booking->order_id ) ) {
				return;
			}
			$product = self::product_row( (int) $booking->product_id );
			wp_easycart_order_log(
				(int) $booking->order_id,
				'booking-created',
				array(
					'booking_id' => (int) $booking_id,
					'product'    => $product ? (string) $product->title : '',
					'when'       => self::when_text( $booking ),
					'status'     => (string) $booking->status,
					'by'         => self::who( $context, $booking ),
				)
			);
		}

		/**
		 * The timeline line for a booking moved to another time.
		 *
		 * @param int    $booking_id Booking.
		 * @param object $booking    Booking ( its new time ).
		 * @param array  $context    previous ( starts_at, ends_at ), source, by.
		 */
		public static function log_changed( $booking_id, $booking, $context ) {
			if ( ! function_exists( 'wp_easycart_order_log' ) || empty( $booking->order_id ) ) {
				return;
			}
			$before = '';
			if ( isset( $context['previous']['starts_at'] ) ) {
				$was            = clone $booking;
				$was->starts_at = (string) $context['previous']['starts_at'];
				$was->ends_at   = isset( $context['previous']['ends_at'] ) ? (string) $context['previous']['ends_at'] : (string) $booking->ends_at;
				$before         = self::when_text( $was );
			}
			$product = self::product_row( (int) $booking->product_id );
			wp_easycart_order_log(
				(int) $booking->order_id,
				'booking-moved',
				array(
					'booking_id' => (int) $booking_id,
					'product'    => $product ? (string) $product->title : '',
					'from'       => $before,
					'to'         => self::when_text( $booking ),
					'by'         => self::who( $context, $booking ),
				)
			);
		}

		/**
		 * The timeline line for a booking cancelled.
		 *
		 * @param int    $booking_id Booking.
		 * @param object $booking    Booking.
		 * @param array  $context    reason, source, by.
		 */
		public static function log_cancelled( $booking_id, $booking, $context ) {
			if ( ! function_exists( 'wp_easycart_order_log' ) || empty( $booking->order_id ) ) {
				return;
			}
			$product = self::product_row( (int) $booking->product_id );
			wp_easycart_order_log(
				(int) $booking->order_id,
				'booking-cancelled',
				array(
					'booking_id' => (int) $booking_id,
					'product'    => $product ? (string) $product->title : '',
					'when'       => self::when_text( $booking ),
					'reason'     => isset( $context['reason'] ) ? (string) $context['reason'] : '',
					'by'         => self::who( $context, $booking ),
					'why'        => isset( $context['why'] ) ? sanitize_key( $context['why'] ) : 'cancelled', /* PR 4b: cancelled | declined | unpaid | unanswered */
				)
			);
		}

		/**
		 * The timeline line for a booking request the store accepted ( PR 4b ): booked, or waiting for payment until a time.
		 *
		 * @since 6.0.8
		 * @param int    $booking_id Booking.
		 * @param object $booking    Booking.
		 * @param array  $context    paid, pay_by ( UTC seconds ), by, source.
		 */
		public static function log_approved( $booking_id, $booking, $context ) {
			if ( ! function_exists( 'wp_easycart_order_log' ) || empty( $booking->order_id ) ) {
				return;
			}
			$product = self::product_row( (int) $booking->product_id );
			$pay_by  = isset( $context['pay_by'] ) ? (int) $context['pay_by'] : 0;
			wp_easycart_order_log(
				(int) $booking->order_id,
				'booking-approved',
				array(
					'booking_id' => (int) $booking_id,
					'product'    => $product ? (string) $product->title : '',
					'when'       => self::when_text( $booking ),
					'pay_by'     => $pay_by ? self::moment_text( $pay_by ) : '',
					'by'         => self::who( $context, $booking ),
				)
			);
		}

		/**
		 * Whether the store accepted a booking request ( PR 4b ): a request still waiting for payment, or booked from one.
		 *
		 * @since 6.0.8
		 * @param object $booking Booking.
		 * @return bool
		 */
		public static function is_accepted( $booking ) {
			$details = is_object( $booking ) ? json_decode( (string) $booking->details, true ) : null;
			return is_array( $details ) && ! empty( $details['approved_at'] );
		}

		/**
		 * The time an accepted request must be paid by ( UTC seconds; 0 = none: booked, free, or not accepted ).
		 *
		 * @since 6.0.8
		 * @param object $booking Booking.
		 * @return int
		 */
		public static function pay_by( $booking ) {
			if ( ! is_object( $booking ) || 'requested' !== $booking->status ) {
				return 0;
			}
			$details = json_decode( (string) $booking->details, true );
			return ( is_array( $details ) && ! empty( $details['pay_by'] ) ) ? (int) $details['pay_by'] : 0;
		}

		/**
		 * A moment in the store's words and zone: "Fri 20 Nov, 3:00 pm".
		 *
		 * @since 6.0.8
		 * @param int $utc UTC seconds.
		 * @return string
		 */
		public static function moment_text( $utc ) {
			return wp_date( self::day_format() . ', ' . (string) get_option( 'time_format', 'g:i a' ), (int) $utc );
		}

		/* ---------------------------------------------------------------- Privacy */

		/**
		 * Filter wp_privacy_personal_data_exporters.
		 *
		 * @param array $exporters Exporters.
		 * @return array
		 */
		public static function register_exporter( $exporters ) {
			$exporters['wp-easycart-bookings'] = array(
				'exporter_friendly_name' => __( 'WP EasyCart bookings', 'wp-easycart' ),
				'callback'               => array( __CLASS__, 'export_personal_data' ),
			);
			return $exporters;
		}

		/**
		 * Filter wp_privacy_personal_data_erasers.
		 *
		 * @param array $erasers Erasers.
		 * @return array
		 */
		public static function register_eraser( $erasers ) {
			$erasers['wp-easycart-bookings'] = array(
				'eraser_friendly_name' => __( 'WP EasyCart bookings', 'wp-easycart' ),
				'callback'             => array( __CLASS__, 'erase_personal_data' ),
			);
			return $erasers;
		}

		/**
		 * The bookings an email made or attends.
		 *
		 * @param string $email Email.
		 * @param int    $page  Page ( 50 a page ).
		 * @return array data, done.
		 */
		public static function export_personal_data( $email, $page = 1 ) {
			global $wpdb;
			$data = array();
			if ( ! self::ready() || ! is_email( $email ) ) {
				return array(
					'data' => $data,
					'done' => true,
				);
			}
			$offset = max( 0, ( (int) $page - 1 ) * 50 );
			$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT b.* FROM ec_booking b LEFT JOIN ec_booking_attendee a ON a.booking_id = b.booking_id WHERE ( b.email = %s OR a.email = %s ) AND b.status NOT IN ( \'held\', \'expired\' ) ORDER BY b.booking_id LIMIT 51 OFFSET %d', $email, $email, $offset ) );
			$rows   = is_array( $rows ) ? $rows : array();
			$done   = count( $rows ) <= 50;
			foreach ( array_slice( $rows, 0, 50 ) as $row ) {
				$product = self::product_row( (int) $row->product_id );
				$items   = array(
					array(
						'name'  => __( 'Booked', 'wp-easycart' ),
						'value' => $product ? wp_strip_all_tags( (string) $product->title ) : '',
					),
					array(
						'name'  => __( 'When', 'wp-easycart' ),
						'value' => self::when_text( $row ),
					),
					array(
						'name'  => __( 'Status', 'wp-easycart' ),
						'value' => self::status_text( $row->status ),
					),
					array(
						'name'  => __( 'Order', 'wp-easycart' ),
						'value' => (string) (int) $row->order_id,
					),
				);
				foreach ( self::attendees( (int) $row->booking_id ) as $attendee ) {
					if ( strtolower( (string) $attendee->email ) !== strtolower( $email ) && strtolower( (string) $row->email ) !== strtolower( $email ) ) {
						continue;
					}
					$items[] = array(
						'name'  => __( 'Attendee', 'wp-easycart' ),
						'value' => trim( $attendee->name . ' ' . $attendee->email . ' ' . $attendee->phone ),
					);
				}
				foreach ( self::guests( $row ) as $guest ) {
					/* PR 6a: what each guest answered and who signed the waiver */
					if ( $guest['answers'] || '' !== $guest['waiver_name'] ) {
						$items[] = array(
							'name'  => __( 'Guest details', 'wp-easycart' ),
							'value' => self::guest_line( $guest, true ),
						);
					}
				}
				$data[] = array(
					'group_id'    => 'wp-easycart-bookings',
					'group_label' => __( 'Bookings', 'wp-easycart' ),
					'item_id'     => 'booking-' . (int) $row->booking_id,
					'data'        => $items,
				);
			}
			return array(
				'data' => $data,
				'done' => $done,
			);
		}

		/**
		 * Remove an email's attendee details from bookings that are over. Bookings still to come keep them ( the store needs to know who
		 * is coming ) and are reported as kept; bookings themselves stay, as orders do.
		 *
		 * @param string $email Email.
		 * @param int    $page  Page.
		 * @return array items_removed, items_retained, messages, done.
		 */
		public static function erase_personal_data( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress eraser callback signature.
			global $wpdb;
			$out = array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
			if ( ! self::ready() || ! is_email( $email ) ) {
				return $out;
			}
			$now     = gmdate( 'Y-m-d H:i:s' );
			$removed = $wpdb->query( $wpdb->prepare( "UPDATE ec_booking_attendee a INNER JOIN ec_booking b ON b.booking_id = a.booking_id SET a.name = '', a.email = '', a.phone = '', a.answers = NULL, a.waiver_name = '' WHERE ( a.email = %s OR b.email = %s ) AND ( b.ends_at <= %s OR b.status IN ( 'cancelled', 'expired' ) )", $email, $email, $now ) );
			$kept    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_booking b WHERE b.email = %s AND b.ends_at > %s AND b.status IN ( 'requested', 'booked' )", $email, $now ) );
			if ( $removed ) {
				$out['items_removed'] = true;
			}
			if ( $kept ) {
				$out['items_retained'] = true;
				/* translators: %d: bookings. */
				$out['messages'][] = sprintf( _n( '%d booking still to come keeps its attendee details.', '%d bookings still to come keep their attendee details.', $kept, 'wp-easycart' ), $kept );
			}
			return $out;
		}
	}

endif;
