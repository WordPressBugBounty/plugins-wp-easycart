<?php
/**
 * WP EasyCart bookings in the cart, at checkout and on the order ( 6.0.8 ).
 *
 * A booking is one cart line ( quantity 1, never merged ) that goes in only once WP EasyCart PRO holds its time: add_line() writes the
 * line and asks the filter wp_easycart_booking_hold_line, which WP EasyCart PRO answers with the booking it held; the line is removed
 * again when nothing held it. The line is priced by its hold ( people, nights, blocks, the price rules ) and its modifiers add to that.
 * Checkout asks error() ( through wp_easycart_pickup_error, so every payment path asks it before money is taken ), and the order shows
 * its bookings with a calendar file. Everything that makes or changes a booking is WP EasyCart PRO's; this class reads, prints and asks.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_cart' ) ) :

	/**
	 * Bookings in the cart.
	 */
	class wp_easycart_booking_cart {

		/**
		 * Why the last add was refused.
		 *
		 * @var WP_Error|null
		 */
		public static $refusal = null;

		/**
		 * The booking each cart line holds, read this request: tempcart id => booking ( null = none ).
		 *
		 * @var array
		 */
		private static $lines = array();

		/**
		 * Booking products seen this request: product id => settings JSON.
		 *
		 * @var array
		 */
		private static $products = array();

		/**
		 * Whether this session's cart is a booking request ( PR 4b ), read once a request.
		 *
		 * @var bool|null
		 */
		private static $request = null;

		/**
		 * Error codes this class adds to the cart's notices.
		 */
		const CODES = array( 'booking_choose', 'booking_unavailable', 'booking_expired', 'booking_off', 'booking_limit' );

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_pickup_error', array( __CLASS__, 'checkout_error' ), 5, 2 );
			add_filter( 'wpeasycart_cart_errors', array( __CLASS__, 'cart_notes' ) );
			add_filter( 'wpeasycart_valid_cart_errors', array( __CLASS__, 'valid_errors' ) );
			add_action( 'wp_easycart_cartitem_post_optionitems', array( __CLASS__, 'print_cart_line' ) );
			add_filter( 'wp_easycart_product_force_select_options', array( __CLASS__, 'force_select_options' ), 10, 2 );
			add_filter( 'wp_easycart_product_price_display', array( __CLASS__, 'card_price' ), 10, 3 );
			add_action( 'wpeasycart_success_page_content_middle', array( __CLASS__, 'print_confirmation' ), 14, 1 );
			add_action( 'wpeasycart_order_detials_order_notes_after', array( __CLASS__, 'print_account' ), 4 );
			add_action( 'wp_easycart_document_email_links', array( __CLASS__, 'print_email' ), 5, 3 );
			add_action( 'init', array( __CLASS__, 'serve_ics' ), 20 );
			add_shortcode( 'ec_booking_schedule', array( __CLASS__, 'schedule_shortcode' ) );
			/* PR 4b ( D7 ): a booking request is placed unpaid; the store's Accept sends the pay link. */
			add_filter( 'wp_easycart_checkout_payment_method_allowed', array( __CLASS__, 'payment_allowed' ), 10, 2 );
			add_filter( 'wpeasycart_express_checkout_allowed', array( __CLASS__, 'express_allowed' ), 10, 1 );
			add_filter( 'wp_easycart_language_text', array( __CLASS__, 'checkout_words' ), 10, 3 );
		}

		/**
		 * Whether shoppers can book now ( WP EasyCart PRO answers while its booking engine is on: licensed, tables there ).
		 *
		 * @return bool
		 */
		public static function enabled() {
			if ( ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return false;
			}
			/**
			 * Shoppers can book.
			 *
			 * @since 6.0.8
			 * @param bool $on WP EasyCart PRO's booking engine is on.
			 */
			return (bool) apply_filters( 'wp_easycart_bookings_storefront', false );
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * A phrase of the language section booking ( HTML, as get_text() gives it ), English until the store's languages have it.
		 *
		 * @param string $key   Phrase key.
		 * @param array  $swaps [token] => text ( escaped here ).
		 * @return string
		 */
		public static function text( $key, $swaps = array() ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( 'booking', $key ) : null;
			if ( null === $text || '' === $text ) {
				$fallback = self::fallback();
				$text     = isset( $fallback[ $key ] ) ? esc_html( $fallback[ $key ] ) : '';
			}
			foreach ( (array) $swaps as $token => $value ) {
				$text = str_replace( '[' . $token . ']', esc_html( (string) $value ), $text );
			}
			return $text;
		}

		/**
		 * The phrases in English ( a store whose language data has not been updated yet ).
		 *
		 * @return string[]
		 */
		public static function fallback() {
			return array(
				'book_button'                 => 'Book',
				'reserve_button'              => 'Reserve',
				'book_place_button'           => 'Book a place',
				'tickets_button'              => 'Get tickets',
				'card_from'                   => 'From [price]',
				'per_person'                  => '/ person',
				'per_night'                   => '/ night',
				'per_hour'                    => '/ hour',
				'per_day'                     => '/ day',
				'per_week'                    => '/ week',
				'per_minute'                  => '/ minute',
				'choose_date'                 => 'Choose a date',
				'choose_time'                 => 'Choose a time',
				'choose_session'              => 'Choose a date and time',
				'check_in'                    => 'Check-in',
				'check_out'                   => 'Check-out',
				'who'                         => 'Who’s coming',
				'places'                      => 'Places',
				'how_long'                    => 'How long',
				'how_many'                    => 'How many',
				'left'                        => '[count] left',
				'full'                        => 'Full',
				'few_left'                    => 'Few left',
				'closed'                      => 'Closed',
				'no_times'                    => 'Nothing left on this day. Choose another day.',
				'no_sessions'                 => 'No dates are on sale right now.',
				'total'                       => 'Total',
				'previous_month'              => 'Previous month',
				'next_month'                  => 'Next month',
				'loading'                     => 'Loading…',
				'attendee'                    => 'Guest [number]',
				'attendee_name'               => 'Name',
				'attendee_email'              => 'Email',
				'held_until'                  => 'Held for you until [time]',
				'hold_ended'                  => 'Your hold on this time ended. Check out to book it if it’s still free, or choose another time.',
				'request_note'                => 'The store confirms this booking before it’s final.',
				'booking_choose'              => 'Choose a time before adding this to your cart.',
				'booking_unavailable'         => 'A time in your cart is no longer available. Remove it and choose another.',
				'booking_expired'             => 'A time in your cart was booked by someone else while you checked out. Remove it and choose another.',
				'booking_off'                 => 'Online booking is closed right now. Please contact us.',
				'booking_limit'               => 'You’re holding as many times as you can at once. Check out or remove one first.',
				'your_bookings'               => 'Your bookings',
				'status_booked'               => 'Booked',
				'status_requested'            => 'Requested, the store will confirm it',
				'status_cancelled'            => 'Cancelled',
				'add_calendar'                => 'Add to calendar',
				'schedule_empty'              => 'Nothing is on the schedule right now.',
				'needs_script'                => 'Turn on JavaScript in your browser to book.',
				'request_pay_label'           => 'Request to book',
				'request_pay_text'            => 'We’ll confirm your booking, then email you a link to pay. Nothing is charged now.',
				'request_button'              => 'SEND BOOKING REQUEST',
				'status_approved'             => 'Accepted: pay by [time] to keep it',
				'status_expired'              => 'Not completed in time',
				'email_hello'                 => 'Hi [name],',
				'email_hello_anon'            => 'Hello,',
				'email_subject_approved'      => 'Your booking is accepted: [title]',
				'email_subject_confirmed'     => 'You’re booked: [title]',
				'email_subject_declined'      => 'About your booking request: [title]',
				'email_subject_reminder'      => 'Reminder: [title], [date]',
				'email_subject_changed'       => 'Your booking has changed: [title]',
				'email_subject_cancelled'     => 'Your booking is cancelled: [title]',
				'email_subject_expired'       => 'Your booking wasn’t completed: [title]',
				'email_heading_approved'      => 'Your booking is accepted',
				'email_heading_confirmed'     => 'You’re booked',
				'email_heading_declined'      => 'We can’t take this booking',
				'email_heading_reminder'      => 'See you soon',
				'email_heading_changed'       => 'Your booking has changed',
				'email_heading_cancelled'     => 'Your booking is cancelled',
				'email_heading_expired'       => 'This booking has lapsed',
				'email_intro_approved'        => 'We can take your booking. Pay by [time] to keep it: after that the time is released.',
				'email_intro_confirmed'       => 'We’ve confirmed your booking.',
				'email_intro_declined'        => 'Sorry, we can’t take your booking for this time. Nothing was charged.',
				'email_intro_declined_paid'   => 'Sorry, we can’t take your booking for this time. We’ll refund what you paid.',
				'email_intro_reminder'        => 'Here’s a reminder of your booking.',
				'email_intro_changed'         => 'Your booking has new details. Here they are.',
				'email_intro_cancelled'       => 'Your booking below is cancelled.',
				'email_intro_expired_unpaid'  => 'We didn’t receive payment by [time], so the time was released.',
				'email_intro_expired_request' => 'We couldn’t confirm your booking request in time. Nothing was charged.',
				'email_label_when'            => 'When',
				'email_label_who'             => 'Who',
				'email_label_with'            => 'With',
				'email_label_where'           => 'Where',
				'email_label_order'           => 'Order',
				'email_label_price'           => 'Price',
				'email_label_was'             => 'Before',
				'email_pay_button'            => 'Pay now',
				'email_pay_by'                => 'Pay by [time] to keep this time.',
				'email_view'                  => 'View your booking',
				'email_note_title'            => 'A note from [store]',
				'email_refund_note'           => 'If a refund is due, we’ll send it to you.',
				'email_closing'               => 'Questions? Reply to this email and we’ll help.',
				'pay_waiting'                 => 'We’re confirming your booking. We’ll email you a link to pay as soon as we do.',
				/* 6.0.8 bookings PR 4c: the policy in words, My Account › Bookings, Move and Cancel. */
				'with_name'                     => 'with [name]',
				'status_done'                   => 'Done',
				'status_no_show'                => 'Missed',
				'policy_title'                  => 'Changes and cancellations',
				'policy_until'                  => 'Until [when]: [what].',
				'policy_before'                 => '[time] before',
				'policy_start'                  => 'it starts',
				'policy_full'                   => 'full refund',
				'policy_part'                   => '[percent]% back',
				'policy_none'                   => 'no refund',
				'policy_full_credit'            => 'full store credit',
				'policy_part_credit'            => '[percent]% in store credit',
				'policy_hour'                   => '1 hour',
				'policy_hours'                  => '[count] hours',
				'policy_day'                    => '1 day',
				'policy_days'                   => '[count] days',
				'policy_week'                   => '1 week',
				'policy_weeks'                  => '[count] weeks',
				'policy_later'                  => 'After that, it can’t be cancelled online.',
				'policy_no_cancel'              => 'It can’t be cancelled online.',
				'policy_move'                   => 'Moving to another time at the same price: until [when].',
				'policy_no_move'                => 'It can’t be moved online.',
				'allows_cancel_full'            => 'Free cancellation until [time]',
				'allows_cancel_part'            => 'Cancel until [time] for [percent]% back',
				'allows_cancel_credit'          => 'Cancel until [time] for [percent]% in store credit',
				'allows_cancel_none'            => 'Cancel until [time], with no refund',
				'allows_move'                   => 'Move it until [time]',
				'allows_request'                => 'You can cancel this request any time before it starts',
				'allows_closed'                 => 'Changes aren’t possible online now. Please contact us.',
				'action_move'                   => 'Move',
				'action_cancel'                 => 'Cancel booking',
				'action_cancel_request'         => 'Cancel request',
				'action_order'                  => 'View order',
				'action_close'                  => 'Close',
				'cancel_question'               => 'Cancel this booking?',
				'cancel_request_question'       => 'Cancel this request?',
				'cancel_back'                   => 'You’ll get [amount] back to the way you paid.',
				'cancel_back_credit'            => 'You’ll get [amount] in store credit, emailed to you as a code.',
				'cancel_no_refund'              => 'It’s past the refund time, so nothing is refunded.',
				'cancel_nothing_paid'           => 'Nothing has been paid, so there’s nothing to refund.',
				'cancel_yes'                    => 'Yes, cancel it',
				'cancel_keep'                   => 'Keep it',
				'cancel_done'                   => 'Cancelled.',
				'cancel_done_back'              => 'Cancelled. [amount] is on its way back to you.',
				'cancel_done_due'               => 'Cancelled. We’ll refund [amount] to the way you paid.',
				'cancel_done_credit'            => 'Cancelled. Your store credit code is [code], for [amount].',
				'change_failed'                 => 'That didn’t work. Please try again, or contact us.',
				'move_question'                 => 'Choose a new time',
				'move_question_stay'            => 'Choose a new check-in date',
				'move_note'                     => 'It keeps its price and who’s coming.',
				'move_nights'                   => 'Same length: [count] nights',
				'move_yes'                      => 'Move to this time',
				'move_done'                     => 'Moved to [when].',
				'move_price'                    => 'That time has another price. Please contact us to move to it.',
				'move_taken'                    => 'That time isn’t free any more. Please choose another.',
				'move_none'                     => 'Nothing is open on that day.',
				'move_next'                     => 'Next open day: [date]',
				'account_title'                 => 'Bookings',
				'account_upcoming'              => 'Upcoming',
				'account_past'                  => 'Past',
				'account_none'                  => 'You have no upcoming bookings.',
				'account_none_past'             => 'No past bookings yet.',
				'account_paging'                => 'Booking pages',
				'email_intro_cancelled_you'     => 'Your booking below is cancelled, as you asked.',
				'email_intro_cancelled_session' => 'We’re sorry: we had to cancel the session below.',
				'email_refund_back'             => '[amount] is on its way back to the way you paid.',
				'email_refund_due'              => 'We’ll refund [amount] to the way you paid.',
				'email_refund_credit'           => 'Your store credit: [amount]. Use the code [code] at checkout.',
				/* 6.0.8 PR 5: tickets */
				'tickets_title'                 => 'Your tickets',
				'tickets_view'                  => 'View your tickets',
				'tickets_pdf'                   => 'Download as PDF',
				'ticket_label'                  => 'Ticket',
				'ticket_admits'                 => 'Admits [count]',
				'ticket_show'                   => 'Show this code at the door, on your phone or printed.',
				'ticket_checked_in'             => 'Checked in at [time]',
				'ticket_cancelled'              => 'This booking was cancelled, so this ticket no longer lets anyone in.',
				'ticket_not_found'              => 'We couldn’t find that ticket.',
				'question_required'             => '( required )',
				'answers_needed'                => 'Answer each guest’s questions.',
				'waiver_title'                  => 'Waiver',
				'waiver_sign'                   => 'Type the full name to sign',
				'waiver_needed'                 => 'Type each guest’s full name to sign the waiver.',
				'deposit_line'                  => 'Pay [now] now and [later] by [date].',
				'deposit_line_auto'             => 'Pay [now] now. The rest, [later], is due on [date]: paid by card, it is charged to that card then.',
				'deposit_due'                   => '[amount] is due by [date].',
				'deposit_due_auto'              => '[amount] will be charged to your card on [date].',
				'deposit_order_total'           => 'Order total',
				'deposit_due_later'             => 'Due later',
				'deposit_due_today'             => 'Due today',
				'deposit_pay_now'               => 'Pay now',
				'damage_note'                   => 'Includes a refundable deposit of [amount], returned after your booking.',
				'damage_label'                  => 'Refundable deposit',
				'policy_no_show'                => 'Not coming without cancelling costs [fee].',
				'policy_late_cancel'            => 'A late cancellation costs [fee].',
				'email_heading_balance'         => 'The rest is due',
				'email_heading_charge_failed'   => 'Payment needed',
				'email_heading_fee'             => 'A charge for your booking',
				'email_heading_returned'        => 'Your deposit',
				'email_subject_balance'         => 'Payment due for [title], [date]',
				'email_subject_charge_failed'   => 'Payment needed for [title], [date]',
				'email_subject_fee'             => 'A charge for [title], [date]',
				'email_subject_returned'        => 'Your deposit for [title]',
				'email_intro_balance'           => 'The rest of your booking, [amount], is due by [date]. Pay it with the button below.',
				'email_intro_balance_auto'      => 'The rest of your booking, [amount], will be charged to the card you used on [date]. There’s nothing to do. To pay another way first, use the button below.',
				'email_intro_charge_failed'     => 'We couldn’t charge [amount] to your card. Please pay it with the button below to keep your booking.',
				'email_intro_fee_no_show'       => 'We missed you at your booking.',
				'email_intro_fee_late'          => 'Your booking was cancelled late.',
				'email_fee_charged'             => 'As our policy says, [amount] was charged to your card.',
				'email_fee_pay'                 => 'As our policy says, a fee of [amount] applies. Please pay it with the button below.',
				'email_intro_returned'          => 'Your refundable deposit of [amount] is on its way back to you.',
				'email_intro_returned_part'     => '[amount] of your refundable deposit is on its way back to you. We kept [kept].',
				'email_intro_returned_none'     => 'We kept your refundable deposit of [kept].',
				'email_returned_reason'         => 'Why: [reason]',
				'email_intro_expired_deposit'   => 'The rest of your booking wasn’t paid by [date], so we cancelled it.',
				'pass_title'                    => 'Your passes',
				'pass_left'                     => '[left] of [total] left',
				'pass_until'                    => 'Use by [date]',
				'pass_no_end'                   => 'No end date',
				'pass_any'                      => 'For any booking',
				'pass_for'                      => 'For [products]',
				'pass_pending'                  => 'Your pass is ready to use once your payment is complete.',
				'pass_use'                      => 'Use my pass ( [left] left )',
				'pass_line'                     => 'Paid with your pass',
				'pass_paid'                     => 'Paid with your pass: [title], credits used: [count]',
				'member_line'                   => 'Member price',
				'member_free'                   => 'Free with your [plan] membership',
				'member_paid'                   => 'Member price with your [plan] membership',
				'member_limit'                  => 'Your [plan] membership covers [limit] bookings a month. This one is at the usual price.',
				'member_sign_in'                => 'Members of [plan] pay less. Sign in to use your membership.',
				'repeat_label'                  => 'Repeat',
				'repeat_once'                   => 'Just once',
				'repeat_every_week'             => 'Every week',
				'repeat_every_weeks'            => 'Every [weeks] weeks',
				'repeat_times'                  => 'How many times',
				'repeat_dates'                  => '[count] bookings: [dates]',
				'repeat_position'               => '[every] · [index] of [count]',
				'repeat_taken'                  => 'Not free: [dates]. Choose fewer times or another time.',
				'cancel_scope_one'              => 'Only this one',
				'cancel_scope_series'           => 'This one and the [count] after it',
				'resource_any'                  => 'Anyone free',
				'resource_group_1'              => 'With',
				'resource_group_2'              => 'Also with',
				'waitlist_join'                 => 'Join the waitlist',
				'waitlist_full'                 => 'Full · Join the waitlist',
				'waitlist_for'                  => 'Join the waitlist for [when]',
				'waitlist_email'                => 'Email',
				'waitlist_name'                 => 'Name',
				'waitlist_next_note'            => 'If a place opens, we’ll hold it for you and email you a link to book it.',
				'waitlist_all_note'             => 'If a place opens, we’ll email everyone waiting. The first to book gets it.',
				'waitlist_joined'               => 'You’re on the waitlist. We’ll email you if a place opens.',
				'waitlist_already'              => 'You’re already on the waitlist for this time.',
				'waitlist_bookable'             => 'This time has places now. Choose it to book.',
				'waitlist_closed'               => 'The waitlist for this time is closed.',
				'waitlist_left'                 => 'You’ve left the waitlist.',
				'waitlist_gone'                 => 'That offer has ended, or the place has been taken.',
				'waitlist_email_needed'         => 'Enter your email.',
				'waitlist_not_now'              => 'Not now',
				'email_waitlist_joined_subject' => 'You’re on the waitlist for [title]',
				'email_waitlist_joined_intro'   => 'We’ll email you if a place opens for [when].',
				'email_waitlist_offer_subject'  => 'A place opened for [title]',
				'email_waitlist_offer_intro'    => 'A place opened for [when]. We’re holding it for you until [until].',
				'email_waitlist_open_intro'     => 'A place opened for [when]. The first to book gets it.',
				'email_waitlist_book'           => 'Book my place',
				'email_waitlist_leave'          => 'Leave the waitlist',
			);
		}

		/**
		 * What a booking product's button says ( D22 ): the product's own words, else Get tickets for tickets, Book a place for
		 * classes and events, Reserve for rentals and stays, Book for appointments.
		 *
		 * @param object|array $product A product ( ec_product or a row ).
		 * @return string HTML.
		 */
		public static function button_text( $product ) {
			$settings = wp_easycart_bookings::settings( $product );
			if ( '' !== $settings['button'] ) {
				return esc_html( $settings['button'] );
			}
			$kind = is_object( $product ) && isset( $product->product_kind ) ? (string) $product->product_kind : '';
			if ( 'tickets' === $kind ) {
				return self::text( 'tickets_button' );
			}
			switch ( $settings['model'] ) {
				case 'sessions':
					return self::text( 'book_place_button' );
				case 'rental':
				case 'stay':
					return self::text( 'reserve_button' );
			}
			return self::text( 'book_button' );
		}

		/**
		 * What a price is for: "/ person", "/ night", "/ hour" ( '' for a price for the whole booking ).
		 *
		 * @param array $settings Booking settings.
		 * @return string HTML.
		 */
		public static function price_suffix( $settings ) {
			if ( in_array( $settings['per'], array( 'person', 'person_block' ), true ) ) {
				return self::text( 'per_person' );
			}
			if ( 'block' !== $settings['per'] ) {
				return '';
			}
			if ( 'stay' === $settings['model'] ) {
				return self::text( 'per_night' );
			}
			$keys = array(
				'minute' => 'per_minute',
				'hour'   => 'per_hour',
				'day'    => 'per_day',
				'week'   => 'per_week',
			);
			return ( 1 === (int) $settings['block'] && isset( $keys[ $settings['unit'] ] ) ) ? self::text( $keys[ $settings['unit'] ] ) : '';
		}

		/* ---------------------------------------------------------------- Store cards */

		/**
		 * A booking product seen while the store page draws ( ec_product's constructor ), so its card needs no query of its own.
		 *
		 * @param int    $product_id Product.
		 * @param string $settings   Its booking settings, JSON.
		 */
		public static function remember_product( $product_id, $settings ) {
			self::$products[ (int) $product_id ] = (string) $settings;
		}

		/**
		 * A booking product's card opens its product page ( a time is chosen there ).
		 *
		 * @param bool $force      Already forced.
		 * @param int  $product_id Product.
		 * @return bool
		 */
		public static function force_select_options( $force, $product_id ) {
			return $force || isset( self::$products[ (int) $product_id ] );
		}

		/**
		 * A booking product's card price: "From $40.00 / person".
		 *
		 * @param string $text       The card's price ( plain text ).
		 * @param float  $price      Price.
		 * @param int    $product_id Product.
		 * @return string
		 */
		public static function card_price( $text, $price = 0, $product_id = 0 ) {
			if ( ! isset( self::$products[ (int) $product_id ] ) || '' === trim( (string) $text ) ) {
				return $text;
			}
			$settings = wp_easycart_bookings::settings( self::$products[ (int) $product_id ] );
			$suffix   = wp_strip_all_tags( html_entity_decode( self::price_suffix( $settings ), ENT_QUOTES, 'UTF-8' ) );
			$from     = wp_strip_all_tags( html_entity_decode( self::text( 'card_from', array( 'price' => $text ) ), ENT_QUOTES, 'UTF-8' ) );
			return trim( $from . ( '' !== $suffix ? ' ' . $suffix : '' ) );
		}

		/* ---------------------------------------------------------------- The product page */

		/**
		 * The booking area in a product's add to cart form ( the Classic product page, [ec_addtocart] and the Elementor Add to Cart
		 * widget ): WP EasyCart PRO's picker, else a note that booking is closed.
		 *
		 * @param ec_product $product Product.
		 * @param int        $rand    The form's id suffix.
		 * @param string     $context details | addtocart | shortcode | elementor.
		 */
		public static function print_product_area( $product, $rand, $context = 'details' ) {
			$error = isset( $_GET['ec_booking_error'] ) ? sanitize_key( wp_unslash( $_GET['ec_booking_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which notice to show.
			echo '<div class="wpec-booking-area" data-wpec-booking-area="' . esc_attr( (int) $product->product_id ) . '">';
			echo '<input type="hidden" name="wpec_booking" value="" class="wpec-booking-request" />';
			/* One booking a line: the quantity Add to cart's own check reads ( who comes is part of the booking ). */
			echo '<input type="hidden" name="ec_quantity" class="ec_quantity" id="' . esc_attr( 'ec_quantity_' . (int) $product->product_id . '_' . (int) $rand ) . '" value="1" />';
			if ( in_array( $error, self::CODES, true ) ) {
				echo '<div class="ec_cart_error wpec-booking-notice" role="alert"><div>' . wp_kses_post( self::text( $error ) ) . '</div></div>';
			}
			if ( self::enabled() && has_action( 'wp_easycart_product_booking_area' ) ) {
				/**
				 * Draw the booking picker inside the product's add to cart form ( WP EasyCart PRO ).
				 *
				 * @since 6.0.8
				 * @param ec_product $product Product.
				 * @param int        $rand    The form's id suffix.
				 * @param string     $context Where it draws.
				 */
				do_action( 'wp_easycart_product_booking_area', $product, (int) $rand, $context );
			} else {
				echo '<div class="ec_details_seasonal_mode wpec-booking-off">' . wp_kses_post( self::text( 'booking_off' ) ) . '</div>';
			}
			echo '</div>';
		}

		/**
		 * The request the product form posted ( the picker's choice, JSON in wpec_booking ): what the engine's normalize() takes.
		 *
		 * @param array|null $raw A request already decoded ( the availability check's ), else the form's wpec_booking.
		 * @return array Empty when nothing was chosen.
		 */
		public static function posted_request( $raw = null ) {
			if ( null === $raw ) {
				$raw = isset( $_POST['wpec_booking'] ) ? json_decode( wp_unslash( $_POST['wpec_booking'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the add to cart nonce was checked by its caller; each value is cleaned below.
			}
			$request = array();
			if ( ! is_array( $raw ) ) {
				return $request;
			}
			foreach ( array( 'date', 'checkout' ) as $key ) {
				if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ) {
					$request[ $key ] = wp_easycart_bookings::date_key( (string) $raw[ $key ] );
				}
			}
			if ( isset( $raw['time'] ) && is_scalar( $raw['time'] ) && null !== wp_easycart_bookings::minutes( (string) $raw['time'] ) ) {
				$request['time'] = wp_easycart_bookings::clock( wp_easycart_bookings::minutes( (string) $raw['time'] ) );
			}
			foreach ( array( 'blocks', 'units', 'session_id', 'resource_id', 'resource2_id', 'places' ) as $key ) {
				if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
					$request[ $key ] = max( 0, (int) $raw[ $key ] );
				}
			}
			if ( isset( $raw['repeat'] ) && is_array( $raw['repeat'] ) && isset( $raw['repeat']['every'], $raw['repeat']['times'] ) && is_numeric( $raw['repeat']['every'] ) && is_numeric( $raw['repeat']['times'] ) && (int) $raw['repeat']['times'] > 1 ) {
				$request['repeat'] = array( /* 6.0.8 PR 8b: every few weeks, a number of times */
					'every' => max( 1, min( 4, (int) $raw['repeat']['every'] ) ),
					'times' => max( 2, min( 52, (int) $raw['repeat']['times'] ) ),
				);
			}
			if ( isset( $raw['use_credits'] ) && is_scalar( $raw['use_credits'] ) ) {
				$request['use_credits'] = ( ! empty( $raw['use_credits'] ) && 'false' !== $raw['use_credits'] ) ? 1 : 0; /* 6.0.8 PR 8: pay with a class pass */
			}
			if ( isset( $raw['people'] ) && is_array( $raw['people'] ) ) {
				foreach ( $raw['people'] as $type => $count ) {
					if ( is_numeric( $count ) && (int) $count > 0 ) {
						$request['people'][ sanitize_key( $type ) ] = min( 1000, (int) $count );
					}
				}
			}
			if ( isset( $raw['attendees'] ) && is_array( $raw['attendees'] ) ) {
				foreach ( array_slice( $raw['attendees'], 0, 100 ) as $person ) {
					if ( ! is_array( $person ) ) {
						continue;
					}
					$answers = array();
					if ( isset( $person['answers'] ) && is_array( $person['answers'] ) ) {
						/* PR 6a: each question's answer as typed; WP EasyCart PRO cleans and checks it for its question's type */
						foreach ( array_slice( $person['answers'], 0, 30, true ) as $key => $value ) {
							if ( is_array( $value ) ) {
								$answers[ sanitize_key( $key ) ] = array_slice( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ), 0, 30 );
							} elseif ( is_scalar( $value ) ) {
								$answers[ sanitize_key( $key ) ] = substr( sanitize_textarea_field( (string) $value ), 0, 5000 );
							}
						}
					}
					$request['attendees'][] = array(
						'name'    => isset( $person['name'] ) ? substr( sanitize_text_field( (string) $person['name'] ), 0, 120 ) : '',
						'email'   => isset( $person['email'] ) ? sanitize_email( (string) $person['email'] ) : '',
						'answers' => $answers,
						'waiver'  => isset( $person['waiver'] ) && is_scalar( $person['waiver'] ) ? substr( sanitize_text_field( (string) $person['waiver'] ), 0, 120 ) : '', /* PR 6a: the name typed to sign */
					);
				}
			}
			return array_key_exists( 'date', $request ) || array_key_exists( 'session_id', $request ) ? $request : array();
		}

		/**
		 * Add a booking line ( ec_db::add_to_cart() ): the line, then WP EasyCart PRO's hold for it; the line goes again when nothing
		 * held it, and refusal says why.
		 *
		 * @param object $product     The product row add_to_cart() read.
		 * @param string $session_id  The cart.
		 * @param int[]  $optionitems Variation choices ( 1–5 ).
		 * @return int|false The cart line.
		 */
		public static function add_line( $product, $session_id, $optionitems = array() ) {
			global $wpdb;
			self::$refusal = null;
			if ( ! self::enabled() ) {
				self::$refusal = new WP_Error( 'booking_off', wp_strip_all_tags( self::text( 'booking_off' ) ) );
				return false;
			}
			$request = self::posted_request();
			if ( ! $request ) {
				self::$refusal = new WP_Error( 'booking_choose', wp_strip_all_tags( self::text( 'booking_choose' ) ) );
				return false;
			}
			$optionitems = array_values( array_pad( array_map( 'intval', (array) $optionitems ), 5, 0 ) );
			$inserted    = $wpdb->insert(
				'ec_tempcart',
				array(
					'product_id'      => (int) $product->product_id,
					'session_id'      => (string) $session_id,
					'quantity'        => 1,
					'optionitem_id_1' => $optionitems[0],
					'optionitem_id_2' => $optionitems[1],
					'optionitem_id_3' => $optionitems[2],
					'optionitem_id_4' => $optionitems[3],
					'optionitem_id_5' => $optionitems[4],
				),
				array( '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d' )
			);
			if ( ! $inserted ) {
				self::$refusal = new WP_Error( 'booking_unavailable', wp_strip_all_tags( self::text( 'booking_unavailable' ) ) );
				return false;
			}
			$tempcart_id = (int) $wpdb->insert_id;
			/**
			 * Hold a booking for a new cart line ( WP EasyCart PRO ): the booking id, or why not.
			 *
			 * @since 6.0.8
			 * @param int|WP_Error $held        Nothing holds it yet.
			 * @param int          $tempcart_id The cart line.
			 * @param object       $product     The product.
			 * @param string       $session_id  The cart.
			 * @param array        $request     What the shopper chose ( posted_request() ).
			 */
			$held = apply_filters( 'wp_easycart_booking_hold_line', new WP_Error( 'booking_off', wp_strip_all_tags( self::text( 'booking_off' ) ) ), $tempcart_id, $product, (string) $session_id, $request );
			if ( is_wp_error( $held ) || (int) $held <= 0 ) {
				$wpdb->delete( 'ec_tempcart', array( 'tempcart_id' => $tempcart_id ), array( '%d' ) );
				self::$refusal = is_wp_error( $held ) ? $held : new WP_Error( 'booking_unavailable', wp_strip_all_tags( self::text( 'booking_unavailable' ) ) );
				return false;
			}
			unset( self::$lines[ $tempcart_id ] );
			return $tempcart_id;
		}

		/**
		 * Another cart line for a repeating appointment ( PR 8b ): a copy of the first line ( the product, its variation choices,
		 * quantity 1 ); WP EasyCart PRO holds its time. The first line's modifiers are copied once the add is saved
		 * ( copy_line_options() ).
		 *
		 * @param int $tempcart_id The first line.
		 * @return int The new line ( 0 when not made ).
		 */
		public static function add_series_line( $tempcart_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, session_id, optionitem_id_1, optionitem_id_2, optionitem_id_3, optionitem_id_4, optionitem_id_5 FROM ec_tempcart WHERE tempcart_id = %d', (int) $tempcart_id ), ARRAY_A );
			if ( ! $row ) {
				return 0;
			}
			$row['quantity'] = 1;
			return $wpdb->insert( 'ec_tempcart', $row ) ? (int) $wpdb->insert_id : 0;
		}

		/**
		 * Copy a line's modifiers to other lines that have none ( a repeating appointment's other lines, PR 8b ).
		 *
		 * @param int   $from The first line.
		 * @param int[] $to   The other lines.
		 */
		public static function copy_line_options( $from, $to ) {
			global $wpdb;
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, option_id, optionitem_id, optionitem_value, optionitem_model_number FROM ec_tempcart_optionitem WHERE tempcart_id = %d', (int) $from ), ARRAY_A );
			if ( ! $rows ) {
				return;
			}
			foreach ( array_map( 'intval', (array) $to ) as $line ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_tempcart_optionitem WHERE tempcart_id = %d', $line ) ) ) {
					continue;
				}
				foreach ( $rows as $row ) {
					$wpdb->insert( 'ec_tempcart_optionitem', array_merge( $row, array( 'tempcart_id' => $line ) ) );
				}
			}
		}

		/**
		 * Where a refused add goes without script: back to the product page, which says why.
		 *
		 * @param int $product_id Product.
		 * @return string
		 */
		public static function refusal_url( $product_id ) {
			$code = self::refusal_code();
			$url  = class_exists( 'wp_easycart_storefront_access' ) ? wp_easycart_storefront_access::product_url( $product_id ) : home_url( '/' );
			return add_query_arg( 'ec_booking_error', $code, $url );
		}

		/**
		 * The last refusal as one of CODES ( the engine's own codes are read as unavailable ).
		 *
		 * @return string
		 */
		public static function refusal_code() {
			$code = is_wp_error( self::$refusal ) ? (string) self::$refusal->get_error_code() : 'booking_unavailable';
			return in_array( $code, self::CODES, true ) ? $code : 'booking_unavailable';
		}

		/**
		 * The last refusal for a background add's answer.
		 *
		 * @return array|null code, message.
		 */
		public static function refusal_answer() {
			if ( ! is_wp_error( self::$refusal ) ) {
				return null;
			}
			return array(
				'code'    => (string) self::$refusal->get_error_code(),
				'message' => wp_strip_all_tags( self::$refusal->get_error_message() ),
			);
		}

		/* ---------------------------------------------------------------- Cart lines */

		/**
		 * The booking of each cart line ( the newest hold, booking or ended hold made for it ).
		 *
		 * @param int[] $tempcart_ids Cart lines.
		 * @param bool  $fresh        Read again.
		 * @return array tempcart id => booking or null.
		 */
		public static function lines( $tempcart_ids, $fresh = false ) {
			global $wpdb;
			$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $tempcart_ids ) ) ) );
			$need = array();
			foreach ( $ids as $id ) {
				if ( $fresh || ! array_key_exists( $id, self::$lines ) ) {
					$need[]             = $id;
					self::$lines[ $id ] = null;
				}
			}
			if ( $need && class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready() ) {
				$rows = $wpdb->get_results( 'SELECT * FROM ec_booking WHERE tempcart_id IN ( ' . implode( ',', $need ) . " ) AND status IN ( 'held', 'expired', 'requested', 'booked' ) ORDER BY booking_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
				foreach ( (array) $rows as $row ) {
					self::$lines[ (int) $row->tempcart_id ] = $row;
				}
			}
			$out = array();
			foreach ( $ids as $id ) {
				$out[ $id ] = self::$lines[ $id ];
			}
			return $out;
		}

		/**
		 * One cart line's booking.
		 *
		 * @param int  $tempcart_id Cart line.
		 * @param bool $fresh       Read again.
		 * @return object|null
		 */
		public static function line( $tempcart_id, $fresh = false ) {
			$lines = self::lines( array( (int) $tempcart_id ), $fresh );
			return isset( $lines[ (int) $tempcart_id ] ) ? $lines[ (int) $tempcart_id ] : null;
		}

		/**
		 * A booking line's price ( ec_cartitem ): its hold's.
		 *
		 * @param int $tempcart_id Cart line.
		 * @return float|null Null for a line that is not a booking.
		 */
		public static function line_price( $tempcart_id ) {
			$booking = self::line( $tempcart_id );
			return $booking ? (float) $booking->price : null;
		}

		/**
		 * Forget the lines read this request.
		 */
		public static function forget() {
			self::$lines   = array();
			self::$request = null;
		}

		/**
		 * A cart's booking lines: tempcart id => booking or null ( a booking product's line with nothing holding it ).
		 *
		 * @param ec_cart $cart The cart.
		 * @return array
		 */
		public static function cart_lines( $cart ) {
			$ids = array();
			if ( is_object( $cart ) && isset( $cart->cart ) && is_array( $cart->cart ) ) {
				foreach ( $cart->cart as $item ) {
					if ( isset( $item->cartitem_id, $item->product_id ) && wp_easycart_bookings::is_booking( (int) $item->product_id ) ) {
						$ids[] = (int) $item->cartitem_id;
					}
				}
			}
			return $ids ? self::lines( $ids ) : array();
		}

		/**
		 * What stops a cart with bookings from being placed now ( wp_easycart_pickup_error: order_errors(), the classic Place order,
		 * the Stripe wallet, Square and PayPal before they take money ): a line nothing holds, booking closed, or what WP EasyCart PRO
		 * finds ( a hold that ended and whose time someone else took ).
		 *
		 * @param string  $error An earlier problem.
		 * @param ec_cart $cart  The cart.
		 * @return string
		 */
		public static function checkout_error( $error, $cart ) {
			if ( '' !== (string) $error || ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return (string) $error;
			}
			$lines = self::cart_lines( $cart );
			if ( ! $lines ) {
				return '';
			}
			foreach ( $lines as $booking ) {
				if ( ! $booking ) {
					return 'booking_unavailable';
				}
			}
			if ( ! self::enabled() ) {
				return 'booking_off';
			}
			/**
			 * What stops a cart's bookings ( '' none ). WP EasyCart PRO keeps the holds going here and checks a hold that ended.
			 *
			 * @since 6.0.8
			 * @param string  $error ''.
			 * @param ec_cart $cart  The cart.
			 * @param array   $lines tempcart id => booking.
			 */
			return (string) apply_filters( 'wp_easycart_booking_cart_error', '', $cart, $lines );
		}

		/**
		 * The notices for CODES ( ec_cartpage::cart_error_notes() ).
		 *
		 * @param array $notes code => text.
		 * @return array
		 */
		public static function cart_notes( $notes ) {
			foreach ( self::CODES as $code ) {
				$notes[ $code ] = self::text( $code );
			}
			return $notes;
		}

		/**
		 * CODES are cart errors a page may show ( ?ec_cart_error= ).
		 *
		 * @param string[] $codes Codes.
		 * @return string[]
		 */
		public static function valid_errors( $codes ) {
			return array_merge( (array) $codes, self::CODES );
		}

		/* ---------------------------------------------------------------- Booking requests ( PR 4b, D7 ) */

		/**
		 * Whether this session's cart holds a booking the store confirms itself. Checkout then places the order unpaid: the one way to
		 * pay offered is Request to book ( Bill later's row, worded for a request, whatever Bill later's own switch says ), with no
		 * card, wallet or PayPal, and the store's Accept sends the pay link. One query a request; false while shoppers can't book.
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function request_checkout() {
			if ( null !== self::$request ) {
				return self::$request;
			}
			self::$request = false;
			if ( ! self::enabled() || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) || empty( $GLOBALS['ec_cart_data']->ec_cart_id ) ) {
				return false;
			}
			global $wpdb;
			$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT p.booking_settings FROM ec_tempcart t INNER JOIN ec_product p ON p.product_id = t.product_id WHERE t.session_id = %s AND p.is_booking_type = 1', (string) $GLOBALS['ec_cart_data']->ec_cart_id ) );
			foreach ( (array) $rows as $json ) {
				$settings = wp_easycart_bookings::settings( (string) $json );
				if ( 'request' === $settings['confirm'] ) {
					self::$request = true;
					break;
				}
			}
			/**
			 * Whether this checkout is a booking request ( placed unpaid; the store accepts it, then the customer pays ).
			 *
			 * @since 6.0.8
			 * @param bool $request The cart holds a booking the store confirms itself.
			 */
			self::$request = (bool) apply_filters( 'wp_easycart_booking_request_checkout', self::$request );
			return self::$request;
		}

		/**
		 * Filter wp_easycart_checkout_payment_method_allowed: a booking request is placed unpaid, so only Request to book ( manual_bill ).
		 *
		 * @since 6.0.8
		 * @param bool   $allowed  Allowed so far.
		 * @param string $method   credit_card, manual_bill, third_party or affirm.
		 * @return bool
		 */
		public static function payment_allowed( $allowed, $method ) {
			if ( $allowed && 'manual_bill' !== (string) $method && self::request_checkout() ) {
				return false;
			}
			return $allowed;
		}

		/**
		 * Filter wpeasycart_express_checkout_allowed: no wallet or PayPal button takes money for a booking request.
		 *
		 * @since 6.0.8
		 * @param bool $allowed Allowed so far.
		 * @return bool
		 */
		public static function express_allowed( $allowed ) {
			return $allowed && ! self::request_checkout();
		}

		/**
		 * Filter wp_easycart_language_text: a booking request's checkout says Request to book and SEND BOOKING REQUEST.
		 *
		 * @since 6.0.8
		 * @param string $text    The phrase.
		 * @param string $section Section.
		 * @param string $key     Key.
		 * @return string
		 */
		public static function checkout_words( $text, $section, $key ) {
			if ( 'cart_payment_information' !== $section || ! in_array( $key, array( 'cart_payment_information_manual_payment', 'cart_payment_information_submit_order_button' ), true ) ) {
				return $text;
			}
			if ( ( is_admin() && ! wp_doing_ajax() ) || ! self::request_checkout() ) {
				return $text;
			}
			return 'cart_payment_information_manual_payment' === $key ? self::text( 'request_pay_label' ) : self::text( 'request_button' );
		}

		/**
		 * What Request to book says under it ( in place of Bill later's bank details ).
		 *
		 * @since 6.0.8
		 * @return string HTML.
		 */
		public static function request_text() {
			return self::text( 'request_pay_text' );
		}

		/**
		 * Whether an order holds a booking request the store hasn't answered yet ( it is not paid before the store says yes ).
		 *
		 * @since 6.0.8
		 * @param int $order_id Order.
		 * @return bool
		 */
		public static function order_waiting( $order_id ) {
			if ( (int) $order_id <= 0 || ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return false;
			}
			foreach ( wp_easycart_bookings::for_order( (int) $order_id ) as $booking ) {
				if ( 'requested' === $booking->status && ! wp_easycart_bookings::is_accepted( $booking ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Under a cart line: when, who, and how long the time is held.
		 *
		 * @param ec_cartitem|object $item Cart line.
		 */
		public static function print_cart_line( $item ) {
			if ( ! is_object( $item ) || empty( $item->cartitem_id ) || empty( $item->product_id ) || ! wp_easycart_bookings::is_booking( (int) $item->product_id ) ) {
				return;
			}
			$booking = self::line( (int) $item->cartitem_id );
			if ( ! $booking ) {
				echo '<div class="ec_cart_booking is-missing" data-wpec-booking="0"><div class="ec_cart_booking_hold">' . wp_kses_post( self::text( 'booking_unavailable' ) ) . '</div></div>';
				return;
			}
			/**
			 * A cart line's booking as it prints ( WP EasyCart PRO keeps a hold going while the cart is open ).
			 *
			 * @since 6.0.8
			 * @param object $booking Booking.
			 * @param object $item    Cart line.
			 */
			$booking = apply_filters( 'wp_easycart_booking_cart_line', $booking, $item );
			$people  = self::who_text( $booking );
			$ended   = 'expired' === $booking->status || ( 'held' === $booking->status && strtotime( $booking->hold_expires_at . ' UTC' ) <= time() );
			echo '<div class="ec_cart_booking' . ( $ended ? ' is-ended' : '' ) . '" data-wpec-booking="' . esc_attr( (int) $booking->booking_id ) . '">';
			echo '<div class="ec_cart_booking_when">' . esc_html( wp_easycart_bookings::when_text( $booking ) ) . '</div>';
			$series = wp_easycart_bookings::series_text( $booking ); /* PR 8b: Every week · 2 of 6 */
			if ( '' !== $series ) {
				echo '<div class="ec_cart_booking_series">' . esc_html( $series ) . '</div>';
			}
			if ( '' !== $people ) {
				echo '<div class="ec_cart_booking_people">' . esc_html( $people ) . '</div>';
			}
			if ( $ended ) {
				echo '<div class="ec_cart_booking_hold" role="status">' . wp_kses_post( self::text( 'hold_ended' ) ) . '</div>';
			} elseif ( 'held' === $booking->status && ! empty( $booking->hold_expires_at ) ) {
				$until = wp_date( (string) get_option( 'time_format', 'g:i a' ), strtotime( $booking->hold_expires_at . ' UTC' ) );
				echo '<div class="ec_cart_booking_hold">' . wp_kses_post( self::text( 'held_until', array( 'time' => $until ) ) ) . '</div>';
			}
			$settings = wp_easycart_bookings::settings( wp_easycart_bookings::product_row( (int) $booking->product_id ) );
			if ( 'request' === $settings['confirm'] ) {
				echo '<div class="ec_cart_booking_note">' . wp_kses_post( self::text( 'request_note' ) ) . '</div>';
			}
			if ( class_exists( 'wp_easycart_booking_policy' ) ) {
				echo '<div class="ec_cart_booking_policy_line">' . wp_kses_post( wp_easycart_booking_policy::text( wp_easycart_booking_policy::product_policy( (int) $booking->product_id ) ) ) . '</div>'; /* 6.0.8 PR 4c */
			}
			if ( class_exists( 'wp_easycart_booking_deposits' ) ) {
				$deposit = wp_easycart_booking_deposits::line_text( $booking ); /* PR 7: a deposit now, the rest by a date */
				if ( '' !== $deposit ) {
					echo '<div class="ec_cart_booking_deposit">' . esc_html( $deposit ) . '</div>';
				}
			}
			if ( class_exists( 'wp_easycart_booking_passes' ) ) {
				$paid = wp_easycart_booking_passes::pay_text( $booking ); /* PR 8: a pass's credits, or a member's price */
				if ( '' !== $paid ) {
					echo '<div class="ec_cart_booking_note ec_cart_booking_paid_with">' . esc_html( $paid ) . '</div>';
				}
			}
			if ( ! empty( $settings['damage']['amount'] ) ) {
				echo '<div class="ec_cart_booking_note ec_cart_booking_damage">' . wp_kses_post( self::text( 'damage_note', array( 'amount' => wp_easycart_booking_deposits::money( (float) $settings['damage']['amount'] ) ) ) ) . '</div>'; /* PR 7 */
			}
			echo '</div>';
		}

		/* ---------------------------------------------------------------- The order */

		/**
		 * An order's bookings as a list ( the confirmation page and My Account ).
		 *
		 * @param int    $order_id Order.
		 * @param string $context  confirmation | account.
		 * @return string HTML.
		 */
		public static function order_html( $order_id, $context = 'confirmation' ) {
			$bookings = class_exists( 'wp_easycart_bookings' ) ? wp_easycart_bookings::for_order( (int) $order_id ) : array();
			if ( ! $bookings ) {
				return '';
			}
			/* 6.0.8 PR 4c: My Account's order page draws each booking as its card ( what the policy allows now, Move and Cancel ). */
			if ( 'account' === $context && class_exists( 'wp_easycart_booking_account' ) ) {
				$cards = wp_easycart_booking_account::order_cards( (int) $order_id );
				if ( '' !== $cards ) {
					return '<div class="ec_order_bookings ec_order_bookings_account"><h3 class="ec_order_bookings_title">' . wp_kses_post( self::text( 'your_bookings' ) ) . '</h3>' . self::due_html( (int) $order_id ) . $cards . self::links_html( '', class_exists( 'wp_easycart_booking_tickets' ) ? wp_easycart_booking_tickets::link_html( (int) $order_id, false ) : '' ) . '</div>';
				}
			}
			$html = '<div class="ec_order_bookings ec_order_bookings_' . esc_attr( $context ) . '"><h3 class="ec_order_bookings_title">' . wp_kses_post( self::text( 'your_bookings' ) ) . '</h3>' . self::due_html( (int) $order_id ) . '<ul class="ec_order_bookings_list">';
			foreach ( $bookings as $booking ) {
				$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
				$people  = self::who_text( $booking );
				$html   .= '<li class="ec_order_booking is-' . esc_attr( $booking->status ) . '">';
				$html   .= '<div class="ec_order_booking_title">' . esc_html( $product ? wp_easycart_language()->convert_text( $product->title ) : '' ) . '</div>';
				$html   .= '<div class="ec_order_booking_when">' . esc_html( wp_easycart_bookings::when_text( $booking ) ) . '</div>';
				$series  = wp_easycart_bookings::series_text( $booking ); /* PR 8b */
				$html   .= '' !== $series ? '<div class="ec_order_booking_series">' . esc_html( $series ) . '</div>' : '';
				if ( '' !== $people ) {
					$html .= '<div class="ec_order_booking_people">' . esc_html( $people ) . '</div>';
				}
				$html .= self::guests_html( $booking ); /* PR 6a */
				$paid  = class_exists( 'wp_easycart_booking_passes' ) ? wp_easycart_booking_passes::pay_text( $booking ) : ''; /* PR 8 */
				$html .= '' !== $paid ? '<div class="ec_order_booking_paid_with">' . esc_html( $paid ) . '</div>' : '';
				$html .= '<div class="ec_order_booking_status">' . wp_kses_post( self::status_words( $booking->status, $booking ) ) . '</div>';
				if ( class_exists( 'wp_easycart_booking_policy' ) && in_array( $booking->status, array( 'requested', 'booked' ), true ) ) {
					$html .= '<div class="ec_order_booking_policy">' . wp_kses_post( wp_easycart_booking_policy::text( wp_easycart_booking_policy::of( $booking ) ) ) . '</div>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
			$url   = self::ics_url( (int) $order_id );
			$html .= self::links_html(
				'' !== $url ? '<a class="ec_order_bookings_calendar" href="' . esc_url( $url ) . '" download>' . wp_kses_post( self::text( 'add_calendar' ) ) . '</a>' : '',
				class_exists( 'wp_easycart_booking_tickets' ) ? wp_easycart_booking_tickets::link_html( (int) $order_id ) : '' /* 6.0.8 PR 5 */
			);
			return $html . '</div>';
		}

		/**
		 * The order's booking links in one spaced row ( Add to calendar, View your tickets, Download as PDF ran together: Matt ).
		 *
		 * @param string $calendar Add to calendar, or ''.
		 * @param string $tickets  The tickets' links, or ''.
		 * @return string
		 */
		private static function links_html( $calendar, $tickets ) {
			return ( '' === $calendar . $tickets ) ? '' : '<div class="ec_order_bookings_links">' . $calendar . $tickets . '</div>';
		}

		/**
		 * What the order still owes of its bookings and by when ( PR 7 ), with the pay link while it can be paid online: '' when
		 * nothing is due.
		 *
		 * @param int $order_id Order.
		 * @return string HTML.
		 */
		public static function due_html( $order_id ) {
			if ( ! class_exists( 'wp_easycart_booking_deposits' ) ) {
				return '';
			}
			$text = wp_easycart_booking_deposits::due_text( (int) $order_id );
			if ( '' === $text ) {
				return '';
			}
			$link = '';
			if ( wp_easycart_booking_deposits::due( (int) $order_id ) >= 0.005 && class_exists( 'wp_easycart_order_pay' ) && wp_easycart_order_pay::available() ) {
				$url  = (string) wp_easycart_order_pay::url( (int) $order_id );
				$link = '' !== $url ? ' <a class="ec_order_bookings_pay" href="' . esc_url( $url ) . '">' . wp_kses_post( self::text( 'deposit_pay_now' ) ) . '</a>' : '';
			}
			return '<p class="ec_order_bookings_due" role="status">' . esc_html( $text ) . $link . '</p>';
		}

		/**
		 * A booking's guests with their answers, for the shopper ( PR 6a ): '' when nobody answered a question.
		 *
		 * @param object $booking Booking.
		 * @return string HTML.
		 */
		public static function guests_html( $booking ) {
			$lines = array();
			foreach ( wp_easycart_bookings::guests( $booking ) as $guest ) {
				if ( $guest['answers'] ) {
					$lines[] = '<li>' . esc_html( wp_easycart_bookings::guest_line( $guest ) ) . '</li>';
				}
			}
			return $lines ? '<ul class="ec_order_booking_guests">' . implode( '', $lines ) . '</ul>' : '';
		}

		/**
		 * Who comes, in words: '' for a booking of one place with no people named ( "1 place" says nothing ).
		 *
		 * @param object $booking Booking.
		 * @return string
		 */
		public static function who_text( $booking ) {
			if ( ! wp_easycart_bookings::people( $booking ) && (int) $booking->places <= 1 ) {
				return '';
			}
			return wp_easycart_bookings::people_text( $booking );
		}

		/**
		 * A status in the shopper's words.
		 *
		 * @param string      $status  Status.
		 * @param object|null $booking PR 4b: the booking ( an accepted request waiting for payment, one that lapsed ).
		 * @return string HTML.
		 */
		public static function status_words( $status, $booking = null ) {
			if ( 'requested' === $status && $booking && wp_easycart_bookings::pay_by( $booking ) ) {
				return self::text( 'status_approved', array( 'time' => wp_easycart_bookings::moment_text( wp_easycart_bookings::pay_by( $booking ) ) ) );
			}
			if ( 'requested' === $status ) {
				return self::text( 'status_requested' );
			}
			if ( 'expired' === $status ) {
				return self::text( 'status_expired' );
			}
			if ( 'cancelled' === $status ) {
				return self::text( 'status_cancelled' );
			}
			if ( 'done' === $status ) {
				return self::text( 'status_done' ); /* 6.0.8 PR 4c: My Account's past bookings */
			}
			if ( 'no_show' === $status ) {
				return self::text( 'status_no_show' );
			}
			return self::text( 'status_booked' );
		}

		/**
		 * The order confirmation page.
		 *
		 * @param int $order_id Order.
		 */
		public static function print_confirmation( $order_id ) {
			echo self::order_html( (int) $order_id, 'confirmation' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in order_html().
		}

		/**
		 * My Account's order page.
		 *
		 * @param object $order ec_orderdisplay.
		 */
		public static function print_account( $order ) {
			if ( is_object( $order ) && isset( $order->order_id ) ) {
				echo self::order_html( (int) $order->order_id, 'account' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in order_html().
			}
		}

		/**
		 * The receipt email ( the customer's and the store's copy ).
		 *
		 * @param string $email     receipt | shipping.
		 * @param int    $order_id  Order.
		 * @param string $recipient customer | admin.
		 */
		public static function print_email( $email, $order_id = 0, $recipient = 'customer' ) {
			if ( 'receipt' !== $email || ! class_exists( 'wp_easycart_email_design' ) || ! class_exists( 'wp_easycart_bookings' ) ) {
				return;
			}
			$bookings = wp_easycart_bookings::for_order( (int) $order_id );
			if ( ! $bookings ) {
				return;
			}
			$html = wp_easycart_email_design::get_label( self::text( 'your_bookings' ) );
			foreach ( $bookings as $booking ) {
				$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
				$people  = self::who_text( $booking );
				$html   .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'strong' ) ) . 'padding-top:8px;">' . esc_html( $product ? wp_easycart_language()->convert_text( $product->title ) : '' ) . '</div>';
				$html   .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'text' ) ) . '">' . esc_html( wp_easycart_bookings::when_text( $booking ) ) . ( '' !== $people ? ' · ' . esc_html( $people ) : '' ) . '</div>';
				$series  = wp_easycart_bookings::series_text( $booking ); /* PR 8b */
				$html   .= '' !== $series ? '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . esc_html( $series ) . '</div>' : '';
				$html   .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . wp_kses_post( self::status_words( $booking->status, $booking ) ) . '</div>';
				$paid    = class_exists( 'wp_easycart_booking_passes' ) ? wp_easycart_booking_passes::pay_text( $booking ) : ''; /* PR 8 */
				$html   .= '' !== $paid ? '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . esc_html( $paid ) . '</div>' : '';
				if ( class_exists( 'wp_easycart_booking_policy' ) && in_array( $booking->status, array( 'requested', 'booked' ), true ) ) {
					$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . wp_kses_post( wp_easycart_booking_policy::text( wp_easycart_booking_policy::of( $booking ) ) ) . '</div>'; /* 6.0.8 PR 4c */
				}
				foreach ( wp_easycart_bookings::guests( $booking ) as $guest ) {
					/* PR 6a: each guest's answers ( and, in the store's copy, who signed the waiver ) */
					if ( $guest['answers'] || ( 'customer' !== $recipient && '' !== $guest['waiver_name'] ) ) {
						$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . esc_html( wp_easycart_bookings::guest_line( $guest, 'customer' !== $recipient ) ) . '</div>';
					}
				}
			}
			if ( class_exists( 'wp_easycart_booking_deposits' ) ) {
				$due = wp_easycart_booking_deposits::due_text( (int) $order_id ); /* PR 7: what is still due and by when */
				if ( '' !== $due ) {
					$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'strong' ) ) . 'padding-top:8px;">' . esc_html( $due ) . '</div>';
				}
			}
			$url = 'customer' === $recipient ? self::ics_url( (int) $order_id ) : '';
			if ( '' !== $url ) {
				$html .= wp_easycart_email_design::get_button(
					$url,
					wp_strip_all_tags( html_entity_decode( self::text( 'add_calendar' ), ENT_QUOTES, 'UTF-8' ) ),
					array(
						'variant' => 'secondary',
						'margin'  => '12px 0 0 0',
					)
				);
			}
			wp_easycart_email_design::block( $html, array( 'top' => 16 ) );
			if ( 'customer' === $recipient && class_exists( 'wp_easycart_booking_tickets' ) ) {
				$tickets = wp_easycart_booking_tickets::email_html( (int) $order_id ); /* 6.0.8 PR 5: the order's tickets */
				if ( '' !== $tickets ) {
					wp_easycart_email_design::block( $tickets, array( 'top' => 12 ) );
				}
			}
		}

		/* ---------------------------------------------------------------- Calendar file */

		/**
		 * The key of an order's calendar file ( an emailed link, no sign in ).
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function ics_key( $order_id ) {
			return substr( hash_hmac( 'sha256', 'wpec-booking-ics|' . (int) $order_id, wp_salt( 'auth' ) ), 0, 24 );
		}

		/**
		 * The address of an order's calendar file ( '' when it has no bookings ).
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function ics_url( $order_id ) {
			if ( (int) $order_id <= 0 ) {
				return '';
			}
			return add_query_arg(
				array(
					'wpec_booking_ics' => (int) $order_id,
					'k'                => self::ics_key( $order_id ),
				),
				home_url( '/' )
			);
		}

		/**
		 * Send an order's calendar file ( ?wpec_booking_ics=<order>&k=<key> ).
		 */
		public static function serve_ics() {
			if ( ! isset( $_GET['wpec_booking_ics'], $_GET['k'] ) || ! class_exists( 'wp_easycart_bookings' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an emailed link checked by its key.
				return;
			}
			$order_id = (int) $_GET['wpec_booking_ics']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked by its key.
			$key      = sanitize_text_field( wp_unslash( $_GET['k'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked here.
			if ( $order_id <= 0 || ! hash_equals( self::ics_key( $order_id ), $key ) ) {
				status_header( 404 );
				exit;
			}
			$bookings = wp_easycart_bookings::for_order( $order_id );
			if ( ! $bookings ) {
				status_header( 404 );
				exit;
			}
			nocache_headers();
			header( 'Content-Type: text/calendar; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="booking-' . $order_id . '.ics"' );
			echo wp_easycart_bookings::ics( $bookings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a calendar file, not HTML.
			exit;
		}

		/* ---------------------------------------------------------------- Timetable */

		/**
		 * [ec_booking_schedule product="12" days="14" title=""]: a timetable of a product's sessions, or of every product with sessions
		 * ( WP EasyCart PRO draws it ).
		 *
		 * @param array $atts Shortcode attributes.
		 * @return string
		 */
		public static function schedule_shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'product' => '',
					'days'    => 14,
					'title'   => '',
				),
				(array) $atts,
				'ec_booking_schedule'
			);
			$html = self::enabled() ? (string) apply_filters( 'wp_easycart_booking_schedule_html', '', $atts ) : '';
			if ( '' === $html && current_user_can( 'manage_options' ) ) {
				$html = '<div class="ec_cart_notice_row">' . esc_html__( 'The booking schedule shows here once WP EasyCart PRO takes bookings.', 'wp-easycart' ) . '</div>';
			}
			return $html;
		}
	}

	/**
	 * What a store card's button says for a product ( Book, Reserve … for bookings ).
	 *
	 * @since 6.0.8
	 * @param object $product A product.
	 * @param string $text    The card's usual words.
	 * @return string HTML.
	 */
	function wp_easycart_booking_button_text( $product, $text ) {
		if ( is_object( $product ) && ! empty( $product->is_booking_type ) && class_exists( 'wp_easycart_bookings' ) ) {
			return wp_easycart_booking_cart::button_text( $product );
		}
		return $text;
	}

endif;
