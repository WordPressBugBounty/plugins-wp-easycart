<?php
/**
 * Settings › Bookings ( V2 declaration ).
 *
 * 6.0.8, bookings PR 4d ( the bookings plan: D8 holds, D12 the EU exemption, D14
 * reminders, D22 words ). The store's own rules for bookings: how long a time is held while a shopper checks out ( WP EasyCart PRO's
 * engine reads it for every hold ), and what a new booking product starts with: its reminders, the time to pay once a request is
 * accepted, its changes and cancellations policy and the EU exemption. A product keeps its own once saved ( the product editor's
 * Booking section ). The page itself is the Bookings setup area ( admin/inc/setup/wp_easycart_admin_setup_bookings.php ), drawn at this
 * page's address; this declaration keeps every setting, its sanitizing, search words and Recent changes.
 *
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_easycart_settings_bookings_sanitize_tiers' ) ) {
	/**
	 * Cancellation tiers as "hours=refund percent" entries, most hours first, each hours once ( wp_easycart_bookings::parse_tiers() ).
	 *
	 * @param mixed $value Posted.
	 * @return string
	 */
	function wp_easycart_settings_bookings_sanitize_tiers( $value ) {
		$value = is_array( $value ) ? implode( ',', $value ) : (string) $value;
		$tiers = array();
		foreach ( explode( ',', $value ) as $entry ) {
			$parts = explode( '=', $entry, 2 );
			if ( 2 !== count( $parts ) || ! is_numeric( trim( $parts[0] ) ) || ! is_numeric( trim( $parts[1] ) ) ) {
				continue;
			}
			$hours           = max( 0, min( 24 * 365, (int) trim( $parts[0] ) ) );
			$tiers[ $hours ] = $hours . '=' . max( 0, min( 100, (int) trim( $parts[1] ) ) );
		}
		krsort( $tiers );
		return implode( ',', $tiers );
	}
}

if ( ! function_exists( 'wp_easycart_settings_bookings_render_words' ) ) {
	/**
	 * The words shoppers read ( D22 ): where they are changed.
	 */
	function wp_easycart_settings_bookings_render_words() {
		$url = add_query_arg( 'find', rawurlencode( 'booking' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' ) );
		echo '<p class="ecst-row-desc">' . esc_html__( 'Book, Reserve, Book a place, Get tickets, the held-for-you line and every booking email’s words are in Settings › Language, in the Bookings section, in each of the store’s languages. A product can have its own button words in its Booking section.', 'wp-easycart' ) . '</p>';
		echo '<p><a class="ecst-btn" href="' . esc_url( $url ) . '">' . esc_html__( 'Change the words', 'wp-easycart' ) . '</a></p>';
	}
}

$ecst_booking_legacy = array(
	'page'    => 'bookings',
	'section' => 'Bookings',
	'label'   => 'New in 6.0.8',
);

return array(
	'slug'        => 'bookings',
	'title'       => __( 'Bookings', 'wp-easycart' ),
	'description' => __( 'How long a time is held at checkout, and the reminders, policy and EU exemption every new booking product starts with.', 'wp-easycart' ),
	'group'       => 'store',
	'order'       => 25,
	'plan'        => 'pro',
	'icon'        => 'calendar-alt',
	'docs'        => array(),
	'legacy'      => array(),
	'upsell'      => 'bookings',
	'sections'    => array(
		'holds'      => array(
			'title'           => __( 'Holding a time at checkout', 'wp-easycart' ),
			'icon'            => 'timer',
			'hint'            => __( 'A time added to the cart is kept for the shopper while they check out, so it can’t be sold twice.', 'wp-easycart' ),
			'pro'             => true,
			'pro_min_version' => '6.0.8',
			'fields'          => array(
				'ec_option_booking_hold_minutes' => array(
					'type'     => 'number',
					'label'    => __( 'Hold a time for', 'wp-easycart' ),
					'desc'     => __( 'Kept going while the checkout page is open, never more than 60 minutes in all. 15 minutes is usual.', 'wp-easycart' ),
					'default'  => 15,
					'min'      => 5,
					'max'      => 60,
					'unit'     => __( 'minutes', 'wp-easycart' ),
					'keywords' => array( 'hold', 'reserve', 'checkout timer', 'cart timer', 'double booking' ),
					'legacy'   => $ecst_booking_legacy,
				),
			),
		),
		'reminders'  => array(
			'title'           => __( 'Reminders', 'wp-easycart' ),
			'icon'            => 'bell',
			'hint'            => __( 'The emails a customer gets before their time. New booking products start with these; each product can have its own.', 'wp-easycart' ),
			'pro'             => true,
			'pro_min_version' => '6.0.8',
			'fields'          => array(
				'ec_option_booking_remind'   => array(
					'type'     => 'select',
					'label'    => __( 'Reminder email', 'wp-easycart' ),
					'desc'     => __( 'The largest cut in no-shows comes from a reminder the day before.', 'wp-easycart' ),
					'default'  => '24',
					'options'  => array(
						'0'   => __( 'None', 'wp-easycart' ),
						'2'   => __( '2 hours before', 'wp-easycart' ),
						'6'   => __( '6 hours before', 'wp-easycart' ),
						'12'  => __( '12 hours before', 'wp-easycart' ),
						'24'  => __( '1 day before', 'wp-easycart' ),
						'48'  => __( '2 days before', 'wp-easycart' ),
						'72'  => __( '3 days before', 'wp-easycart' ),
						'168' => __( '1 week before', 'wp-easycart' ),
					),
					'keywords' => array( 'reminder', 'no-show', 'no show', 'email before' ),
					'legacy'   => $ecst_booking_legacy,
				),
				'ec_option_booking_remind_2' => array(
					'type'    => 'select',
					'label'   => __( 'A second reminder', 'wp-easycart' ),
					'desc'    => __( 'Closer to the time, for appointments booked well ahead.', 'wp-easycart' ),
					'default' => '0',
					'options' => array(
						'0'  => __( 'None', 'wp-easycart' ),
						'1'  => __( '1 hour before', 'wp-easycart' ),
						'2'  => __( '2 hours before', 'wp-easycart' ),
						'3'  => __( '3 hours before', 'wp-easycart' ),
						'6'  => __( '6 hours before', 'wp-easycart' ),
						'12' => __( '12 hours before', 'wp-easycart' ),
					),
					'legacy'  => $ecst_booking_legacy,
				),
			),
		),
		'requests'   => array(
			'title'           => __( 'Request to book', 'wp-easycart' ),
			'icon'            => 'check-circle',
			'hint'            => __( 'For products you confirm yourself: the customer pays once you accept.', 'wp-easycart' ),
			'pro'             => true,
			'pro_min_version' => '6.0.8',
			'fields'          => array(
				'ec_option_booking_pay_hours' => array(
					'type'     => 'select',
					'label'    => __( 'Time to pay once you accept', 'wp-easycart' ),
					'desc'     => __( 'After that the places go back on sale. New booking products start with this.', 'wp-easycart' ),
					'default'  => '24',
					'options'  => array(
						'12'  => __( '12 hours', 'wp-easycart' ),
						'24'  => __( '1 day', 'wp-easycart' ),
						'48'  => __( '2 days', 'wp-easycart' ),
						'72'  => __( '3 days', 'wp-easycart' ),
						'168' => __( '1 week', 'wp-easycart' ),
					),
					'keywords' => array( 'request', 'approve', 'accept', 'pay link', 'pay by' ),
					'legacy'   => $ecst_booking_legacy,
				),
			),
		),
		'policy'     => array(
			'title'           => __( 'Changes and cancellations', 'wp-easycart' ),
			'icon'            => 'refresh',
			'hint'            => __( 'What customers may do in My Account, and what a cancellation gives back. New booking products start with this policy; a booking keeps the one it was sold with.', 'wp-easycart' ),
			'pro'             => true,
			'pro_min_version' => '6.0.8',
			'fields'          => array(
				'ec_option_booking_policy_cancel_online' => array(
					'type'     => 'toggle',
					'label'    => __( 'Customers can cancel online', 'wp-easycart' ),
					'desc'     => __( 'Off: only you cancel a booking.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'cancellation policy', 'refund policy', 'cancel' ),
					'legacy'   => $ecst_booking_legacy,
				),
				'ec_option_booking_policy_cancel'        => array(
					'type'      => 'pairs',
					'separator' => ',',
					'pair'      => array(
						'key'   => array(
							'label'       => __( 'Up to hours before', 'wp-easycart' ),
							'placeholder' => '24',
							'inputmode'   => 'numeric',
						),
						'value' => array(
							'label'       => __( 'Refund ( % )', 'wp-easycart' ),
							'placeholder' => '100',
							'inputmode'   => 'numeric',
						),
						'join'  => '=',
						'add'   => __( 'Add a step', 'wp-easycart' ),
					),
					'label'     => __( 'What a cancellation gives back', 'wp-easycart' ),
					'desc'      => __( 'Each step is how long before the time, and how much comes back then: 48 hours 100 %, 24 hours 50 %. After the last step a booking can’t be cancelled online.', 'wp-easycart' ),
					'default'   => '24=100',
					'sanitize'  => 'wp_easycart_settings_bookings_sanitize_tiers',
					'parent'    => 'ec_option_booking_policy_cancel_online',
					'show_when' => '1',
					'legacy'    => $ecst_booking_legacy,
				),
				'ec_option_booking_policy_credit'        => array(
					'type'      => 'toggle',
					'label'     => __( 'Give store credit, not money', 'wp-easycart' ),
					'desc'      => __( 'A cancellation in time gets a gift card for what comes back.', 'wp-easycart' ),
					'default'   => 0,
					'parent'    => 'ec_option_booking_policy_cancel_online',
					'show_when' => '1',
					'keywords'  => array( 'store credit', 'gift card' ),
					'legacy'    => $ecst_booking_legacy,
				),
				'ec_option_booking_policy_auto_refund'   => array(
					'type'      => 'toggle',
					'label'     => __( 'Refund automatically', 'wp-easycart' ),
					'desc'      => __( 'Through Stripe, Square or PayPal as soon as the customer cancels. Off: the refund waits for you on the order.', 'wp-easycart' ),
					'default'   => 0,
					'parent'    => 'ec_option_booking_policy_cancel_online',
					'show_when' => '1',
					'keywords'  => array( 'automatic refund' ),
					'legacy'    => $ecst_booking_legacy,
				),
				'ec_option_booking_policy_move'          => array(
					'type'     => 'toggle',
					'label'    => __( 'Customers can move a booking', 'wp-easycart' ),
					'desc'     => __( 'To another time at the same price, keeping the order and the payment.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'reschedule', 'move', 'change time' ),
					'legacy'   => $ecst_booking_legacy,
				),
				'ec_option_booking_policy_move_hours'    => array(
					'type'      => 'select',
					'label'     => __( 'Until', 'wp-easycart' ),
					'default'   => '12',
					'options'   => array(
						'0'  => __( 'The time itself', 'wp-easycart' ),
						'2'  => __( '2 hours before', 'wp-easycart' ),
						'6'  => __( '6 hours before', 'wp-easycart' ),
						'12' => __( '12 hours before', 'wp-easycart' ),
						'24' => __( '1 day before', 'wp-easycart' ),
						'48' => __( '2 days before', 'wp-easycart' ),
						'72' => __( '3 days before', 'wp-easycart' ),
					),
					'parent'    => 'ec_option_booking_policy_move',
					'show_when' => '1',
					'legacy'    => $ecst_booking_legacy,
				),
			),
		),
		'withdrawal' => array(
			'title'           => __( 'EU right of withdrawal', 'wp-easycart' ),
			'icon'            => 'scale',
			'hint'            => __( 'EU law lets leisure, accommodation, car hire and catering on a set date skip the 14-day right of withdrawal ( Art. 16(l) ). A default, not legal advice.', 'wp-easycart' ),
			'pro'             => true,
			'pro_min_version' => '6.0.8',
			'fields'          => array(
				'ec_option_booking_eu_exempt' => array(
					'type'     => 'toggle',
					'label'    => __( 'Mark new stays, rentals and sessions as exempt', 'wp-easycart' ),
					'desc'     => __( 'Sets their “No right of withdrawal ( EU )” switch. Appointments keep the right: a consultation is a service it still covers.', 'wp-easycart' ),
					'default'  => 1,
					'keywords' => array( 'withdrawal', 'eu', 'cooling off', '16(l)', 'consumer rights' ),
					'legacy'   => $ecst_booking_legacy,
				),
			),
		),
		'words'      => array(
			'title'  => __( 'Words shoppers read', 'wp-easycart' ),
			'icon'   => 'message',
			'hint'   => __( 'Book, Reserve, Get tickets and the rest, in every language.', 'wp-easycart' ),
			'fields' => array(),
			'render' => 'wp_easycart_settings_bookings_render_words',
		),
	),
);
