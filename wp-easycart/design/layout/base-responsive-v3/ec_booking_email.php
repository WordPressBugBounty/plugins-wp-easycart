<?php
/**
 * Booking emails ( Settings › Documents › Booking emails, 6.0.8 ): what a customer gets when their booking request is accepted ( with
 * the pay link and the time to pay by ) or declined, before their time ( a reminder ), and when a booking is moved, cancelled or lapses.
 *
 * Rendered by wp_easycart_booking_emails::render() with $document ( wp_easycart_document ): the order, the profile's switches
 * ( $document->show() ) and $document->args['booking'] = wp_easycart_booking_emails::facts() ( kind, title, when, who, with, where,
 * price, order_id, name, was, pay_by, pay_url, view, calendar, note, paid, why ). Words are the booking phrases email_*
 * ( wp_easycart_booking_emails::text() ). Copy this file to your wp-easycart-data layout folder to customise it; the file name must
 * stay the same.
 *
 * @since 6.0.8
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'wp_easycart_email_design' ) ) {
	require_once EC_PLUGIN_DIRECTORY . '/inc/classes/core/class-wp-easycart-email-design.php';
}
if ( ! class_exists( 'wp_easycart_booking_emails' ) || ! isset( $document ) || ! ( $document instanceof wp_easycart_document ) || ! $document->order || empty( $document->args['booking'] ) ) {
	return;
}

$ed       = 'wp_easycart_email_design';
$ec_be    = 'wp_easycart_booking_emails';
$ec_bf    = $document->args['booking'];
$ec_kind  = $ec_bf['kind'];
$ec_time  = $ec_bf['pay_by'] ? wp_easycart_bookings::moment_text( $ec_bf['pay_by'] ) : '';
$ec_store = class_exists( 'wp_easycart_refund_email' ) ? wp_easycart_refund_email::store_name() : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

$ed::open(
	wp_easycart_documents::open_args(
		$ec_be::TYPE,
		$document->fields,
		array(
			'title'     => $ec_be::subject( $ec_bf ),
			'preheader' => $ec_be::plain( 'email_heading_' . $ec_kind ),
		)
	)
);

/* Heading, greeting and first line */
$ed::section_start( array( 'top' => 20 ) );
$ed::heading( $ec_be::text( 'email_heading_' . $ec_kind ) );
$ed::paragraph( '' !== $ec_bf['name'] ? $ec_be::text( 'email_hello', array( 'name' => $ec_bf['name'] ) ) : $ec_be::text( 'email_hello_anon' ) );
$ed::paragraph( $ec_be::intro( $ec_bf ) );
$ed::section_end();

/* The booking */
$ed::section_start( array( 'top' => 4 ) );
$ed::card_start( array( 'padding' => '14px 16px' ) );
echo '<div style="' . esc_attr( $ed::css( 'strong' ) ) . 'font-size:16px;padding-bottom:4px;">' . esc_html( $ec_bf['title'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
$ed::key_values(
	array(
		array(
			'label' => $ec_be::text( 'email_label_when' ),
			'value' => in_array( $ec_kind, array( 'cancelled', 'declined', 'expired' ), true ) ? '<span style="text-decoration:line-through;">' . esc_html( $ec_bf['when'] ) . '</span>' : esc_html( $ec_bf['when'] ),
		),
		array(
			'label' => $ec_be::text( 'email_label_was' ),
			'value' => ( 'changed' === $ec_kind && '' !== $ec_bf['was'] ) ? '<span style="text-decoration:line-through;color:#6b7280;">' . esc_html( $ec_bf['was'] ) . '</span>' : '',
		),
		array(
			'label' => $ec_be::text( 'email_label_who' ),
			'value' => $document->show( 'people' ) ? esc_html( $ec_bf['who'] ) : '',
		),
		array(
			'label' => $ec_be::text( 'email_label_with' ),
			'value' => $document->show( 'with' ) ? esc_html( $ec_bf['with'] ) : '',
		),
		array(
			'label' => $ec_be::text( 'email_label_where' ),
			'value' => $document->show( 'where' ) ? esc_html( $ec_bf['where'] ) : '',
		),
		array(
			'label' => $ec_be::text( 'email_label_price' ),
			'value' => ( $document->show( 'price' ) && $ec_bf['price'] > 0 ) ? $ed::money( (float) $ec_bf['price'] ) : '',
		),
		array(
			'label' => $ec_be::text( 'email_label_order' ),
			'value' => ( $document->show( 'order_number' ) && $ec_bf['order_id'] ) ? esc_html( '#' . $ec_bf['order_id'] ) : '',
			'mono'  => true,
		),
	),
	array( 'per_row' => 2 )
);
$ed::card_end();
$ed::section_end();

/* Pay now ( a request accepted, to pay; 6.0.8 PR 7: the rest of a deposit, a card that could not be charged, a fee ) */
if ( in_array( $ec_kind, array( 'approved', 'balance', 'charge_failed', 'fee' ), true ) && '' !== $ec_bf['pay_url'] ) {
	$ed::section_start( array( 'top' => 8 ) );
	$ed::button( $ec_bf['pay_url'], $ec_be::plain( 'email_pay_button' ), array( 'margin' => '4px 0 6px 0' ) );
	if ( 'approved' === $ec_kind && '' !== $ec_time ) {
		$ed::paragraph( $ec_be::text( 'email_pay_by', array( 'time' => $ec_time ) ), array( 'margin' => '6px 0 0 0' ) );
	}
	$ed::section_end();
}

/* The store's note */
if ( $document->show( 'note' ) && '' !== $ec_bf['note'] ) {
	$ed::section_start( array( 'top' => 12 ) );
	$ed::label( $ec_be::text( 'email_note_title', array( 'store' => $ec_store ) ) );
	$ed::card_start(
		array(
			'padding'    => '12px 14px',
			'background' => '#f1f8f7',
		)
	);
	echo nl2br( esc_html( $ec_bf['note'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then line breaks.
	$ed::card_end();
	$ed::section_end();
}

/* 6.0.8 PR 5: the booking's tickets ( a code and, with WP EasyCart PRO, a QR code for each guest ) */
if ( $document->show( 'tickets' ) && isset( $ec_bf['tickets'] ) && '' !== $ec_bf['tickets'] ) {
	$ed::block( $ec_bf['tickets'], array( 'top' => 12 ) );
}

/* Calendar and the order's page */
$ec_links = '';
if ( $document->show( 'calendar' ) && '' !== $ec_bf['calendar'] ) {
	$ec_links .= $ed::get_button(
		$ec_bf['calendar'],
		$ec_be::plain( 'add_calendar' ),
		array(
			'variant' => 'secondary',
			'margin'  => '0 0 8px 0',
		)
	);
}
if ( $document->show( 'view_link' ) && '' !== $ec_bf['view'] ) {
	$ec_links .= '<a href="' . esc_url( $ec_bf['view'] ) . '" target="_blank" style="' . esc_attr( $ed::css( 'link' ) ) . '">' . $ec_be::text( 'email_view' ) . '</a>';
}
$ed::section_start(
	array(
		'top'    => 12,
		'bottom' => 8,
	)
);
if ( 'cancelled' === $ec_kind ) {
	/* 6.0.8 PR 4c: what this cancellation gives back ( refunded, a refund to come, store credit ), else the general line. */
	$ed::paragraph( ( isset( $ec_bf['refund'] ) && '' !== $ec_bf['refund'] ) ? $ec_bf['refund'] : $ec_be::text( 'email_refund_note' ) );
}
if ( '' !== $ec_links ) {
	echo $ec_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
}
$ed::paragraph( $ec_be::text( 'email_closing' ), array( 'margin' => '12px 0 0 0' ) );
$ed::section_end();

/**
 * After a booking email's content, before its footer.
 *
 * @since 6.0.8
 * @param wp_easycart_document $document The document ( args['booking'] = the facts ).
 */
do_action( 'wp_easycart_booking_email_after', $document );

$ed::close( wp_easycart_documents::close_args( $ec_be::TYPE, $document->fields, array( 'signature_text' => false ) ) );
