<?php
/**
 * Ready for pickup ( Settings › Documents › Ready for pickup, 6.0.8 ): the email a customer gets when their order is ready to
 * collect, with where to pick it up, the order number to give and, for an order paid at pickup, what is left to pay. The same file
 * draws "We're making your order" ( $document->args['stage'] accepted ), which WP EasyCart PRO's order board sends when an order is
 * accepted and the store asks for it.
 *
 * Rendered by wp_easycart_documents::render( 'pickup_ready', ... ) with $document ( wp_easycart_document ): the order, its lines,
 * the profile's switches ( $document->show() ). Words are the documents phrases pickup_* ( wp_easycart_pickup_ready::text() ). Copy
 * this file to your wp-easycart-data layout folder to customise it; the file name must stay the same.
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
if ( ! class_exists( 'wp_easycart_pickup_ready' ) ) {
	return;
}
if ( ! isset( $document ) || ! ( $document instanceof wp_easycart_document ) ) {
	$document = new wp_easycart_document( 'pickup_ready', isset( $order_id ) ? (int) $order_id : 0, wp_easycart_documents::resolve( 'pickup_ready', '', array(), isset( $order_id ) ? (int) $order_id : 0 ) );
}
if ( ! $document->order ) {
	return;
}

$ed          = 'wp_easycart_email_design';
$ec_pr       = 'wp_easycart_pickup_ready';
$ec_pr_lang  = wp_easycart_language();
$ec_pr_order = $document->order;
$ec_pr_id    = (int) $ec_pr_order->order_id;
$ec_pr_stage = ( isset( $document->args['stage'] ) && 'accepted' === $document->args['stage'] ) ? 'accepted' : 'ready';
$ec_pr_name  = trim( (string) $ec_pr_order->billing_first_name );
$ec_pr_time  = (string) get_option( 'time_format', 'g:i a' );

$ed::open(
	wp_easycart_documents::open_args(
		'pickup_ready',
		$document->fields,
		array(
			'title'     => $ec_pr::subject( $ec_pr_id, $ec_pr_stage ),
			'preheader' => $ec_pr::plain( 'accepted' === $ec_pr_stage ? 'pickup_accepted_heading' : 'pickup_ready_heading' ),
		)
	)
);

/* Heading and first line */
$ed::section_start( array( 'top' => 20 ) );
if ( 'accepted' === $ec_pr_stage ) {
	$ed::heading( $ec_pr::text( 'pickup_accepted_heading' ) );
	$ed::paragraph( '' !== $ec_pr_name ? $ec_pr::text( 'pickup_accepted_intro', array( 'name' => $ec_pr_name, 'order_id' => (string) $ec_pr_id ) ) : $ec_pr::text( 'pickup_accepted_intro_no_name', array( 'order_id' => (string) $ec_pr_id ) ) );
} else {
	$ed::heading( $ec_pr::text( 'pickup_ready_heading' ) );
	$ed::paragraph( '' !== $ec_pr_name ? $ec_pr::text( 'pickup_ready_intro', array( 'name' => $ec_pr_name, 'order_id' => (string) $ec_pr_id ) ) : $ec_pr::text( 'pickup_ready_intro_no_name', array( 'order_id' => (string) $ec_pr_id ) ) );
}

/* Order number and when it is ready */
$ec_pr_when = '';
if ( $document->show( 'ready_time' ) && class_exists( 'wp_easycart_order_kitchen' ) ) {
	if ( 'accepted' === $ec_pr_stage ) {
		$ec_pr_due  = wp_easycart_order_kitchen::due( $ec_pr_order );
		$ec_pr_when = $ec_pr_due > 0 ? esc_html( wp_date( $ec_pr_time, $ec_pr_due ) ) : '';
	} else {
		$ec_pr_ready = wp_easycart_order_kitchen::utc( isset( $ec_pr_order->ready_at ) ? $ec_pr_order->ready_at : '' );
		$ec_pr_when  = esc_html( wp_date( $ec_pr_time, $ec_pr_ready > 0 ? $ec_pr_ready : time() ) );
	}
}
$ed::key_values(
	array(
		array(
			'label' => wp_easycart_documents::text( 'order_number', __( 'Order', 'wp-easycart' ) ),
			'value' => $document->show( 'order_number' ) ? esc_html( '#' . $ec_pr_id ) : '',
			'mono'  => true,
		),
		array(
			'label' => $ec_pr::text( 'accepted' === $ec_pr_stage ? 'pickup_ready_about_label' : 'pickup_ready_since_label' ),
			'value' => $ec_pr_when,
		),
	)
);
$ed::section_end();

/* Where to pick it up: the order's location, else the store's business address */
$ec_pr_where = array();
if ( $document->show( 'where' ) ) {
	$ec_pr_location = class_exists( 'wp_easycart_order_pickup' ) ? wp_easycart_order_pickup::location( $ec_pr_order ) : null;
	if ( $ec_pr_location ) {
		$ec_pr_where[] = '<strong>' . esc_html( (string) $ec_pr_location->location_label ) . '</strong>';
		$ec_pr_address = wp_easycart_order_pickup::address_text( $ec_pr_location );
		if ( '' !== $ec_pr_address ) {
			$ec_pr_where[] = esc_html( $ec_pr_address );
		}
		if ( isset( $ec_pr_location->phone ) && '' !== trim( (string) $ec_pr_location->phone ) ) {
			$ec_pr_where[] = esc_html( trim( (string) $ec_pr_location->phone ) );
		}
	} elseif ( class_exists( 'wp_easycart_business' ) && method_exists( 'wp_easycart_business', 'lines' ) ) {
		foreach ( (array) wp_easycart_business::lines() as $ec_pr_line_text ) {
			$ec_pr_where[] = esc_html( (string) $ec_pr_line_text );
		}
	}
}
$ed::section_start( array( 'top' => 4 ) );
if ( $ec_pr_where ) {
	$ed::label( $ec_pr::text( 'pickup_where_title' ) );
	$ed::card_start( array( 'padding' => '12px 16px' ) );
	echo implode( '<br />', $ec_pr_where ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line escaped above.
	$ed::card_end();
}
/* An order paid at pickup: what is left to pay */
if ( $document->show( 'to_pay' ) && class_exists( 'wp_easycart_order_payments' ) && class_exists( 'wp_easycart_order_kitchen' ) && ! wp_easycart_order_kitchen::is_paid( $ec_pr_order ) ) {
	$ec_pr_summary = wp_easycart_order_payments::summary( $ec_pr_order );
	$ec_pr_due_pay = isset( $ec_pr_summary['due'] ) ? (float) $ec_pr_summary['due'] : (float) $ec_pr_order->grand_total;
	if ( $ec_pr_due_pay > 0 ) {
		$ed::paragraph( $ec_pr::text( 'pickup_to_pay', array( 'amount' => array( 'html' => $ed::money( $ec_pr_due_pay ) ) ) ), array( 'margin' => '12px 0 0 0' ) );
	}
}
$ed::paragraph( $ec_pr::text( 'pickup_bring_number' ), array( 'margin' => '12px 0 0 0' ) );
/* 6.0.8 ( the restaurant orders plan's 4b ): I'm here, for a customer who tells the store where they are when they arrive */
if ( $document->show( 'here' ) && class_exists( 'wp_easycart_pickup_arrival' ) && wp_easycart_pickup_arrival::offered( $ec_pr_order ) ) {
	$ed::paragraph( wp_easycart_pickup_arrival::text( 'pickup_here_line' ), array( 'margin' => '16px 0 8px 0' ) );
	$ed::button( wp_easycart_pickup_arrival::url( $ec_pr_id ), html_entity_decode( wp_strip_all_tags( wp_easycart_pickup_arrival::text( 'pickup_here_button' ) ), ENT_QUOTES, 'UTF-8' ) );
}
$ed::section_end();

/* The items, without prices */
if ( $document->show( 'items' ) && $document->lines ) {
	$ed::section_start( array( 'top' => 8 ) );
	$ed::label( $ec_pr::text( 'pickup_items_title' ) );
	$ed::section_end();
	$ed::items_start(
		array(
			'product' => wp_kses_post( $ec_pr_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_1' ) ),
			'qty'     => wp_kses_post( $ec_pr_lang->get_text( 'cart_success', 'cart_payment_complete_details_header_2' ) ),
		)
	);
	foreach ( $document->lines as $ec_pr_line ) {
		$ed::item_start(
			array(
				'image_url'   => $document->show( 'image' ) ? $document->image_url( $ec_pr_line ) : '',
				'image_alt'   => $ec_pr_lang->convert_text( $ec_pr_line->title ),
				'image_width' => 64,
				'title_html'  => wp_easycart_escape_html( $ec_pr_lang->convert_text( $ec_pr_line->title ) ),
			)
		);
		if ( $document->show( 'options' ) ) {
			foreach ( $document->options( $ec_pr_line ) as $ec_pr_option ) {
				$ed::option_detail( esc_html( $ec_pr_option['label'] ), esc_html( $ec_pr_option['value'] ) );
			}
		}
		/**
		 * After an item's details on the Ready for pickup email.
		 *
		 * @since 6.0.8
		 * @param object               $ec_pr_line The order line.
		 * @param wp_easycart_document $document   The email.
		 */
		do_action( 'wp_easycart_pickup_ready_line_item', $ec_pr_line, $document );
		$ed::item_end( array( 'qty' => $ec_pr_line->quantity ) );
	}
	$ed::items_end();
}

$ed::section_start(
	array(
		'top'    => 12,
		'bottom' => 8,
	)
);
$ed::paragraph( $ec_pr::text( 'pickup_closing' ) );
$ed::section_end();

/**
 * At the end of the Ready for pickup email.
 *
 * @since 6.0.8
 * @param wp_easycart_document $document The email.
 */
do_action( 'wp_easycart_pickup_ready_after', $document );

$ed::close( wp_easycart_documents::close_args( 'pickup_ready', $document->fields, array( 'signature_text' => false ) ) );
